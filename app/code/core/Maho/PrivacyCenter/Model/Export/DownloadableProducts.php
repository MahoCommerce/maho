<?php

/**
 * The downloadable products of the orders of the subject, with the number of downloads.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PrivacyCenter
 */

declare(strict_types=1);

use Maho_PrivacyCenter_Model_Subject as Subject;

class Maho_PrivacyCenter_Model_Export_DownloadableProducts extends Maho_PrivacyCenter_Model_Export_AbstractExporter
{
    #[\Override]
    public function getLabel(): string
    {
        return Mage::helper('privacycenter')->__('Downloadable Products');
    }

    /**
     * @return array<array-key, mixed>
     */
    #[\Override]
    public function export(Subject $subject): array
    {
        $orderIds = $subject->getOrderIds();
        if ($orderIds === []) {
            return [];
        }
        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');
        $select = $adapter->select()
            ->from(['p' => $resource->getTableName('downloadable/link_purchased')], ['order_increment_id', 'product_name', 'product_sku'])
            ->join(
                ['i' => $resource->getTableName('downloadable/link_purchased_item')],
                'i.purchased_id = p.purchased_id',
                ['link_title', 'number_of_downloads_bought', 'number_of_downloads_used', 'status', 'created_at'],
            )
            ->where('p.order_id IN (?)', $orderIds)
            ->order('i.item_id');

        return array_map($this->clean(...), $adapter->fetchAll($select));
    }
}
