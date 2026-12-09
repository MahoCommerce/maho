<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

use MahoCLI\Helper\StoredScriptScanner;

uses(Tests\MahoBackendTestCase::class);

/**
 * A migration, an import or a direct database write puts a value past the save-time sanitizer.
 * The scan finds the script in it.
 */
function storedScriptFinding(array $findings, string $record): ?array
{
    foreach ($findings as $finding) {
        if (str_starts_with($finding['record'], $record)) {
            return $finding;
        }
    }
    return null;
}

it('reports a sanitized field as an error and a field that keeps scripts as a warning', function () {
    $resource = Mage::getSingleton('core/resource');
    $write = $resource->getConnection('core_write');
    $blockTable = $resource->getTableName('cms_block');
    $configTable = $resource->getTableName('core_config_data');
    $now = Mage::app()->getLocale()->formatDateForDb('now');

    $write->insert($blockTable, [
        'title' => 'Skimmer', 'identifier' => 'stored-script-test', 'is_active' => 1,
        'content' => '<p>Footer</p><script src="https://evil.example/s.js"></script>',
        'creation_time' => $now, 'update_time' => $now,
    ]);
    $blockId = (int) $write->lastInsertId($blockTable);
    $write->insert($blockTable, [
        'title' => 'Clean', 'identifier' => 'stored-script-test-clean', 'is_active' => 1,
        'content' => '<p>Free shipping on <a href="/sale">all orders</a></p>',
        'creation_time' => $now, 'update_time' => $now,
    ]);
    $cleanId = (int) $write->lastInsertId($blockTable);
    $write->insert($configTable, [
        'scope' => 'default', 'scope_id' => 0, 'path' => 'design/head/stored_script_test',
        'value' => '<img src=x onerror="alert(1)">',
    ]);
    $configId = (int) $write->lastInsertId($configTable);
    $widgetTable = $resource->getTableName('widget_instance');
    $write->insert($widgetTable, [
        'instance_type' => 'cms/widget_block', 'package_theme' => 'base/default', 'title' => 'Escaped',
        'store_ids' => '0', 'sort_order' => 0,
        'widget_parameters' => '{"html":"\\u003Cscript\\u003Ealert(1)\\u003C/script\\u003E"}',
    ]);
    $widgetId = (int) $write->lastInsertId($widgetTable);

    try {
        $findings = StoredScriptScanner::scan();

        $block = storedScriptFinding($findings, "cms_block #{$blockId} ");
        expect($block)->not->toBeNull()
            ->and($block['severity'])->toBe(StoredScriptScanner::SEVERITY_ERROR)
            ->and($block['found'])->toBe(['<script>'])
            ->and(storedScriptFinding($findings, "cms_block #{$cleanId} "))->toBeNull();

        $config = storedScriptFinding($findings, "{$configTable} #{$configId} ");
        expect($config)->not->toBeNull()
            ->and($config['severity'])->toBe(StoredScriptScanner::SEVERITY_WARNING)
            ->and($config['found'])->toBe(['onerror on <img>']);

        $widget = storedScriptFinding($findings, "widget_instance #{$widgetId} ");
        expect($widget)->not->toBeNull()
            ->and($widget['severity'])->toBe(StoredScriptScanner::SEVERITY_WARNING)
            ->and($widget['found'])->toBe(['<script>']);
    } finally {
        $write->delete($widgetTable, ['instance_id = ?' => $widgetId]);
        $write->delete($blockTable, ['block_id IN (?)' => [$blockId, $cleanId]]);
        $write->delete($configTable, ['config_id = ?' => $configId]);
    }
});

it('scans the WYSIWYG catalog attributes only when asked', function () {
    $resource = Mage::getSingleton('core/resource');
    $write = $resource->getConnection('core_write');
    $valueTable = $resource->getTableName('catalog_product_entity_text');
    $attributeId = (int) Mage::getSingleton('eav/config')->getAttribute('catalog_product', 'description')->getId();

    $row = $write->fetchRow(
        $write->select()->from($valueTable, ['value_id', 'value'])->where('attribute_id = ?', $attributeId)->limit(1),
    );
    if (!$row) {
        $this->markTestSkipped('No product has a description.');
    }

    $write->update($valueTable, ['value' => '<p>Soft cotton</p><iframe src="https://evil.example"></iframe>'], ['value_id = ?' => $row['value_id']]);

    try {
        $record = "{$valueTable} #{$row['value_id']} ";
        expect(storedScriptFinding(StoredScriptScanner::scan(), $record))->toBeNull();

        $finding = storedScriptFinding(StoredScriptScanner::scan(true), $record);
        expect($finding)->not->toBeNull()
            ->and($finding['severity'])->toBe(StoredScriptScanner::SEVERITY_ERROR)
            ->and($finding['found'])->toBe(['<iframe>']);
    } finally {
        $write->update($valueTable, ['value' => $row['value']], ['value_id = ?' => $row['value_id']]);
    }
});
