<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Newsletter
 */

declare(strict_types=1);

/**
 * Newsletter queue model.
 *
 * @package    Mage_Newsletter
 *
 * @method Mage_Newsletter_Model_Resource_Queue _getResource()
 * @method Mage_Newsletter_Model_Resource_Queue getResource()
 * @method Mage_Newsletter_Model_Resource_Queue_Collection getCollection()
 */
class Mage_Newsletter_Model_Queue extends Mage_Core_Model_Template
{
    /**
     * Newsletter Template object
     *
     * @var Mage_Newsletter_Model_Template|null
     */
    protected $_template;

    /**
     * Subscribers collection
     * @var Mage_Newsletter_Model_Resource_Subscriber_Collection|null
     */
    protected $_subscribersCollection = null;

    /**
     * Save stores flag.
     *
     * @var bool
     */
    protected $_saveStoresFlag = false;

    /**
     * Stores assigned to queue, null until set or loaded.
     *
     * @var list<int>|null
     */
    protected $_stores = null;

    public const int STATUS_NEVER = 0;
    public const int STATUS_SENDING = 1;
    public const int STATUS_CANCEL = 2;
    public const int STATUS_SENT = 3;
    public const int STATUS_PAUSE = 4;

    /**
     * Logical queue carrying both the campaign batches and the newsletters
     * themselves, so a blast can be consumed by a worker of its own
     * (`queue:work --queue=newsletter`) instead of delaying transactional mail.
     */
    public const string QUEUE_NAME = 'newsletter';

    /**
     * Frozen once a campaign has started: later batches must send exactly
     * what the first one did. Status and schedule stay writable.
     */
    public const array FROZEN_AFTER_START = [
        'template_id', 'newsletter_type', 'newsletter_subject', 'newsletter_sender_name',
        'newsletter_sender_email', 'newsletter_text', 'newsletter_styles', 'customer_segment_ids',
    ];

    #[\Override]
    protected function _construct()
    {
        $this->_init('newsletter/queue');
    }

    #[\Override]
    protected function _beforeSave()
    {
        if ((int) $this->getOrigData('queue_status') !== self::STATUS_NEVER) {
            foreach (self::FROZEN_AFTER_START as $field) {
                if ($this->dataHasChangedFor($field)) {
                    Mage::throwException(Mage::helper('newsletter')->__(
                        'A campaign can no longer be edited once it has started; it can only be paused, resumed or cancelled.',
                    ));
                }
            }
        }
        return parent::_beforeSave();
    }

    /**
     * Return: is this queue newly created or not.
     *
     * @return bool
     */
    public function isNew()
    {
        return (is_null($this->getQueueStatus()));
    }

    /**
     * Returns subscribers collection for this queue
     *
     * @return Mage_Newsletter_Model_Resource_Subscriber_Collection
     */
    public function getSubscribersCollection()
    {
        $this->_subscribersCollection ??= Mage::getResourceModel('newsletter/subscriber_collection')
            ->useQueue($this);

        return $this->_subscribersCollection;
    }

    /**
     * Set $_data['queue_start'] based on string from backend, which based on locale.
     *
     * @param string|null $startAt start date of the mailing queue
     * @return $this
     */
    public function setQueueStartAtByString($startAt)
    {
        if (is_null($startAt) || $startAt == '') {
            $this->setQueueStartAt(null);
        } else {
            $locale = Mage::app()->getLocale();
            $utcDate = $locale->storeToUtc(null, $startAt);
            $this->setQueueStartAt($utcDate->format(Mage_Core_Model_Locale::DATETIME_FORMAT));
        }
        return $this;
    }

    /**
     * Whether this campaign may send right now: not cancelled or finished, and
     * its start date has come.
     */
    public function isReadyToSend(): bool
    {
        if (!in_array((int) $this->getQueueStatus(), [self::STATUS_NEVER, self::STATUS_SENDING], true)) {
            return false;
        }

        $startAt = $this->_getStartAtUtc();

        return $startAt !== null && $startAt <= Mage_Core_Model_Locale::nowUtc();
    }

    /**
     * Dispatch a batch of this campaign onto the message queue, but only once
     * its start date has come. A campaign scheduled for later is not parked in
     * the queue as a long-delayed message; the cron that sweeps due campaigns
     * picks it up when its time arrives. The dedupe key makes a repeated
     * dispatch (admin action plus that cron) a no-op while a batch of this
     * campaign is already queued. A handler chaining its own continuation
     * passes $enforceDedupe = false: its own row is still in flight under the
     * key and would swallow the continuation, yet the key must stay on the new
     * message so outside dispatchers keep seeing the chain.
     */
    public function scheduleSending(bool $enforceDedupe = true): self
    {
        if (!$this->getId() || !$this->isReadyToSend()) {
            return $this;
        }

        \Maho\Queue\QueueManager::dispatch(
            new Mage_Newsletter_Model_Queue_SendMessage((int) $this->getId()),
            queue: self::QUEUE_NAME,
            stamps: [new \Maho\Queue\Stamp\DedupeKeyStamp($this->getDispatchDedupeKey(), enforce: $enforceDedupe)],
        );

        return $this;
    }

