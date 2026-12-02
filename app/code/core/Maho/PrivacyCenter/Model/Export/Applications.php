<?php

/**
 * The applications that the customer let use the account through OAuth. The tokens stay out: they are secrets.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PrivacyCenter
 */

declare(strict_types=1);

use Maho_PrivacyCenter_Model_Subject as Subject;

class Maho_PrivacyCenter_Model_Export_Applications extends Maho_PrivacyCenter_Model_Export_AbstractExporter
{
    #[\Override]
    public function getLabel(): string
    {
        return Mage::helper('privacycenter')->__('Authorized Applications');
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
                ->from(['t' => $resource->getTableName('oauth/token')], ['type', 'authorized', 'revoked', 'created_at'])
                ->join(['c' => $resource->getTableName('oauth/consumer')], 'c.entity_id = t.consumer_id', ['application' => 'name'])
                ->where('t.customer_id = ?', $subject->customerId)
                ->order('t.entity_id'),
        );
        return array_map(fn(array $row): array => $this->clean([
            'application' => $row['application'],
            'type' => $row['type'],
            'authorized' => (bool) $row['authorized'],
            'revoked' => (bool) $row['revoked'],
            'created_at' => $row['created_at'],
        ]), $rows);
    }
}
