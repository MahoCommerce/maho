<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * Adminhtml giftmessage save model
 *
 * @package    Mage_Adminhtml
 */
class Mage_Adminhtml_Model_Giftmessage_Save extends \Maho\DataObject
{
    protected bool $_saved = false;

    /**
     * Save the gift messages of the session quote and of its items. Skip the messages of other types.
     *
     * @return $this
     * @throws Throwable
     */
    public function saveAllInQuote()
    {
        foreach ($this->_getGiftmessagesOfTypes(['main', 'item']) as $entityId => $giftmessage) {
            $this->_saveOne($entityId, $giftmessage);
        }

        return $this;
    }

    /**
     * @return bool
     */
    public function getSaved()
    {
        return $this->_saved;
    }

    /**
     * Save the gift messages of an order and of its items. Skip the messages of other types.
     *
     * @return $this
     * @throws Throwable
     */
    public function saveAllInOrder()
    {
        foreach ($this->_getGiftmessagesOfTypes(['order', 'order_item']) as $entityId => $giftmessage) {
            $this->_saveOne($entityId, $giftmessage);
        }

        return $this;
    }

    /**
     * Return the posted gift messages whose type is one of $types.
     *
     * @param list<string> $types
     * @return array<array-key, array<string, mixed>>
     */
    protected function _getGiftmessagesOfTypes(array $types): array
    {
        $giftmessages = $this->getGiftmessages();
        if (!is_array($giftmessages)) {
            return [];
        }
        return array_filter(
            $giftmessages,
            static fn(mixed $giftmessage): bool => is_array($giftmessage) && in_array($giftmessage['type'] ?? null, $types, true),
        );
    }

    /**
     * Save a single gift message
     *
     * @param array<string, mixed> $giftmessage
     * @throws Throwable
     */
    protected function _saveOne(int|string $entityId, array $giftmessage): static
    {
        $entityType = $this->_getMappedType($giftmessage['type']);
        if ($entityType === 'quote' || $entityType === 'quote_item') {
            return $this->_saveOneInQuote($entityType === 'quote' ? null : (int) $entityId, $giftmessage);
        }

        /** @var Mage_GiftMessage_Model_Message $giftmessageModel */
        $giftmessageModel = Mage::getModel('giftmessage/message');
        $entityModel = $giftmessageModel->getEntityModelByType($entityType)->load($entityId);

        if (!$entityModel) {
            return $this;
        }

        if ($entityModel->getGiftMessageId()) {
            $giftmessageModel->load($entityModel->getGiftMessageId());
        }

        $giftmessageModel->addData($giftmessage);

        if ($giftmessageModel->isMessageEmpty() && $giftmessageModel->getId()) {
            // remove empty giftmessage
            $this->_deleteOne($entityModel, $giftmessageModel);
            $this->_saved = false;
        } elseif (!$giftmessageModel->isMessageEmpty()) {
            $giftmessageModel->save();
            $entityModel->setGiftMessageId($giftmessageModel->getId())
                ->save();
            $this->_saved = true;
        }

        return $this;
    }

    /**
     * Save the gift message of the quote, or of its item $itemId, through the cart service.
     *
     * @param array{sender?: string, recipient?: string, message?: string, ...} $giftmessage
     * @return $this
     */
    protected function _saveOneInQuote(?int $itemId, array $giftmessage)
    {
        try {
            /** @var Mage_Checkout_Service_Cart $service */
            $service = Mage::getService('checkout/cart');
            $service->setGiftMessage(
                $this->_getQuote(),
                $itemId,
                (string) ($giftmessage['sender'] ?? ''),
                (string) ($giftmessage['recipient'] ?? ''),
                (string) ($giftmessage['message'] ?? ''),
            );
        } catch (Mage_Core_Exception) {
            // The store does not allow this message, or the item is not in the quote
        }
        return $this;
    }

    /**
     * Delete a single gift message from entity
     *
     * @return $this
     * @throws Throwable
     */
    protected function _deleteOne(Mage_Core_Model_Abstract $entityModel, ?Mage_GiftMessage_Model_Message $giftmessageModel = null)
    {
        $giftmessageModel ??= Mage::getModel('giftmessage/message')
            ->load($entityModel->getGiftMessageId());
        $giftmessageModel->delete();
        $entityModel->setGiftMessageId(0)
            ->save();
        return $this;
    }

    /**
     * Set allowed quote items for gift messages
     *
     * @param array<int|string> $items
     */
    public function setAllowQuoteItems(array $items): static
    {
        $this->_getSession()->setAllowQuoteItemsGiftMessage(array_values(array_map(intval(...), $items)));
        return $this;
    }

