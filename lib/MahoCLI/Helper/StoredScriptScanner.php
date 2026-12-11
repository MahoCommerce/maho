<?php

/**
 * Finds stored content that can run a script on the storefront.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MahoCLI
 */

declare(strict_types=1);

namespace MahoCLI\Helper;

use Mage;
use Maho\Db\Adapter\AdapterInterface;
use Maho\Db\Select;

class StoredScriptScanner
{
    /** The save-time sanitizer removes the script, so the sanitizer did not check the value. */
    public const string SEVERITY_ERROR = 'error';

    /** The field keeps a script on save. An admin must confirm that it is theirs. */
    public const string SEVERITY_WARNING = 'warning';

    public const array SCRIPT_ELEMENTS = ['script', 'iframe', 'frame', 'object', 'embed', 'applet', 'base', 'meta', 'link'];

    public const array URL_ATTRIBUTES = ['href', 'xlink:href', 'src', 'action', 'formaction', 'data', 'background', 'poster'];

    public const int BATCH_SIZE = 1000;

    /** Each level parses the content of the template again, so a deeper value is a finding of its own. */
    public const int MAX_TEMPLATE_DEPTH = 10;

    /** A value that matches no candidate pattern cannot hold a finding, so it skips the HTML parser. */
    private const string CANDIDATE_HANDLER_PATTERN = '[\s\/"\']on[a-z]+\s*=';

    /**
     * Applies to the value without control characters and spaces, which the browser removes from a URL.
     * An entity can hide a letter of a scheme, so any numeric entity matches.
     */
    private const string CANDIDATE_URL_PATTERN = '/script(?::|&)|&(?:#|colon;|tab;|newline;)/i';

    /**
     * List the script elements, the event handler attributes and the script URLs in $html.
     *
     * @return list<string> labels such as `<script>`, `onclick on <a>` or `javascript: in href on <a>`
     */
    public static function findInHtml(?string $html, int $templateDepth = 0): array
    {
        $html = (string) $html;
        if (!str_contains($html, '<')
            || (!preg_match('/<(?:' . implode('|', self::SCRIPT_ELEMENTS) . ')\b|' . self::CANDIDATE_HANDLER_PATTERN . '/i', $html)
                && !preg_match(self::CANDIDATE_URL_PATTERN, (string) preg_replace('/[\x00-\x20]+/', '', $html)))
        ) {
            return [];
        }

        // A browser with scripts on reads the content of a noscript element as text, as it reads xmp
        $html = (string) preg_replace('/<(\/?)noscript\b/i', '<$1xmp', $html);

        // A whole document, not a fragment: the browser moves the attributes of a <body> or an <html> tag in
        // the content to the tags of the page, and a fragment parse drops them
        $document = \Dom\HTMLDocument::createFromString(
            '<!DOCTYPE html><html><head></head><body>' . mb_scrub($html, 'UTF-8') . '</body></html>',
            LIBXML_NOERROR,
            'UTF-8',
        );

        $animationElements = array_map(strtolower(...), \Maho\Security\SvgAllowlist::ANIMATION_ELEMENTS);
        $found = [];
        foreach ($document->querySelectorAll('*') as $element) {
            $tag = strtolower($element->localName);
            // An SVG template keeps its children in the tree. Parse an HTML template in a table, so a first <td> keeps its handler
            if ($tag === 'template' && $element->namespaceURI === 'http://www.w3.org/1999/xhtml') {
                $labels = $templateDepth < self::MAX_TEMPLATE_DEPTH
                    ? self::findInHtml('<table>' . $element->innerHTML . '</table>', $templateDepth + 1)
                    : ['<template> nested more than ' . self::MAX_TEMPLATE_DEPTH . ' levels'];
                foreach ($labels as $label) {
                    $found[$label] = true;
                }
            }
            if (in_array($tag, self::SCRIPT_ELEMENTS, true)) {
                $found["<{$tag}>"] = true;
                continue;
            }
            foreach ($element->attributes as $attribute) {
                $name = strtolower($attribute->name);
                if (preg_match('/^on[a-z]+$/', $name)) {
                    $found["{$name} on <{$tag}>"] = true;
                } elseif (in_array($name, self::URL_ATTRIBUTES, true)
                    && preg_match('/^(java|vb)script:/i', (string) preg_replace('/[\x00-\x20]+/', '', $attribute->value), $scheme)
                ) {
                    $found[strtolower($scheme[0]) . " in {$name} on <{$tag}>"] = true;
                } elseif (in_array($tag, $animationElements, true)
                    && in_array($name, \Mage_Core_Model_Input_Filter_SvgAnimation::VALUE_ATTRIBUTES, true)
                    && preg_match('/(java|vb)script:/i', (string) preg_replace('/[\x00-\x20]+/', '', $attribute->value), $scheme)
                ) {
                    $found[strtolower($scheme[0]) . " in {$name} on <{$tag}>"] = true;
                }
            }
        }

        return array_keys($found);
    }

