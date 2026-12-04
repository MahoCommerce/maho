<?php

/**
 * The payment methods that the customer saved with PayPal: the card brand, the last four digits and the PayPal email.
 * The PayPal token stays out: it is a secret.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Paypal
 */

declare(strict_types=1);

use Maho_PrivacyCenter_Model_Subject as Subject;

class Maho_Paypal_Model_Privacy_Exporter extends Maho_PrivacyCenter_Model_Export_AbstractExporter
{
    #[\Override]
    public function getLabel(): string
    {
        return Mage::helper('paypal')->__('Saved PayPal Payment Methods');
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
                ->from(
                    $resource->getTableName('paypal/vault_token'),
                    ['payment_source_type', 'card_brand', 'card_last_four', 'card_expiry', 'payer_email', 'label', 'is_active', 'created_at'],
                )
                ->where('customer_id = ?', $subject->customerId)
                ->order('token_id'),
        );
        return array_map($this->clean(...), $rows);
    }
}
