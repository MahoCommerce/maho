<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

use MahoCLI\Commands\HealthCheck;
use MahoCLI\Helper\StoredScriptScanner;
use Symfony\Component\Console\Output\BufferedOutput;

uses(Tests\MahoBackendTestCase::class);

function storedScriptFinding(array $findings, string $record): ?array
{
    foreach ($findings as $finding) {
        if (str_starts_with($finding['record'], $record)) {
            return $finding;
        }
    }
    return null;
}

function storedScriptCliCheck(): array
{
    $command = new HealthCheck();
    $output = new BufferedOutput();

    return [new ReflectionMethod($command, 'checkStoredScripts')->invoke($command, $output, false), $output->fetch()];
}

it('reports a sanitized field as an error and a field that keeps scripts as a warning', function (): void {
    $resource = Mage::getSingleton('core/resource');
    $write = $resource->getConnection('core_write');
    $blockTable = $resource->getTableName('cms_block');
    $configTable = $resource->getTableName('core_config_data');
    $now = Mage::app()->getLocale()->formatDateForDb('now');
    $widgetTable = $resource->getTableName('widget_instance');
    $blockId = $cleanId = $configId = $widgetId = 0;

    try {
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
        $write->insert($widgetTable, [
            'instance_type' => 'cms/widget_block', 'package_theme' => 'base/default', 'title' => 'Escaped',
            'store_ids' => '0', 'sort_order' => 0,
            'widget_parameters' => '{"html":"\\u003Cscript\\u003Ealert(1)\\u003C/script\\u003E"}',
        ]);
        $widgetId = (int) $write->lastInsertId($widgetTable);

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

it('scans the WYSIWYG catalog attributes only when asked', function (): void {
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

it('reports a script in a layout update and in a custom variable as a warning', function (): void {
    $resource = Mage::getSingleton('core/resource');
    $write = $resource->getConnection('core_write');
    $layoutTable = $resource->getTableName('core_layout_update');
    $variableTable = $resource->getTableName('core_variable');
    $variableValueTable = $resource->getTableName('core_variable_value');
    $layoutId = $variableId = $valueId = 0;

    try {
        $write->insert($layoutTable, [
            'handle' => 'stored_script_test', 'sort_order' => 0,
            'xml' => '<reference name="footer"><action method="setText"><text>&lt;img src=x onerror=alert(1)&gt;</text></action></reference>',
        ]);
        $layoutId = (int) $write->lastInsertId($layoutTable);
        $write->insert($variableTable, ['code' => 'stored_script_test', 'name' => 'Stored script test']);
        $variableId = (int) $write->lastInsertId($variableTable);
        $write->insert($variableValueTable, [
            'variable_id' => $variableId, 'store_id' => 0, 'plain_value' => '', 'html_value' => '<script>alert(1)</script>',
        ]);
        $valueId = (int) $write->lastInsertId($variableValueTable);

        $findings = StoredScriptScanner::scan();

        $layout = storedScriptFinding($findings, "core_layout_update #{$layoutId} ");
        expect($layout)->not->toBeNull()
            ->and($layout['severity'])->toBe(StoredScriptScanner::SEVERITY_WARNING)
            ->and($layout['found'])->toBe(['onerror on <img>']);

        $variable = storedScriptFinding($findings, "core_variable_value #{$valueId} ");
        expect($variable)->not->toBeNull()
            ->and($variable['severity'])->toBe(StoredScriptScanner::SEVERITY_WARNING)
            ->and($variable['found'])->toBe(['<script>']);
    } finally {
        $write->delete($variableValueTable, ['value_id = ?' => $valueId]);
        $write->delete($variableTable, ['variable_id = ?' => $variableId]);
        $write->delete($layoutTable, ['layout_update_id = ?' => $layoutId]);
    }
});

it('reports a script in a product custom layout update as a warning', function (): void {
    $resource = Mage::getSingleton('core/resource');
    $write = $resource->getConnection('core_write');
    $valueTable = $resource->getTableName('catalog_product_entity_text');
    $attribute = Mage::getSingleton('eav/config')->getAttribute('catalog_product', 'custom_layout_update');
    $attributeId = (int) $attribute->getId();

    $productId = $write->fetchOne(
        $write->select()
            ->from(['e' => $resource->getTableName('catalog_product_entity')], 'entity_id')
            ->joinLeft(
                ['v' => $valueTable],
                'v.entity_id = e.entity_id AND v.store_id = 0 AND v.attribute_id = ' . $attributeId,
                [],
            )
            ->where('v.value_id IS NULL')
            ->limit(1),
    );
    if (!$productId) {
        $this->markTestSkipped('Every product has a custom layout update.');
    }

    $write->insert($valueTable, [
        'entity_type_id' => (int) $attribute->getEntityTypeId(),
        'attribute_id' => $attributeId,
        'store_id' => 0,
        'entity_id' => (int) $productId,
        'value' => '<reference name="footer"><action method="setText"><text>&lt;img src=x onerror=alert(1)&gt;</text></action></reference>',
    ]);
    $valueId = (int) $write->lastInsertId($valueTable);

    try {
        $finding = storedScriptFinding(StoredScriptScanner::scan(true), "{$valueTable} #{$valueId} ");
        expect($finding)->not->toBeNull()
            ->and($finding['severity'])->toBe(StoredScriptScanner::SEVERITY_WARNING)
            ->and($finding['found'])->toBe(['onerror on <img>']);
    } finally {
        $write->delete($valueTable, ['value_id = ?' => $valueId]);
    }
});

it('scans a user-defined blog attribute that allows HTML and skips one that does not', function (): void {
    $resource = Mage::getSingleton('core/resource');
    $write = $resource->getConnection('core_write');
    $valueTable = $resource->getTableName('blog_post_entity_varchar');
    $suffix = substr(uniqid(), -6);
    $type = Mage::getSingleton('eav/config')->getEntityType(Maho_Blog_Model_Post::ENTITY);
    $setId = (int) $type->getDefaultAttributeSetId();
    $groupId = (int) Mage::getResourceModel('eav/entity_attribute_group_collection')
        ->setAttributeSetFilter($setId)
        ->setSortOrder()
        ->getFirstItem()
        ->getId();

    $makeAttribute = fn(string $code, int $allowHtml) => Mage::getModel('blog/resource_eav_attribute')->setData([
        'entity_type_id' => (int) $type->getId(),
        'attribute_code' => $code,
        'backend_type' => 'varchar',
        'frontend_input' => 'text',
        'frontend_label' => $code,
        'is_user_defined' => 1,
        'is_global' => 1,
        'is_html_allowed_on_front' => $allowHtml,
        'attribute_set_id' => $setId,
        'attribute_group_id' => $groupId,
    ])->save();

    $htmlAttribute = $plainAttribute = $post = null;

    try {
        $htmlAttribute = $makeAttribute('stored_script_html_' . $suffix, 1);
        $plainAttribute = $makeAttribute('stored_script_plain_' . $suffix, 0);
        Mage::getSingleton('eav/config')->clear();

        $post = Mage::getModel('blog/post')->setData([
            'title' => 'Stored script ' . $suffix,
            'url_key' => 'stored-script-' . $suffix,
            'content' => '<p>Body</p>',
            'is_active' => 1,
            'stores' => [0],
        ])->save();
        $ids = [];
        foreach ([$htmlAttribute, $plainAttribute] as $attribute) {
            $write->insert($valueTable, [
                'entity_type_id' => (int) $type->getId(),
                'attribute_id' => (int) $attribute->getId(),
                'store_id' => 0,
                'entity_id' => (int) $post->getId(),
                'value' => '<img src=x onerror=alert(1)>',
            ]);
            $ids[] = (int) $write->lastInsertId($valueTable);
        }

        $findings = StoredScriptScanner::scan();

        $found = storedScriptFinding($findings, "{$valueTable} #{$ids[0]} ");
        expect($found)->not->toBeNull()
            ->and($found['severity'])->toBe(StoredScriptScanner::SEVERITY_ERROR)
            ->and($found['found'])->toBe(['onerror on <img>'])
            ->and(storedScriptFinding($findings, "{$valueTable} #{$ids[1]} "))->toBeNull();
    } finally {
        if ($post?->getId()) {
            $post->delete();
        }
        $htmlAttribute?->delete();
        $plainAttribute?->delete();
        Mage::getSingleton('eav/config')->clear();
    }
});

it('fails the CLI check for a script in a sanitized field and not for a script that is only a warning', function (): void {
    $resource = Mage::getSingleton('core/resource');
    $write = $resource->getConnection('core_write');
    $blockTable = $resource->getTableName('cms_block');
    $configTable = $resource->getTableName('core_config_data');
    $now = Mage::app()->getLocale()->formatDateForDb('now');

    $errors = array_filter(
        StoredScriptScanner::scan(),
        fn(array $finding): bool => $finding['severity'] === StoredScriptScanner::SEVERITY_ERROR,
    );
    if ($errors !== []) {
        $this->markTestSkipped('The test database already holds a script that a save removes.');
    }

    [$before, $beforeText] = storedScriptCliCheck();
    expect($before)->toBeTrue($beforeText);

    $configId = 0;
    $blockId = 0;
    try {
        $write->insert($configTable, [
            'scope' => 'default', 'scope_id' => 0, 'path' => 'design/head/stored_script_cli_test',
            'value' => '<script>x</script>',
        ]);
        $configId = (int) $write->lastInsertId($configTable);

        [$result, $text] = storedScriptCliCheck();
        expect($result)->toBeTrue()
            ->and($text)->toContain("{$configTable} #{$configId} ");

        $write->insert($blockTable, [
            'title' => 'Skimmer', 'identifier' => '<info>skim</info>', 'is_active' => 1,
            'content' => '<script>x</script>',
            'creation_time' => $now, 'update_time' => $now,
        ]);
        $blockId = (int) $write->lastInsertId($blockTable);

        [$result, $text] = storedScriptCliCheck();
        expect($result)->toBeFalse()
            ->and($text)->toContain("cms_block #{$blockId} (<info>skim</info>, content)");
    } finally {
        if ($blockId) {
            $write->delete($blockTable, ['block_id = ?' => $blockId]);
        }
        if ($configId) {
            $write->delete($configTable, ['config_id = ?' => $configId]);
        }
    }
});

it('reports a script in a sanitized field as an error on the admin page', function (): void {
    $resource = Mage::getSingleton('core/resource');
    $write = $resource->getConnection('core_write');
    $blockTable = $resource->getTableName('cms_block');
    $now = Mage::app()->getLocale()->formatDateForDb('now');

    $write->insert($blockTable, [
        'title' => 'Skimmer', 'identifier' => 'stored-script-admin-test', 'is_active' => 1,
        'content' => '<p>Footer</p><script>x</script>',
        'creation_time' => $now, 'update_time' => $now,
    ]);
    $blockId = (int) $write->lastInsertId($blockTable);

    try {
        $rows = array_values(array_filter(
            HealthCheck::getCheckResults(),
            fn(array $row): bool => $row['check'] === 'Scripts in Stored Content',
        ));

        expect($rows)->toHaveCount(1)
            ->and($rows[0]['severity'])->toBe('error')
            ->and($rows[0]['details'])->toContain("cms_block #{$blockId} (")
            ->and($rows[0]['details'])->toContain('--check-catalog-scripts');
    } finally {
        $write->delete($blockTable, ['block_id = ?' => $blockId]);
    }
});