    /**
     * List the scripts in the text and the attribute values of a layout update.
     * A layout update prints this text through a block such as core/text.
     *
     * @return list<string>
     */
    public static function findInLayoutXml(?string $xml): array
    {
        $xml = (string) $xml;
        if (!str_contains($xml, '<')) {
            return [];
        }

        try {
            $document = \Dom\XMLDocument::createFromString('<config>' . $xml . '</config>', LIBXML_NOERROR | LIBXML_NOWARNING);
        } catch (\Throwable) {
            return self::findInHtml($xml);
        }

        $xpath = new \Dom\XPath($document);
        $join = fn(string $query, string $separator): string => implode($separator, array_map(
            fn(\Dom\Node $node): string => (string) $node->textContent,
            iterator_to_array($xpath->query($query)),
        ));

        $allText = $join('//text()', "\n");
        $attributeValues = $join('//@*', "\n");

        // SimpleXML children() skips an element with a declared prefix, so the layout reads the text of an argument around it
        foreach (iterator_to_array($xpath->query('//*[namespace-uri() != "" and contains(name(), ":")]')) as $skipped) {
            $skipped->parentNode?->removeChild($skipped);
        }
        $document->normalize();

        // Mage_Core_Block_Text::addText() joins its pieces with no separator, so one tag can span two text nodes
        return array_values(array_unique([
            ...self::findInHtml($allText),
            ...self::findInHtml($attributeValues),
            ...self::findInHtml($join('//*[not(*)]/text()', '')),
        ]));
    }

    /**
     * List the scripts in each string of a JSON value.
     *
     * @return list<string>
     */
    public static function findInJson(?string $json): array
    {
        try {
            $data = Mage::helper('core')->jsonDecode((string) $json);
        } catch (\JsonException) {
            return self::findInHtml($json);
        }
        if (!is_array($data)) {
            return self::findInHtml(is_string($data) ? $data : $json);
        }

        $found = [];
        array_walk_recursive($data, function (mixed $value) use (&$found): void {
            if (is_string($value)) {
                $found = array_merge($found, self::findInHtml($value));
            }
        });

        return array_values(array_unique($found));
    }

