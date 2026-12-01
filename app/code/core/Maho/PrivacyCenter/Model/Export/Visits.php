<?php

/**
 * The sign-ins of the customer with the IP address and the browser, and the password reset requests of the email.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PrivacyCenter
 */

declare(strict_types=1);

use Maho_PrivacyCenter_Model_Subject as Subject;

class Maho_PrivacyCenter_Model_Export_Visits extends Maho_PrivacyCenter_Model_Export_AbstractExporter
{
    #[\Override]
    public function getLabel(): string
    {
        return Mage::helper('privacycenter')->__('Sign-ins and Password Resets');
    }

    /**
     * @return array<array-key, mixed>
     */
    #[\Override]
    public function export(Subject $subject): array
    {
        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');

        $signIns = [];
        $customerTable = $resource->getTableName('log/customer');
        if (!$subject->isGuest() && $adapter->isTableExists($customerTable)) {
            $select = $adapter->select()
                ->from(['c' => $customerTable], ['login_at', 'logout_at'])
                ->joinLeft(
                    ['i' => $resource->getTableName('log/visitor_info')],
                    'i.visitor_id = c.visitor_id',
                    ['remote_addr', 'http_user_agent', 'http_referer', 'http_accept_language'],
                )
                ->where('c.customer_id = ?', $subject->customerId)
                ->order('c.log_id');
            foreach ($adapter->fetchAll($select) as $row) {
                $row['remote_addr'] = $this->formatBinaryIp($adapter->decodeVarbinary($row['remote_addr']));
                $signIns[] = $this->clean($row);
            }
        }

        $passwordResets = $adapter->fetchAll(
            $adapter->select()
                ->from($resource->getTableName('customer/flowpassword'), ['requested_date', 'ip'])
                ->where((string) $adapter->getCaseInsensitiveEqualsSql('email', '?'), $subject->email)
                ->order('flowpassword_id'),
        );

        if ($signIns === [] && $passwordResets === []) {
            return [];
        }
        return ['sign_ins' => $signIns, 'password_reset_requests' => array_map($this->clean(...), $passwordResets)];
    }
}
