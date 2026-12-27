<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\Queue\QueueManager;
use Maho\Queue\Transport\DbTransport;

uses(Tests\MahoBackendTestCase::class);

const NEWSLETTER_TEST_PREFIX = 'queue-send-test';

function makeNewsletterCampaign(
    int $recipients,
    ?string $startAt = 'now',
    int $status = Mage_Newsletter_Model_Queue::STATUS_SENDING,
    int $type = Mage_Newsletter_Model_Template::TYPE_HTML,
    string $text = '<p>Hello</p>',
): Mage_Newsletter_Model_Queue {
    /** @var Mage_Newsletter_Model_Template $template */
    $template = Mage::getModel('newsletter/template');
    $template->setTemplateCode(NEWSLETTER_TEST_PREFIX . ' ' . uniqid())
        ->setTemplateType($type)
        ->setTemplateSubject('Campaign')
        ->setTemplateSenderName('Shop')
        ->setTemplateSenderEmail('shop@example.com')
        ->setTemplateText($text)
        ->save();

    /** @var Mage_Newsletter_Model_Queue $queue */
    $queue = Mage::getModel('newsletter/queue');
    $queue->setTemplateId($template->getId())
        ->setNewsletterType($type)
        ->setNewsletterSubject('Campaign')
        ->setNewsletterSenderName('Shop')
        ->setNewsletterSenderEmail('shop@example.com')
        ->setNewsletterText($text)
        ->setQueueStatus($status)
        ->setQueueStartAt($startAt === null ? null : Mage::app()->getLocale()->formatDateForDb($startAt))
        ->save();

    $subscriberIds = [];
    for ($i = 0; $i < $recipients; $i++) {
        $subscriberIds[] = (int) makeNewsletterSubscriber()->getId();
    }

    if ($subscriberIds !== []) {
        $queue->addSubscribersToQueue($subscriberIds);
    }

    return $queue;
}

function makeNewsletterSubscriber(int $storeId = 1): Mage_Newsletter_Model_Subscriber
{
    /** @var Mage_Newsletter_Model_Subscriber $subscriber */
    $subscriber = Mage::getModel('newsletter/subscriber');
    $subscriber->setStoreId($storeId)
        ->setSubscriberEmail(NEWSLETTER_TEST_PREFIX . '-' . uniqid() . '@example.com')
        ->setSubscriberStatus(Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED)
        ->save();

    return $subscriber;
}

function newsletterQueueRows(?int $queueId = null): array
{
    $rows = array_values(array_filter(
        fetchQueueRows(),
        fn(array $row): bool => $row['message_class'] === Mage_Newsletter_Model_Queue_SendMessage::class,
    ));

    if ($queueId === null) {
        return $rows;
    }

    return array_values(array_filter($rows, function (array $row) use ($queueId): bool {
        $envelope = QueueManager::serializer()->decode([
            'body' => (string) $row['body'],
            'headers' => ['type' => (string) $row['message_class']],
        ]);

        return $envelope->getMessage()->queueId === $queueId;
    }));
}

function newsletterEmailRows(): array
{
    return array_values(array_filter(
        fetchQueueRows(),
        fn(array $row): bool => $row['message_class'] === Mage_Core_Model_Email_SendMessage::class,
    ));
}

function newsletterLinkRows(int $queueId): array
{
    $adapter = queueAdapter();
    $table = Mage::getSingleton('core/resource')->getTableName('newsletter/queue_link');

    return $adapter->fetchAll(
        $adapter->select()->from($table)->where('queue_id = ?', $queueId)->order('queue_link_id ASC'),
    );
}

beforeEach(function (): void {
    QueueManager::reset();
    clearQueueTable();
    Mage::app()->getStore()->setConfig(Mage_Newsletter_Helper_Data::XML_PATH_SEND_BATCH_SIZE, '2');
});

afterEach(function (): void {
    clearQueueTable();
    QueueManager::reset();

    // Campaigns, links and store links all cascade from the template
    $templates = Mage::getResourceModel('newsletter/template_collection')
        ->addFieldToFilter('template_code', ['like' => NEWSLETTER_TEST_PREFIX . '%']);
    foreach ($templates as $template) {
        $template->delete();
    }
    $subscribers = Mage::getResourceModel('newsletter/subscriber_collection')
        ->addFieldToFilter('subscriber_email', ['like' => NEWSLETTER_TEST_PREFIX . '%']);
    foreach ($subscribers as $subscriber) {
        $subscriber->delete();
    }
});