    /**
     * Every message of a campaign carries this key, so one in flight is enough
     * to make any further dispatch of the same campaign a no-op.
     */
    public function getDispatchDedupeKey(): string
    {
        return self::QUEUE_NAME . '_' . $this->getId();
    }

    /**
     * Recipients of this campaign that have not been sent to yet
     */
    public function getUnsentSubscribersCount(): int
    {
        return (int) Mage::getResourceModel('newsletter/subscriber_collection')
            ->useQueue($this)
            ->useOnlyUnsent()
            ->getSize();
    }

    /**
     * Send messages to subscribers for this queue
     *
     * @param   int     $count
     * @return $this
     */
    public function sendPerSubscriber($count = 20)
    {
        if (!$this->isReadyToSend()) {
            return $this;
        }

        $collection = $this->_loadUnsentBatch($count);

        // An empty batch means either an audience never snapshotted or one that
        // is exhausted; materializing (a no-op past the first time) tells the
        // two apart without paying its guard queries on every full batch.
        if (count($collection->getItems()) === 0) {
            $this->_getResource()->materializeRecipients($this);
            $collection = $this->_loadUnsentBatch($count);
        }

        if (count($collection->getItems()) === 0) {
            $this->_finishQueue();
            return $this;
        }

        // Content and recipients are frozen once the first batch leaves, which
        // is what the edit form and the grid read the status for.
        if ((int) $this->getQueueStatus() === self::STATUS_NEVER) {
            $this->setQueueStatus(self::STATUS_SENDING)->save();
        }

        $sender = Mage::getModel('core/email_template');
        $sender->setSenderName($this->getNewsletterSenderName())
            ->setSenderEmail($this->getNewsletterSenderEmail())
            ->setTemplateType(self::TYPE_HTML)
            ->setTemplateSubject($this->getNewsletterSubject())
            ->setTemplateText($this->getNewsletterText())
            ->setTemplateStyles($this->getNewsletterStyles())
            ->setTemplateFilter(Mage::helper('newsletter')->getTemplateProcessor())
            ->setQueueName(self::QUEUE_NAME);

        /** @var Mage_Newsletter_Model_Subscriber $item */
        foreach ($collection->getItems() as $item) {
            $email = $item->getSubscriberEmail();
            $name = $item->getSubscriberFullName();

            $sender->setDesignConfig(['area' => Mage_Core_Model_App_Area::AREA_FRONTEND, 'store' => (int) $item->getStoreId()]);
            $successSend = $sender->send($email, $name, ['subscriber' => $item, 'is_newsletter' => true]);

            if ($successSend) {
                $item->received($this);
            } else {
                $problem = Mage::getModel('newsletter/problem');
                $notification = Mage::helper('newsletter')->__('Please refer to exeption.log');
                $problem->addSubscriberData($item)
                    ->addQueueData($this)
                    ->addErrorData(new Exception($notification))
                    ->save();
                $item->received($this);
            }
        }

        // A short batch means the list is exhausted; a full one that emptied it
        // finishes now instead of chaining a message just to find that out.
        if (count($collection->getItems()) < $count || $this->getUnsentSubscribersCount() === 0) {
            $this->_finishQueue();
        }
        return $this;
    }

    protected function _loadUnsentBatch(int $count): Mage_Newsletter_Model_Resource_Subscriber_Collection
    {
        $this->_subscribersCollection = null;

        return $this->getSubscribersCollection()
            ->useOnlyUnsent()
            ->showCustomerInfo()
            ->setPageSize($count)
            ->setCurPage(1)
            ->load();
    }

    /**
     * Start date as a UTC 'Y-m-d H:i:s' string, null when the campaign has none
     */
    protected function _getStartAtUtc(): ?string
    {
        $startAt = $this->getQueueStartAt();

        return empty($startAt) ? null : Mage::app()->getLocale()->formatDateForDb($startAt);
    }

    /**
     * Finish queue: set status SENT and update finish date
     *
     * @return $this
     */
    protected function _finishQueue()
    {
        $this->setQueueFinishAt(Mage::app()->getLocale()->formatDateForDb('now'));
        $this->setQueueStatus(self::STATUS_SENT);
        $this->save();

        return $this;
    }

