<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_GiftMessage
 */

class Mage_GiftMessage_Helper_Message extends Mage_Core_Helper_Data
{
    /**
     * Giftmessages allow section in configuration
     */
    public const string XPATH_CONFIG_GIFT_MESSAGE_ALLOW_ITEMS = 'sales/gift_options/allow_items';
    public const string XPATH_CONFIG_GIFT_MESSAGE_ALLOW_ORDER = 'sales/gift_options/allow_order';

    public const string TYPE_CONFIG        = 'config';
    public const string TYPE_ITEM          = 'item';
    public const string TYPE_ITEMS         = 'items';
    public const string TYPE_ORDER         = 'order';
    public const string TYPE_ORDER_ITEM    = 'order_item';

    #[\Override]
    protected $_moduleName = 'Mage_GiftMessage';

    /**
     * Next id for edit gift message block
     *
     * @var int
     */
    protected $_nextId = 0;

    /**
     * Inner cache
     *
     * @var array<string, mixed>
     */
    protected array $_innerCache = [];

    /**
     * Retrieve inline giftmessage edit form for specified entity
     *
     * @param string $type
     * @param bool $dontDisplayContainer
     * @return string
     */
    public function getInline($type, \Maho\DataObject $entity, $dontDisplayContainer = false)
    {
        if ($type !== 'onepage_checkout'
            && !$this->isMessagesAvailable($type, $entity)
        ) {
            return '';
        }

        return Mage::getSingleton('core/layout')->createBlock('giftmessage/message_inline')
            ->setId('giftmessage_form_' . $this->_nextId++)
            ->setDontDisplayContainer($dontDisplayContainer)
            ->setEntity($entity)
            ->setType($type)->toHtml();
    }

    /**
     * Check availability of giftmessages for specified entity.
     *
     * @param self::TYPE_* $type $type
     * @param bool|int|Mage_Core_Model_Store|null|string $store
     * @return bool
     */
    public function isMessagesAvailable($type, \Maho\DataObject $entity, $store = null)
    {
        switch ($type) {
            case self::TYPE_ITEMS:
                $items = $entity->getAllItems();
                if (!is_array($items) || empty($items)) {
                    return Mage::getStoreConfigFlag(self::XPATH_CONFIG_GIFT_MESSAGE_ALLOW_ITEMS, $store);
                }
                if ($entity instanceof Mage_Sales_Model_Quote) {
                    $_type = self::TYPE_ITEM;
                } else {
                    $_type = self::TYPE_ORDER_ITEM;
                }

                foreach ($items as $item) {
                    if ($item->getParentItem()) {
                        continue;
                    }
                    return $this->isMessagesAvailable($_type, $item, $store);
                }
                // no break
            case self::TYPE_ITEM:
                return $this->_getDependenceFromStoreConfig(
                    $entity->getProduct()->getGiftMessageAvailable(),
                    $store,
                );
            case self::TYPE_ORDER_ITEM:
                return $this->_getDependenceFromStoreConfig(
                    $entity->getGiftMessageAvailable(),
                    $store,
                );
            default:
                return Mage::getStoreConfigFlag(self::XPATH_CONFIG_GIFT_MESSAGE_ALLOW_ORDER, $store);
        }
    }

    /**
     * Check availability of gift messages from store config if flag eq 2.
     *
     * @param bool $productGiftMessageAllow
     * @param bool|int|Mage_Core_Model_Store|null|string $store
     * @return bool
     */
    protected function _getDependenceFromStoreConfig($productGiftMessageAllow, $store = null)
    {
        $result = Mage::getStoreConfigFlag(self::XPATH_CONFIG_GIFT_MESSAGE_ALLOW_ITEMS, $store);
        if ($productGiftMessageAllow === '' || is_null($productGiftMessageAllow)) {
            return $result;
        }
        return $productGiftMessageAllow;
    }

    /**
     * Alias for isMessagesAvailable(...)
     *
     * @param self::TYPE_* $type
     * @param bool|int|Mage_Core_Model_Store|null|string $store
     * @return bool
     */
    public function getIsMessagesAvailable($type, \Maho\DataObject $entity, $store = null)
    {
        return $this->isMessagesAvailable($type, $entity, $store);
    }

    /**
     * Retrieve escaped and preformatted gift message text for specified entity
     *
     * @return string|null
     */
    public function getEscapedGiftMessage(\Maho\DataObject $entity)
    {
        $message = $this->getGiftMessageForEntity($entity);
        if ($message) {
            return nl2br($this->escapeHtml($message->getMessage()));
        }
        return null;
    }

    /**
     * Retrieve gift message for entity. If message not exists return null
     *
     * @return Mage_GiftMessage_Model_Message
     */
    public function getGiftMessageForEntity(\Maho\DataObject $entity)
    {
        if ($entity->getGiftMessageId() && !$entity->getGiftMessage()) {
            $message = $this->getGiftMessage($entity->getGiftMessageId());
            $entity->setGiftMessage($message);
        }
        return $entity->getGiftMessage();
    }

    /**
     * Retrieve internal cached data with specified key.
     *
     * If cached data not found return null.
     *
     * @param string $key
     * @return mixed|null
     */
    public function getCached($key)
    {
        if ($this->isCached($key)) {
            return $this->_innerCache[$key];
        }

        return null;
    }

    /**
     * Check availability for internal cached data with specified key
     *
     * @param string $key
     * @return bool
     */
    public function isCached($key)
    {
        return isset($this->_innerCache[$key]);
    }

    /**
     * Set internal cache data with specified key
     *
     * @param string $key
     * @param mixed $value
     * @return $this
     */
    public function setCached($key, $value)
    {
        $this->_innerCache[$key] = $value;
        return $this;
    }

    /**
     * Check availability for onepage checkout items
     *
     * @param Mage_Sales_Model_Quote $quote
     * @param Mage_Core_Model_Store|integer $store
     * @return bool
     */
    public function getAvailableForQuoteItems($quote, $store = null)
    {
        foreach ($quote->getAllItems() as $item) {
            if ($this->isMessagesAvailable('item', $item, $store)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Retrieve gift message with specified id
     *
     * @param int $messageId
     * @return Mage_GiftMessage_Model_Message
     */
    public function getGiftMessage($messageId = null)
    {
        $message = Mage::getModel('giftmessage/message');
        if (!is_null($messageId)) {
            $message->load($messageId);
        }

        return $message;
    }
}