it('dispatches one batch onto the newsletter queue and dedupes repeat dispatches', function (): void {
    $queue = makeNewsletterCampaign(1);

    $queue->scheduleSending();
    $queue->scheduleSending();

    $rows = newsletterQueueRows((int) $queue->getId());
    expect($rows)->toHaveCount(1);
    expect($rows[0]['queue'])->toBe(Mage_Newsletter_Model_Queue::QUEUE_NAME);
    expect($rows[0]['status'])->toBe(DbTransport::STATUS_PENDING);
    expect($rows[0]['dedupe_key'])->toBe('newsletter_' . $queue->getId());
});

it('queues nothing for a campaign scheduled for later', function (): void {
    $queue = makeNewsletterCampaign(1, '+1 hour', Mage_Newsletter_Model_Queue::STATUS_NEVER);

    $queue->scheduleSending();

    expect(newsletterQueueRows((int) $queue->getId()))->toHaveCount(0);
    expect($queue->isReadyToSend())->toBeFalse();
});

it('dispatches a scheduled campaign once its start date is moved up', function (): void {
    $queue = makeNewsletterCampaign(1, '+1 day', Mage_Newsletter_Model_Queue::STATUS_NEVER);

    $queue->scheduleSending();
    $queue->setQueueStartAt(Mage::app()->getLocale()->formatDateForDb('now'))->save();
    $queue->scheduleSending();

    $rows = newsletterQueueRows((int) $queue->getId());
    expect($rows)->toHaveCount(1);
    expect($rows[0]['available_at'])->toBeLessThanOrEqual(Mage_Core_Model_Locale::nowUtc());
});

it('sends a batch, marks its recipients and chains the next batch', function (): void {
    $queue = makeNewsletterCampaign(3);

    Mage::getSingleton('newsletter/queue_sendMessageHandler')
        ->__invoke(new Mage_Newsletter_Model_Queue_SendMessage((int) $queue->getId()));

    $sent = array_filter(newsletterLinkRows((int) $queue->getId()), fn(array $row): bool => $row['letter_sent_at'] !== null);
    expect($sent)->toHaveCount(2);

    $emails = newsletterEmailRows();
    expect($emails)->toHaveCount(2);
    expect($emails[0]['queue'])->toBe(Mage_Newsletter_Model_Queue::QUEUE_NAME);

    expect(newsletterQueueRows((int) $queue->getId()))->toHaveCount(1);

    $queue->load($queue->getId());
    expect((int) $queue->getQueueStatus())->toBe(Mage_Newsletter_Model_Queue::STATUS_SENDING);
    expect($queue->getUnsentSubscribersCount())->toBe(1);
});

it('sends a builder campaign as an email of the email builder, with the newsletter footer and a link to unsubscribe for each subscriber', function (): void {
    $queue = makeNewsletterCampaign(
        1,
        type: Mage_Newsletter_Model_Template::TYPE_BUILDER,
        text: '<h1>Sale</h1>',
    );

    Mage::getSingleton('newsletter/queue_sendMessageHandler')
        ->__invoke(new Mage_Newsletter_Model_Queue_SendMessage((int) $queue->getId()));

    $emails = newsletterEmailRows();
    expect($emails)->toHaveCount(1);
    $message = QueueManager::serializer()->decode([
        'body' => (string) $emails[0]['body'],
        'headers' => ['type' => (string) $emails[0]['message_class']],
    ])->getMessage();

    expect($message->body)->toStartWith('<!DOCTYPE html>')
        ->and($message->body)->toContain('class="card"')
        ->and($message->body)->toContain('Sale</h1>')
        ->and($message->body)->toContain('subscribed to the newsletter of')
        ->and($message->body)->toMatch('#href="[^"]*newsletter/subscriber/unsubscribe/[^"]*"#')
        ->and($message->body)->not->toContain('{{');
});

