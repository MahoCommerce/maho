<?php

/**
 * The tags that the customer added to products.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PrivacyCenter
 */

declare(strict_types=1);

use Maho_PrivacyCenter_Model_Subject as Subject;

class Maho_PrivacyCenter_Model_Export_Tags extends Maho_PrivacyCenter_Model_Export_AbstractExporter
{
    #[\Override]
    public function getLabel(): string
    {
        return Mage::helper('privacycenter')->__('Product Tags');
    }

    /**
     * @return array<array-key, mixed>
     */
    #[\Override]
    public function export(Subject $subject): array
    {
        if ($subject->isGuest()) {
            return [];
        }
        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');
        $rows = $adapter->fetchAll(
            $adapter->select()
                ->from(['r' => $resource->getTableName('tag/relation')], ['product_id', 'active', 'created_at'])
                ->join(['t' => $resource->getTableName('tag/tag')], 't.tag_id = r.tag_id', ['tag' => 'name'])
                ->where('r.customer_id = ?', $subject->customerId)
                ->order('r.tag_relation_id'),
        );
        $products = $this->getProducts(array_map(fn(array $row): int => (int) $row['product_id'], $rows));

        return array_map(fn(array $row): array => $this->clean([
            'tag' => $row['tag'],
            'sku' => $products[(int) $row['product_id']]['sku'] ?? null,
            'product' => $products[(int) $row['product_id']]['name'] ?? null,
            'active' => (bool) $row['active'],
            'created_at' => $row['created_at'],
        ]), $rows);
    }
}