    /**
     * Getter data for saving
     *
     * @return array{template_id: ?int, queue_status: ?int, queue_start_at: ?string, queue_finish_at: ?string}
     */
    public function getDataForSave()
    {
        $data = [];
        $data['template_id'] = $this->getTemplateId();
        $data['queue_status'] = $this->getQueueStatus();
        $data['queue_start_at'] = $this->getQueueStartAt();
        $data['queue_finish_at'] = $this->getQueueFinishAt();
        return $data;
    }

    /**
     * Add subscribers to queue.
     *
     * @param list<int> $subscriberIds
     * @return $this
     */
    public function addSubscribersToQueue(array $subscriberIds)
    {
        $this->_getResource()->addSubscribersToQueue($this, $subscriberIds);
        return $this;
    }

    /**
     * Setter for save stores flag.
     *
     * @param bool|int|string $value
     * @return $this
     */
    public function setSaveStoresFlag($value)
    {
        $this->_saveStoresFlag = (bool) $value;
        return $this;
    }

    /**
     * Getter for save stores flag.
     *
     * @return bool
     */
    public function getSaveStoresFlag()
    {
        return $this->_saveStoresFlag;
    }

    /**
     * Setter for stores of queue.
     *
     * @param array<int|string> $storesIds
     * @return $this
     */
    public function setStores(array $storesIds)
    {
        // Frozen once the campaign has started, like the resource-side guard:
        // caching stores that will never persist would make getStores() lie.
        if ((int) $this->getQueueStatus() !== self::STATUS_NEVER) {
            return $this;
        }

        $this->setSaveStoresFlag(true);
        // Stores live outside _data, so save() would short-circuit without this
        $this->setDataChanges(true);
        $this->_stores = array_values(array_map(intval(...), $storesIds));
        return $this;
    }

    /**
     * Getter for stores of queue.
     *
     * @return list<int>
     */
    public function getStores()
    {
        $this->_stores ??= $this->_getResource()->getStores($this);

        return $this->_stores;
    }

    /**
     * Retrieve Newsletter Template object
     *
     * @return Mage_Newsletter_Model_Template
     */
    public function getTemplate()
    {
        $this->_template ??= Mage::getModel('newsletter/template')
            ->load($this->getTemplateId());
        return $this->_template;
    }

    /**
     * Getter for template type
     *
     * @return int|string
     */
    #[\Override]
    public function getType()
    {
        return $this->getNewsletterType();
    }

    public function getNewsletterSenderEmail(): ?string
    {
        $value = $this->getData('newsletter_sender_email');
        return $value === null ? null : (string) $value;
    }

    public function setNewsletterSenderEmail(?string $value): static
    {
        return $this->setData('newsletter_sender_email', $value);
    }

    public function getNewsletterSenderName(): ?string
    {
        $value = $this->getData('newsletter_sender_name');
        return $value === null ? null : (string) $value;
    }

    public function setNewsletterSenderName(?string $value): static
    {
        return $this->setData('newsletter_sender_name', $value);
    }

    public function getNewsletterStyles(): ?string
    {
        $value = $this->getData('newsletter_styles');
        return $value === null ? null : (string) $value;
    }

    public function setNewsletterStyles(?string $value): static
    {
        return $this->setData('newsletter_styles', $value);
    }

    public function getNewsletterSubject(): ?string
    {
        $value = $this->getData('newsletter_subject');
        return $value === null ? null : (string) $value;
    }

    public function setNewsletterSubject(?string $value): static
    {
        return $this->setData('newsletter_subject', $value);
    }

    public function getNewsletterText(): ?string
    {
        $value = $this->getData('newsletter_text');
        return $value === null ? null : (string) $value;
    }

    public function setNewsletterText(?string $value): static
    {
        return $this->setData('newsletter_text', $value);
    }

    public function getNewsletterType(): ?int
    {
        $value = $this->getData('newsletter_type');
        return $value === null ? null : (int) $value;
    }

    public function setNewsletterType(?int $value): static
    {
        return $this->setData('newsletter_type', $value);
    }

    public function getQueueFinishAt(): ?string
    {
        $value = $this->getData('queue_finish_at');
        return $value === null ? null : (string) $value;
    }

    public function setQueueFinishAt(?string $value): static
    {
        return $this->setData('queue_finish_at', $value);
    }

    public function getQueueStartAt(): ?string
    {
        $value = $this->getData('queue_start_at');
        return $value === null ? null : (string) $value;
    }

    public function setQueueStartAt(?string $value): static
    {
        return $this->setData('queue_start_at', $value);
    }

    public function getQueueStatus(): ?int
    {
        $value = $this->getData('queue_status');
        return $value === null ? null : (int) $value;
    }

    public function setQueueStatus(?int $value): static
    {
        return $this->setData('queue_status', $value);
    }

    public function getTemplateId(): ?int
    {
        $value = $this->getData('template_id');
        return $value === null ? null : (int) $value;
    }

    public function setTemplateId(?int $value): static
    {
        return $this->setData('template_id', $value);
    }

}
