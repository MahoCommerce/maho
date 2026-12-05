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
 * @phpstan-import-type ItemInput from Mage_Adminhtml_Model_Sales_Order_Create
 *
 * A gift message as the admin posts it, with these keys.
 * - type: the entity of the message: main (the quote), item (a quote item), order or order_item
 * - sender, recipient, message: the fields of the message
 * @phpstan-type GiftMessageInput array{type: string, sender?: string, recipient?: string, message?: string}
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
     * Return the posted gift messages whose type is one of $types. Keep only the string fields of the form.
     *
     * @param list<string> $types
     * @return array<int, GiftMessageInput> the gift messages, by entity ID
     */
    protected function _getGiftmessagesOfTypes(array $types): array
    {
        $result = [];
        foreach ($this->getGiftmessages() ?? [] as $entityId => $giftmessage) {
            $type = is_array($giftmessage) ? $giftmessage['type'] ?? null : null;
            if (!is_string($type) || !in_array($type, $types, true)) {
                continue;
            }
            $result[(int) $entityId] = ['type' => $type] + array_filter([
                'sender' => $giftmessage['sender'] ?? null,
                'recipient' => $giftmessage['recipient'] ?? null,
                'message' => $giftmessage['message'] ?? null,
            ], is_string(...));
        }
        return $result;
    }

    /**
     * Save a single gift message
     *
     * @param GiftMessageInput $giftmessage
     * @throws Throwable
     */
    protected function _saveOne(int $entityId, array $giftmessage): static
    {
        $entityType = $this->_getMappedType($giftmessage['type']);
        if ($entityType === 'quote' || $entityType === 'quote_item') {
            return $this->_saveOneInQuote($entityType === 'quote' ? null : $entityId, $giftmessage);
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
     * @param GiftMessageInput $giftmessage
     */
    protected function _saveOneInQuote(?int $itemId, array $giftmessage): static
    {
        try {
            /** @var Mage_Checkout_Service_Cart $service */
            $service = Mage::getService('checkout/cart');
            $service->setGiftMessage(
                $this->_getQuote(),
                $itemId,
                $giftmessage['sender'] ?? '',
                $giftmessage['recipient'] ?? '',
                $giftmessage['message'] ?? '',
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
     * @param array<int> $items the IDs of the quote items
     */
    public function setAllowQuoteItems(array $items): static
    {
        $this->_getSession()->setAllowQuoteItemsGiftMessage(array_values($items));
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
                $this->addAllowQuoteItem((int) $item->getId());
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
     * @param array<int, ItemInput> $items the posted fields, by quote item ID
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
                $deleteAllowedItems[] = (int) $item->getId();
            } elseif (!in_array($item->getId(), $allowedItems)
                      && isset($data['giftmessage'])
            ) {
                $allowedItems[] = (int) $item->getId();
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
