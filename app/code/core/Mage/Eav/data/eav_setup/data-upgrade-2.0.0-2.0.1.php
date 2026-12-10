<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

/** @var Mage_Eav_Model_Entity_Setup $this */
$installer = $this;
$installer->startSetup();

// Older versions stored the posted swatch color as it was, so a swatch can hold markup.
// Delete each swatch color that is not #rgb or #rrggbb, and store the others as lower-case #rrggbb.
$connection = $installer->getConnection();
$table = $installer->getTable('eav/attribute_option_swatch');
$rows = $connection->fetchPairs(
    $connection->select()->from($table, ['value_id', 'value'])->where('value IS NOT NULL')->where("value <> ''"),
);
$invalid = [];
foreach ($rows as $valueId => $value) {
    $color = Mage_Eav_Model_Entity_Attribute_Option_Swatch::normalizeColor((string) $value);
    if ($color === null) {
        $invalid[] = (int) $valueId;
    } elseif ($color !== $value) {
        $connection->update($table, ['value' => $color], ['value_id = ?' => (int) $valueId]);
    }
}
foreach (array_chunk($invalid, 500) as $valueIds) {
    $connection->delete($table, ['value_id IN (?)' => $valueIds]);
}

$installer->endSetup();
