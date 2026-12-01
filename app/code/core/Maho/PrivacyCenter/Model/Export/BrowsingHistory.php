<?php

/**
 * The products that the customer viewed and compared, and the store events of the customer, which the reports read.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PrivacyCenter
 */

declare(strict_types=1);

use Maho_PrivacyCenter_Model_Subject as Subject;

class Maho_PrivacyCenter_Model_Export_BrowsingHistory extends Maho_PrivacyCenter_Model_Export_AbstractExporter
{
    #[\Override]
    public function getLabel(): string
    {
        return Mage::helper('privacycenter')->__('Browsing History');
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

        $lists = [];
        foreach (['viewed_products' => 'reports/viewed_product_index', 'compared_products' => 'reports/compared_product_index'] as $key => $alias) {
            $lists[$key] = $adapter->fetchAll(
                $adapter->select()
                    ->from($resource->getTableName($alias), ['product_id', 'added_at'])
                    ->where('customer_id = ?', $subject->customerId)
                    ->order('index_id'),
            );
        }
        $lists['compare_list'] = $adapter->fetchAll(
            $adapter->select()
                ->from($resource->getTableName('catalog/compare_item'), ['product_id'])
                ->where('customer_id = ?', $subject->customerId)
                ->order('catalog_compare_item_id'),
        );
        // Subtype 0 is an event of a customer, subtype 1 an event of a visitor
        $events = $adapter->fetchAll(
            $adapter->select()
                ->from(['e' => $resource->getTableName('reports/event')], ['logged_at', 'object_id'])
                ->join(['t' => $resource->getTableName('reports/event_type')], 't.event_type_id = e.event_type_id', ['event' => 'event_name'])
                ->where('e.subject_id = ?', $subject->customerId)
                ->where('e.subtype = 0')
                ->order('e.event_id'),
        );

        $productIds = [];
        foreach ($lists as $rows) {
            foreach ($rows as $row) {
                $productIds[] = (int) $row['product_id'];
            }
        }
        $products = $this->getProducts($productIds);

        $data = [];
        foreach ($lists as $key => $rows) {
            $data[$key] = array_map(fn(array $row): array => $this->clean([
                'sku' => $products[(int) $row['product_id']]['sku'] ?? null,
                'product' => $products[(int) $row['product_id']]['name'] ?? null,
            ] + array_diff_key($row, ['product_id' => true])), $rows);
        }
        $data['events'] = array_map($this->clean(...), $events);

        return array_filter($data) === [] ? [] : $data;
    }
}
