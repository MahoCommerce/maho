<?php

/**
 * The customer segments of the customer, the automated emails that the segments sent, and the coupons that the
 * automation made for the customer.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_CustomerSegmentation
 */

declare(strict_types=1);

use Maho_PrivacyCenter_Model_Subject as Subject;

class Maho_CustomerSegmentation_Model_Privacy_Exporter extends Maho_PrivacyCenter_Model_Export_AbstractExporter
{
    #[\Override]
    public function getLabel(): string
    {
        return Mage::helper('customersegmentation')->__('Customer Segments');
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
        $segmentTable = $resource->getTableName('customersegmentation/segment');

        $data = [
            'segments' => $adapter->fetchAll(
                $adapter->select()
                    ->from(['m' => $resource->getTableName('customersegmentation/segment_customer')], ['added_at', 'updated_at'])
                    ->join(['s' => $segmentTable], 's.segment_id = m.segment_id', ['segment' => 'name'])
                    ->where('m.customer_id = ?', $subject->customerId)
                    ->order('s.segment_id'),
            ),
            'automated_emails' => $adapter->fetchAll(
                $adapter->select()
                    ->from(
                        ['p' => $resource->getTableName('customersegmentation/sequenceProgress')],
                        ['step_number', 'status', 'created_at', 'scheduled_at', 'sent_at'],
                    )
                    ->join(['s' => $segmentTable], 's.segment_id = p.segment_id', ['segment' => 'name'])
                    ->where('p.customer_id = ?', $subject->customerId)
                    ->order('p.progress_id'),
            ),
            'coupons' => $adapter->fetchAll(
                $adapter->select()
                    ->from(['m' => $resource->getTableName('customersegmentation/coupon')], [])
                    ->join(
                        ['c' => $resource->getTableName('salesrule/coupon')],
                        'c.coupon_id = m.coupon_id',
                        ['code', 'created_at', 'expiration_date', 'times_used'],
                    )
                    ->where('m.customer_id = ?', $subject->customerId)
                    ->order('c.coupon_id'),
            ),
        ];
        return array_filter($data) === [] ? [] : $this->clean($data);
    }
}
