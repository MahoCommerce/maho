<?php

/**
 * The billing agreements of the customer, which let a payment method charge it again.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PrivacyCenter
 */

declare(strict_types=1);

use Maho_PrivacyCenter_Model_Subject as Subject;

class Maho_PrivacyCenter_Model_Export_BillingAgreements extends Maho_PrivacyCenter_Model_Export_AbstractExporter
{
    #[\Override]
    public function getLabel(): string
    {
        return Mage::helper('privacycenter')->__('Billing Agreements');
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
                    $resource->getTableName('sales/billing_agreement'),
                    ['method_code', 'reference_id', 'agreement_label', 'status', 'created_at', 'updated_at'],
                )
                ->where('customer_id = ?', $subject->customerId)
                ->order('agreement_id'),
        );
        return array_map($this->clean(...), $rows);
    }
}