    /**
     * Scan the content that the storefront prints as HTML. The catalog is large, so it is scanned only
     * when $includeCatalog is true.
     *
     * @return list<array{severity: string, record: string, found: list<string>}>
     */
    public static function scan(bool $includeCatalog = false): array
    {
        $resource = Mage::getSingleton('core/resource');
        $read = $resource->getConnection('core_read');
        $findings = [];

        $html = self::findInHtml(...);
        $layout = self::findInLayoutXml(...);

        $sources = [
            ['cms_block', 'block_id', 'identifier', 'content', self::SEVERITY_ERROR, $html, null, true],
            ['cms_page', 'page_id', 'identifier', 'content', self::SEVERITY_ERROR, $html, null, true],
            ['cms_page', 'page_id', 'identifier', 'layout_update_xml', self::SEVERITY_WARNING, $layout, null, true],
            ['cms_page', 'page_id', 'identifier', 'custom_layout_update_xml', self::SEVERITY_WARNING, $layout, null, true],
            ['checkout_agreement', 'agreement_id', 'name', 'content', self::SEVERITY_ERROR, $html, 'is_html = 1', true],
            ['checkout_agreement', 'agreement_id', 'name', 'checkbox_text', self::SEVERITY_ERROR, $html, 'is_html = 1', true],
            ['blog_post_entity', 'entity_id', 'url_key', 'content', self::SEVERITY_ERROR, $html, null, true],
            ['blog_post_entity', 'entity_id', 'url_key', 'short_content', self::SEVERITY_ERROR, $html, null, true],
            // JSON can escape "<" as \u003c, so every row is read. A store has few widgets.
            ['widget_instance', 'instance_id', 'title', 'widget_parameters', self::SEVERITY_WARNING, self::findInJson(...), null, false],
            ['core_layout_update', 'layout_update_id', 'handle', 'xml', self::SEVERITY_WARNING, $layout, null, true],
            ['core_variable_value', 'value_id', 'variable_id', 'html_value', self::SEVERITY_WARNING, $html, null, true],
        ];

        foreach ($sources as [$table, $idColumn, $nameColumn, $column, $severity, $finder, $condition, $needsBracket]) {
            $tableName = $resource->getTableName($table);
            if (!$read->isTableExists($tableName)) {
                continue;
            }
            $select = function () use ($read, $tableName, $idColumn, $nameColumn, $column, $needsBracket, $condition): Select {
                $select = $read->select()
                    ->from($tableName, [$idColumn, $nameColumn, $column]);
                if ($needsBracket) {
                    $select->where("{$column} LIKE ?", '%<%');
                }
                if ($condition !== null) {
                    $select->where($condition);
                }
                return $select;
            };
            foreach (self::fetchInBatches($read, $select, $idColumn) as $row) {
                $found = $finder($row[$column]);
                if ($found !== []) {
                    $findings[] = [
                        'severity' => $severity,
                        'record' => sprintf('%s #%s (%s, %s)', $table, $row[$idColumn], $row[$nameColumn], $column),
                        'found' => $found,
                    ];
                }
            }
        }

        $configTable = $resource->getTableName('core_config_data');
        $select = fn(): Select => $read->select()
            ->from($configTable, ['config_id', 'scope', 'scope_id', 'path', 'value'])
            ->where('value LIKE ?', '%<%');
        foreach (self::fetchInBatches($read, $select, 'config_id') as $row) {
            $found = self::findInHtml($row['value']);
            if ($found !== []) {
                $findings[] = [
                    'severity' => self::SEVERITY_WARNING,
                    'record' => sprintf('%s #%s (%s, %s %s)', $configTable, $row['config_id'], $row['path'], $row['scope'], $row['scope_id']),
                    'found' => $found,
                ];
            }
        }

        $attributes = self::findBlogAttributes($read);
        if ($includeCatalog) {
            $attributes = array_merge($attributes, self::findCatalogAttributes($read));
        }
        foreach ($attributes as $valueTable => $byId) {
            $findings = array_merge($findings, self::scanValueTable($read, $valueTable, $byId));
        }

        return $findings;
    }

    /**
     * Fetch the rows of the query that $select builds, BATCH_SIZE rows at a time, in the order of $idColumn.
     *
     * @param \Closure(): Select $select
     * @return \Generator<int, array<string, mixed>>
     */
    private static function fetchInBatches(AdapterInterface $read, \Closure $select, string $idColumn): \Generator
    {
        $lastId = 0;
        do {
            $rows = $read->fetchAll(
                $select()
                    ->where("{$idColumn} > ?", $lastId)
                    ->order($idColumn)
                    ->limit(self::BATCH_SIZE),
            );
            foreach ($rows as $row) {
                $lastId = (int) $row[$idColumn];
                yield $row;
            }
        } while (count($rows) === self::BATCH_SIZE);
    }

    /**
     * The table that holds the values of an attribute: its backend_table, or the default value table of its entity.
     *
     * @param array<string, mixed> $row a row of eav_attribute with the entity_table of its entity type
     */
    private static function getValueTable(array $row): string
    {
        $backendTable = trim((string) $row['backend_table']);

        return $backendTable !== ''
            ? $backendTable
            : Mage::getSingleton('core/resource')->getTableName((string) $row['entity_table']) . '_' . $row['backend_type'];
    }

