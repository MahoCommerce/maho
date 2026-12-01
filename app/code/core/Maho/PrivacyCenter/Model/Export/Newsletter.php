<?php

/**
 * The newsletter subscriptions of the customer, and the guest subscriptions of the email.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PrivacyCenter
 */

declare(strict_types=1);

use Maho_PrivacyCenter_Model_Subject as Subject;

class Maho_PrivacyCenter_Model_Export_Newsletter extends Maho_PrivacyCenter_Model_Export_AbstractExporter
{
    #[\Override]
    public function getLabel(): string
    {
        return Mage::helper('privacycenter')->__('Newsletter');
    }

    /**
     * @return array<array-key, mixed>
     */
    #[\Override]
    public function export(Subject $subject): array
    {
        $statuses = [
            Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED => 'subscribed',
            Mage_Newsletter_Model_Subscriber::STATUS_NOT_ACTIVE => 'not_active',
            Mage_Newsletter_Model_Subscriber::STATUS_UNSUBSCRIBED => 'unsubscribed',
            Mage_Newsletter_Model_Subscriber::STATUS_UNCONFIRMED => 'unconfirmed',
        ];
        $data = [];
        $subscribers = Mage::getResourceModel('newsletter/subscriber_collection');
        $subscribers->getSelect()->where(
            $subject->getRowsCondition($subscribers->getConnection(), 'main_table.customer_id', 'main_table.subscriber_email', [0]),
            $subject->email,
        );
        foreach ($subscribers as $subscriber) {
            $data[] = $this->clean([
                'email' => $subscriber->getSubscriberEmail(),
                'status' => $statuses[(int) $subscriber->getSubscriberStatus()] ?? (string) $subscriber->getSubscriberStatus(),
                'changed_at' => $subscriber->getChangeStatusAt(),
                'newsletters_sent' => $this->getSentNewsletters((int) $subscriber->getId()),
            ]);
        }
        return $data;
    }

    /**
     * The newsletters that the store sent to the subscriber $subscriberId, and the delivery error of each one.
     *
     * @return list<array<string, mixed>>
     */
    protected function getSentNewsletters(int $subscriberId): array
    {
        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');
        $select = $adapter->select()
            ->from(['l' => $resource->getTableName('newsletter/queue_link')], ['sent_at' => 'letter_sent_at'])
            ->join(['q' => $resource->getTableName('newsletter/queue')], 'q.queue_id = l.queue_id', ['subject' => 'newsletter_subject'])
            ->joinLeft(
                ['p' => $resource->getTableName('newsletter/problem')],
                'p.queue_id = l.queue_id AND p.subscriber_id = l.subscriber_id',
                ['error' => 'problem_error_text'],
            )
            ->where('l.subscriber_id = ?', $subscriberId)
            ->where('l.letter_sent_at IS NOT NULL')
            ->order('l.queue_link_id');
        return $adapter->fetchAll($select);
    }
}
