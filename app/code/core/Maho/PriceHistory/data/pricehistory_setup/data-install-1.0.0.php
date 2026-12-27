<?php

/**
 * The history starts empty, so its reference prices are up to date when the module is installed.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/** @var Mage_Core_Model_Resource_Setup $this */
$installer = $this;
$installer->startSetup();

$installer->getConnection()->update(
    $installer->getTable('index/process'),
    ['status' => Mage_Index_Model_Process::STATUS_PENDING],
    ['indexer_code = ?' => 'price_history'],
);

$installer->endSetup();
