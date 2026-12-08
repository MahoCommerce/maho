<?php

/**
 * The open carts of the customer and of the guest email: the products, the addresses and the IP address.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PrivacyCenter
 */

declare(strict_types=1);

use Maho_PrivacyCenter_Model_Subject as Subject;

class Maho_PrivacyCenter_Model_Export_Carts extends Maho_PrivacyCenter_Model_Export_AbstractExporter
{
    #[\Override]
    public function getLabel(): string
    {
        return Mage::helper('privacycenter')->__('Shopping Cart');
    }

    /**
     * @return array<array-key, mixed>
     */
    #[\Override]
    public function export(Subject $subject): array
    {
        $quotes = Mage::getResourceModel('sales/quote_collection');
        // A guest cart holds customer_id NULL or 0, as Mage_Sales_Model_Quote::loadByCustomer() says
        $quotes->getSelect()
            ->where(
                $subject->getRowsCondition($quotes->getConnection(), 'main_table.customer_id', 'main_table.customer_email', [null, 0]),
                $subject->email,
            )
            ->where('main_table.is_active = 1');

        $data = [];
        foreach ($quotes as $quote) {
            /** @var Mage_Sales_Model_Quote $quote */
            $row = array_intersect_key($quote->getData(), array_flip(['created_at', 'updated_at', 'quote_currency_code', 'remote_ip', 'customer_note']));
            $row['items'] = [];
            foreach ($quote->getAllVisibleItems() as $item) {
                $row['items'][] = [
                    'sku' => $item->getSku(),
                    'name' => $item->getName(),
                    'qty' => (float) $item->getQty(),
                    'price' => (float) $item->getPrice(),
                ];
            }
            foreach (['billing_address' => $quote->getBillingAddress(), 'shipping_address' => $quote->getShippingAddress()] as $key => $address) {
                $fields = array_filter(array_intersect_key($address->getData(), array_flip(self::ADDRESS_FIELDS)), fn(mixed $value): bool => $value !== null && $value !== '');
                $row[$key] = $fields === [] ? null : $fields;
            }
            $data[] = $this->clean($row);
        }
        return $data;
    }
}