it('keeps the cron sweep out of a campaign whose chain is still running', function (): void {
    $queue = makeNewsletterCampaign(3);

    Mage::getSingleton('newsletter/queue_sendMessageHandler')
        ->__invoke(new Mage_Newsletter_Model_Queue_SendMessage((int) $queue->getId()));

    $rows = newsletterQueueRows((int) $queue->getId());
    expect($rows)->toHaveCount(1);
    expect($rows[0]['dedupe_key'])->toBe('newsletter_' . $queue->getId());

    Mage::helper('newsletter')->scheduleDueQueues();

    expect(newsletterQueueRows((int) $queue->getId()))->toHaveCount(1);
});

it('finishes the campaign once the last batch has gone out', function (): void {
    $queue = makeNewsletterCampaign(1);

    Mage::getSingleton('newsletter/queue_sendMessageHandler')
        ->__invoke(new Mage_Newsletter_Model_Queue_SendMessage((int) $queue->getId()));

    expect(newsletterEmailRows())->toHaveCount(1);
    expect(newsletterQueueRows((int) $queue->getId()))->toHaveCount(0);

    $queue->load($queue->getId());
    expect((int) $queue->getQueueStatus())->toBe(Mage_Newsletter_Model_Queue::STATUS_SENT);
    expect($queue->getQueueFinishAt())->not->toBeNull();
});

it('starts a campaign left as not sent once its batch is handled', function (): void {
    $queue = makeNewsletterCampaign(3, 'now', Mage_Newsletter_Model_Queue::STATUS_NEVER);

    Mage::getSingleton('newsletter/queue_sendMessageHandler')
        ->__invoke(new Mage_Newsletter_Model_Queue_SendMessage((int) $queue->getId()));

    $queue->load($queue->getId());
    expect((int) $queue->getQueueStatus())->toBe(Mage_Newsletter_Model_Queue::STATUS_SENDING);
});

it('sends nothing for a paused campaign', function (): void {
    $queue = makeNewsletterCampaign(2, 'now', Mage_Newsletter_Model_Queue::STATUS_PAUSE);

    $queue->scheduleSending();
    Mage::getSingleton('newsletter/queue_sendMessageHandler')
        ->__invoke(new Mage_Newsletter_Model_Queue_SendMessage((int) $queue->getId()));

    expect(fetchQueueRows())->toHaveCount(0);
    $sent = array_filter(newsletterLinkRows((int) $queue->getId()), fn(array $row): bool => $row['letter_sent_at'] !== null);
    expect($sent)->toBeEmpty();
});

it('leaves the campaign alone while another batch holds the lock', function (): void {
    $queue = makeNewsletterCampaign(2);
    $lock = Mage::getSingleton('core/lock');

    expect($lock->acquire('newsletter_queue_' . $queue->getId()))->toBeTrue();
    try {
        Mage::getSingleton('newsletter/queue_sendMessageHandler')
            ->__invoke(new Mage_Newsletter_Model_Queue_SendMessage((int) $queue->getId()));
    } finally {
        $lock->release('newsletter_queue_' . $queue->getId());
    }

    expect(fetchQueueRows())->toHaveCount(0);
});

it('links recipients at the first batch, not at save', function (): void {
    $queue = makeNewsletterCampaign(0, 'now', Mage_Newsletter_Model_Queue::STATUS_NEVER);
    $subscriber = makeNewsletterSubscriber();

    $queue->setStores([1])->save();
    expect(newsletterLinkRows((int) $queue->getId()))->toHaveCount(0);

    Mage::getSingleton('newsletter/queue_sendMessageHandler')
        ->__invoke(new Mage_Newsletter_Model_Queue_SendMessage((int) $queue->getId()));

    $linked = array_map(intval(...), array_column(newsletterLinkRows((int) $queue->getId()), 'subscriber_id'));
    expect($linked)->toContain((int) $subscriber->getId());
});

