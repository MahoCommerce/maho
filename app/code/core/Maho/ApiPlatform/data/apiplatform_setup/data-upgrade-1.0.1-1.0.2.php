<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

/**
 * The attribute and attribute set permissions name an entity type now. The old ones were for products only, so
 * each role keeps its access to the attributes and the sets of products.
 *
 * @var Mage_Core_Model_Resource_Setup $this
 */
$installer = $this;
$installer->startSetup();

$connection = $installer->getConnection();
$table = $installer->getTable('apiplatform/rule');

foreach (['product-attributes' => 'attributes', 'attribute-sets' => 'attribute-sets'] as $from => $to) {
    foreach (['read', 'write', 'delete'] as $operation) {
        $connection->update(
            $table,
            ['resource_id' => "{$to}/catalog_product.{$operation}"],
            ['resource_id = ?' => "{$from}/{$operation}"],
        );
    }
}

$installer->endSetup();
