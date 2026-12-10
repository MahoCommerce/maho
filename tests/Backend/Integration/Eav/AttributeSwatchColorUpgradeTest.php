<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

beforeEach(function (): void {
    $this->connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    $this->connection->beginTransaction();
});

afterEach(function (): void {
    $this->connection->rollBack();
});

it('deletes the swatch values that are not colors and normalizes the others', function (): void {
    $table = Mage::getSingleton('core/resource')->getTableName('eav/attribute_option_swatch');
    $optionTable = Mage::getSingleton('core/resource')->getTableName('eav/attribute_option');
    $attributeId = (int) $this->connection->fetchOne(
        $this->connection->select()->from(Mage::getSingleton('core/resource')->getTableName('eav/attribute'), 'attribute_id')->limit(1),
    );
    $ids = [];
    foreach (['"><img src=x>', '#ABC', '#FFFFFF'] as $value) {
        $this->connection->insert($optionTable, ['attribute_id' => $attributeId, 'sort_order' => 0]);
        $optionId = (int) $this->connection->lastInsertId($optionTable);
        $this->connection->insert($table, ['option_id' => $optionId, 'value' => $value]);
        $ids[] = (int) $this->connection->lastInsertId($table);
    }

    $script = Mage::getModuleDir('data', 'Mage_Eav') . '/eav_setup/data-upgrade-2.0.0-2.0.1.php';
    (function () use ($script): void {
        include $script;
    })->call(new Mage_Eav_Model_Entity_Setup('eav_setup'));

    $stored = $this->connection->fetchPairs(
        $this->connection->select()->from($table, ['value_id', 'value'])->where('value_id IN (?)', $ids)->order('value_id'),
    );

    expect($stored)->toBe([$ids[1] => '#aabbcc', $ids[2] => '#ffffff']);
});