    /**
     * The catalog attributes that the storefront prints as HTML, and the layout updates of the catalog.
     * The save-time sanitizer covers only the WYSIWYG attributes.
     *
     * @return array<string, array<int, array{code: string, severity: string, layout: bool}>> value table => attribute ID => rule
     */
    private static function findCatalogAttributes(AdapterInterface $read): array
    {
        $resource = Mage::getSingleton('core/resource');
        $select = $read->select()
            ->from(['ea' => $resource->getTableName('eav_attribute')], ['attribute_id', 'attribute_code', 'backend_type', 'backend_table'])
            ->join(['et' => $resource->getTableName('eav_entity_type')], 'et.entity_type_id = ea.entity_type_id', ['entity_table'])
            ->join(['ca' => $resource->getTableName('catalog_eav_attribute')], 'ca.attribute_id = ea.attribute_id', ['is_wysiwyg_enabled'])
            ->where('et.entity_type_code IN (?)', ['catalog_product', 'catalog_category'])
            ->where('ea.backend_type IN (?)', ['text', 'varchar'])
            ->where('ca.is_wysiwyg_enabled = 1 OR ca.is_html_allowed_on_front = 1 OR ea.attribute_code = ?', 'custom_layout_update');

        $attributes = [];
        foreach ($read->fetchAll($select) as $row) {
            $isLayout = $row['attribute_code'] === 'custom_layout_update';
            $attributes[self::getValueTable($row)][(int) $row['attribute_id']] = [
                'code' => (string) $row['attribute_code'],
                'severity' => !$isLayout && (int) $row['is_wysiwyg_enabled'] === 1 ? self::SEVERITY_ERROR : self::SEVERITY_WARNING,
                'layout' => $isLayout,
            ];
        }

        return $attributes;
    }

    /**
     * The blog attributes that the save-time sanitizer covers: user-defined text attributes that allow HTML.
     *
     * @return array<string, array<int, array{code: string, severity: string, layout: bool}>> value table => attribute ID => rule
     */
    private static function findBlogAttributes(AdapterInterface $read): array
    {
        $resource = Mage::getSingleton('core/resource');
        $blogAttributeTable = $resource->getTableName('blog_eav_attribute');
        if (!$read->isTableExists($blogAttributeTable)) {
            return [];
        }

        $select = $read->select()
            ->from(['ea' => $resource->getTableName('eav_attribute')], ['attribute_id', 'attribute_code', 'backend_type', 'backend_table'])
            ->join(['et' => $resource->getTableName('eav_entity_type')], 'et.entity_type_id = ea.entity_type_id', ['entity_table'])
            ->join(['ba' => $blogAttributeTable], 'ba.attribute_id = ea.attribute_id', [])
            ->where('ea.is_user_defined = 1')
            ->where('ea.frontend_input IN (?)', ['text', 'textarea'])
            ->where('ea.backend_type IN (?)', ['text', 'varchar'])
            ->where('ba.is_wysiwyg_enabled = 1 OR ba.is_html_allowed_on_front = 1');

        $attributes = [];
        foreach ($read->fetchAll($select) as $row) {
            $attributes[self::getValueTable($row)][(int) $row['attribute_id']] = [
                'code' => (string) $row['attribute_code'],
                'severity' => self::SEVERITY_ERROR,
                'layout' => false,
            ];
        }

        return $attributes;
    }

    /**
     * Scan the values of the attributes in $attributes, BATCH_SIZE rows at a time.
     *
     * @param array<int, array{code: string, severity: string, layout: bool}> $attributes attribute ID => rule
     * @return list<array{severity: string, record: string, found: list<string>}>
     */
    private static function scanValueTable(AdapterInterface $read, string $valueTable, array $attributes): array
    {
        if (!$read->isTableExists($valueTable)) {
            return [];
        }

        $findings = [];
        $select = fn(): Select => $read->select()
            ->from($valueTable, ['value_id', 'attribute_id', 'entity_id', 'store_id', 'value'])
            ->where('attribute_id IN (?)', array_keys($attributes))
            ->where('value LIKE ?', '%<%');
        foreach (self::fetchInBatches($read, $select, 'value_id') as $row) {
            $rule = $attributes[(int) $row['attribute_id']];
            $found = $rule['layout'] ? self::findInLayoutXml($row['value']) : self::findInHtml($row['value']);
            if ($found !== []) {
                $findings[] = [
                    'severity' => $rule['severity'],
                    'record' => sprintf(
                        '%s #%s (%s of entity %s, store %s)',
                        $valueTable,
                        $row['value_id'],
                        $rule['code'],
                        $row['entity_id'],
                        $row['store_id'],
                    ),
                    'found' => $found,
                ];
            }
        }

        return $findings;
    }
}
