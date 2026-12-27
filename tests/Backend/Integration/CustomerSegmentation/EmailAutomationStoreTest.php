<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('renders an automation email in the store view of the subscriber', function (): void {
    $default = Mage::app()->getDefaultStoreView();
    $store = array_find(Mage::app()->getStores(), static fn(Mage_Core_Model_Store $candidate): bool => $candidate->getId() != $default->getId());
    if ($store === null) {
        $this->markTestSkipped('The installation has one store view.');
    }
    $store->setConfig('web/unsecure/base_link_url', 'http://pest-other.test/');
    $store->setConfig('web/secure/base_link_url', 'http://pest-other.test/');
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    $queueTable = Mage::getSingleton('core/resource')->getTableName('queue_message');
    $lastMessageId = (int) $adapter->fetchOne("SELECT MAX(message_id) FROM {$queueTable}");
    $records = [];

    try {
        $records[] = $customer = Mage::getModel('customer/customer')
            ->setWebsiteId((int) $store->getWebsiteId())
            ->setStoreId((int) $store->getId())
            ->setFirstname('Pest')
            ->setLastname('Segment')
            ->setEmail('pest-segment-' . uniqid() . '@example.com')
            ->setGroupId(1)
            ->save();
        $records[] = Mage::getModel('newsletter/subscriber')
            ->setStoreId((int) $store->getId())
            ->setCustomerId((int) $customer->getId())
            ->setSubscriberEmail($customer->getEmail())
            ->setSubscriberStatus(Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED)
            ->save();
        $records[] = $template = Mage::getModel('newsletter/template')
            ->setTemplateCode('pest_automation ' . uniqid())
            ->setTemplateSubject('Step')
            ->setTemplateSenderName('Pest')
            ->setTemplateSenderEmail('pest@example.com')
            ->setTemplateType(Mage_Core_Model_Template::TYPE_BUILDER)
            ->setTemplateText('<p><a href="{{store url=""}}">Store</a></p>')
            ->save();
        $records[] = $segment = Mage::getModel('customersegmentation/segment')
            ->setName('Pest automation')
            ->setIsActive(true)
            ->setData('auto_email_active', 1)
            ->setWebsiteIds([(int) $store->getWebsiteId()])
            ->save();
        $sequence = Mage::getModel('customersegmentation/emailSequence')->setData([
            'segment_id' => $segment->getId(),
            'trigger_event' => 'enter',
            'template_id' => $template->getId(),
            'step_number' => 1,
            'delay_minutes' => 0,
            'is_active' => 1,
            'max_sends' => 1,
            'generate_coupon' => 0,
        ])->save();
        $progress = Mage::getModel('customersegmentation/sequenceProgress')->setData([
            'customer_id' => $customer->getId(),
            'segment_id' => $segment->getId(),
            'sequence_id' => $sequence->getId(),
            'step_number' => 1,
            'trigger_type' => 'enter',
            'status' => Maho_CustomerSegmentation_Model_SequenceProgress::STATUS_SCHEDULED,
            'scheduled_at' => '2020-01-01 00:00:00',
        ])->save();

        Mage::getModel('customersegmentation/observer_emailAutomation')->processScheduledEmails(new Maho\Event\Observer());

        $progress = Mage::getModel('customersegmentation/sequenceProgress')->load($progress->getId());
        $records[] = $queue = Mage::getModel('newsletter/queue')->load((int) $progress->getQueueId());

        expect($queue->getId())->not->toBeNull()
            ->and((string) $queue->getNewsletterText())->toContain('href="http://pest-other.test/');
    } finally {
        $store->setConfig('web/unsecure/base_link_url', null);
        $store->setConfig('web/secure/base_link_url', null);
        $adapter->delete($queueTable, ['message_id > ?' => $lastMessageId]);
        foreach (array_reverse($records) as $record) {
            if ($record->getId()) {
                $record->delete();
            }
        }
    }
});
