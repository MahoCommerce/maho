<?php

/**
 * The emails that the store sent to the email of the subject, as the email log keeps them. The body stays out: it is a copy of what the person already received.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PrivacyCenter
 */

declare(strict_types=1);

use Maho_PrivacyCenter_Model_Subject as Subject;

class Maho_PrivacyCenter_Model_Export_Emails extends Maho_PrivacyCenter_Model_Export_AbstractExporter
{
    #[\Override]
    public function getLabel(): string
    {
        return Mage::helper('privacycenter')->__('Emails Sent');
    }

    /**
     * @return Generator<int, array<array-key, mixed>>
     */
    #[\Override]
    public function export(Subject $subject): Generator
    {
        $adapter = $this->getConnection();
        foreach (array_chunk($subject->getEmailLogIds(), 500) as $logIds) {
            $rows = $adapter->fetchAll(
                $adapter->select()
                    ->from($this->getTable('core/email_log'), ['created_at', 'subject', 'email_from', 'email_to', 'email_cc', 'template', 'status'])
                    ->where('log_id IN (?)', $logIds)
                    ->order('log_id'),
            );
            foreach ($rows as $row) {
                yield $this->clean($row);
            }
        }
    }
}