it('links recipients for a campaign flipped to sending before its first batch', function (): void {
    $queue = makeNewsletterCampaign(0, 'now', Mage_Newsletter_Model_Queue::STATUS_NEVER);
    $subscriber = makeNewsletterSubscriber();

    $queue->setStores([1])->save();
    $queue->setQueueStatus(Mage_Newsletter_Model_Queue::STATUS_SENDING)->save();

    Mage::getSingleton('newsletter/queue_sendMessageHandler')
        ->__invoke(new Mage_Newsletter_Model_Queue_SendMessage((int) $queue->getId()));

    $linked = array_map(intval(...), array_column(newsletterLinkRows((int) $queue->getId()), 'subscriber_id'));
    expect($linked)->toContain((int) $subscriber->getId());
});

it('keeps the stores and the unsent audience of a campaign that has started', function (): void {
    $queue = makeNewsletterCampaign(0, 'now', Mage_Newsletter_Model_Queue::STATUS_NEVER);
    $queue->setStores([1])->save();

    $queue->setQueueStatus(Mage_Newsletter_Model_Queue::STATUS_SENDING)->save();
    $queue->addSubscribersToQueue([(int) makeNewsletterSubscriber()->getId()]);

    $queue->setStores([])->save();

    $reloaded = Mage::getModel('newsletter/queue')->load($queue->getId());
    expect(array_map(intval(...), $reloaded->getStores()))->toBe([1]);
    expect(newsletterLinkRows((int) $queue->getId()))->toHaveCount(1);
});

it('drops a not-yet-sent audience when the campaign stores change', function (): void {
    $queue = makeNewsletterCampaign(2, 'now', Mage_Newsletter_Model_Queue::STATUS_NEVER);
    expect(newsletterLinkRows((int) $queue->getId()))->toHaveCount(2);

    $queue->setStores([])->save();

    expect(newsletterLinkRows((int) $queue->getId()))->toHaveCount(0);
});

it('filters by the recipient count the grid shows for a campaign that has not started', function (): void {
    $queue = makeNewsletterCampaign(0, 'now', Mage_Newsletter_Model_Queue::STATUS_NEVER);
    $queue->setStores([1])->save();
    makeNewsletterSubscriber();
    makeNewsletterSubscriber();

    $displayed = (int) Mage::getResourceModel('newsletter/queue_collection')
        ->addSubscribersInfo()
        ->addFieldToFilter('main_table.queue_id', $queue->getId())
        ->getFirstItem()
        ->getSubscribersTotal();

    expect(newsletterLinkRows((int) $queue->getId()))->toHaveCount(0);
    expect($displayed)->toBeGreaterThanOrEqual(2);

    $filtered = Mage::getResourceModel('newsletter/queue_collection')
        ->addFieldToFilter('subscribers_total', ['eq' => $displayed]);
    expect(array_map(intval(...), array_keys($filtered->getItems())))->toContain((int) $queue->getId());
});

it('refuses any model-layer content change once the campaign has started', function (): void {
    $queue = makeNewsletterCampaign(1);

    $loaded = Mage::getModel('newsletter/queue')->load($queue->getId());
    $loaded->setNewsletterSubject('Changed mid-send');

    expect(fn() => $loaded->save())->toThrow(Mage_Core_Exception::class);

    $reloaded = Mage::getModel('newsletter/queue')->load($queue->getId());
    expect($reloaded->getNewsletterSubject())->toBe('Campaign');
});

it('still lets the send flow change status and finish date of a started campaign', function (): void {
    $queue = makeNewsletterCampaign(1);

    $loaded = Mage::getModel('newsletter/queue')->load($queue->getId());
    $loaded->setQueueStatus(Mage_Newsletter_Model_Queue::STATUS_PAUSE)->save();

    $reloaded = Mage::getModel('newsletter/queue')->load($queue->getId());
    expect((int) $reloaded->getQueueStatus())->toBe(Mage_Newsletter_Model_Queue::STATUS_PAUSE);
});

it('schedules due campaigns only', function (): void {
    $due = makeNewsletterCampaign(1);
    $future = makeNewsletterCampaign(1, '+1 day', Mage_Newsletter_Model_Queue::STATUS_NEVER);

    Mage::helper('newsletter')->scheduleDueQueues();

    expect(newsletterQueueRows((int) $due->getId()))->toHaveCount(1);
    expect(newsletterQueueRows((int) $future->getId()))->toHaveCount(0);
});