    /**
     * Add allowed quote item for gift messages
     *
     * @param int $item
     * @return $this
     */
    public function addAllowQuoteItem($item)
    {
        $items = $this->getAllowQuoteItems();
        if (!in_array($item, $items)) {
            $items[] = $item;
        }
        $this->setAllowQuoteItems($items);

        return $this;
    }

    /**
     * Retrieve allowed quote items for gift messages
     *
     * @return list<int>
     */
    public function getAllowQuoteItems(): array
    {
        return $this->_getSession()->getAllowQuoteItemsGiftMessage() ?? [];
    }

    /**
     * Retrieve allowed quote items products for gift messages
     *
     * @return list<int>
     */
    public function getAllowQuoteItemsProducts(): array
    {
        $result = [];
        foreach ($this->getAllowQuoteItems() as $itemId) {
            $item = $this->_getQuote()->getItemById($itemId);
            if (!$item) {
                continue;
            }
            $result[] = $item->getProduct()->getId();
        }
        return $result;
    }

    /**
     * Checks allowed quote item for gift messages
     *
     * @param \Maho\DataObject $item
     * @return bool
     */
    public function getIsAllowedQuoteItem($item)
    {
        if (!in_array($item->getId(), $this->getAllowQuoteItems())) {
            if ($item->getGiftMessageId() && $this->isGiftMessagesAvailable($item)) {
                $this->addAllowQuoteItem($item->getId());
                return true;
            }
            return false;
        }

        return true;
    }

    /**
     * Retrieve is gift message available for item (product)
     *
     * @param \Maho\DataObject $item
     * @return bool
     */
    public function isGiftMessagesAvailable($item)
    {
        return Mage::helper('giftmessage/message')->getIsMessagesAvailable(
            'item',
            $item,
            $item->getStore(),
        );
    }

    /**
     * Imports quote items for gift messages from products data
     *
     * @param array<int, array<string, mixed>> $products
     */
    public function importAllowQuoteItemsFromProducts(array $products): static
    {
        $allowedItems = $this->getAllowQuoteItems();
        $deleteAllowedItems = [];
        foreach ($products as $productId => $data) {
            $product = Mage::getModel('catalog/product')
                ->setStore($this->_getSession()->getStore())
                ->load($productId);
            $item = $this->_getQuote()->getItemByProduct($product);

            if (!$item) {
                continue;
            }

            if (in_array($item->getId(), $allowedItems)
                && !isset($data['giftmessage'])
            ) {
                $deleteAllowedItems[] = $item->getId();
            } elseif (!in_array($item->getId(), $allowedItems)
                      && isset($data['giftmessage'])
            ) {
                $allowedItems[] = $item->getId();
            }
        }

        $allowedItems = array_diff($allowedItems, $deleteAllowedItems);

        $this->setAllowQuoteItems($allowedItems);
        return $this;
    }

    /**
     * @param array<int, array<string, mixed>> $items
     */
    public function importAllowQuoteItemsFromItems(array $items): static
    {
        $allowedItems = $this->getAllowQuoteItems();
        $deleteAllowedItems = [];
        foreach ($items as $itemId => $data) {
            $item = $this->_getQuote()->getItemById($itemId);

            if (!$item) {
                // Clean not exists items
                $deleteAllowedItems[] = $itemId;
                continue;
            }

            if (in_array($item->getId(), $allowedItems)
                && !isset($data['giftmessage'])
            ) {
                $deleteAllowedItems[] = $item->getId();
            } elseif (!in_array($item->getId(), $allowedItems)
                      && isset($data['giftmessage'])
            ) {
                $allowedItems[] = $item->getId();
            }
        }

        $allowedItems = array_diff($allowedItems, $deleteAllowedItems);
        $this->setAllowQuoteItems($allowedItems);
        return $this;
    }

    /**
     * Retrieve mapped type for entity
     *
     * @param string $type
     * @return string
     */
    protected function _getMappedType($type)
    {
        $map = [
            'main'          =>  'quote',
            'item'          =>  'quote_item',
            'order'         =>  'order',
            'order_item'    =>  'order_item',
        ];

        return $map[$type] ?? null;
    }

    /**
     * Retrieve session object
     *
     * @return Mage_Adminhtml_Model_Session_Quote
     */
    protected function _getSession()
    {
        return Mage::getSingleton('adminhtml/session_quote');
    }

    /**
     * Retrieve quote object
     *
     * @return Mage_Sales_Model_Quote
     */
    protected function _getQuote()
    {
        return $this->_getSession()->getQuote();
    }

    /**
     * @return array<int|string, mixed>|null
     */
    public function getGiftmessages(): ?array
    {
        return $this->getData('giftmessages');
    }

}
