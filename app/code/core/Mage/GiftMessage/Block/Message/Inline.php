<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_GiftMessage
 */

declare(strict_types=1);

/**
 * Gift message inline edit form
 *
 * @package    Mage_GiftMessage
 */
class Mage_GiftMessage_Block_Message_Inline extends Mage_Core_Block_Template
{
    protected ?\Maho\DataObject $_entity = null;
    protected ?string $_type = null;
    protected ?Mage_GiftMessage_Model_Message $_giftMessage = null;

    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setTemplate('giftmessage/inline.phtml');
    }

    /**
     * Set entity
     *
     * @return $this
     */
    public function setEntity(Maho\DataObject $entity): static
    {
        $this->_entity = $entity;
        return $this;
    }

    /**
     * Get entity
     */
    public function getEntity(): ?\Maho\DataObject
    {
        return $this->_entity;
    }

    /**
     * Set type
     *
     * @return $this
     */
    public function setType(string $type): static
    {
        $this->_type = $type;
        return $this;
    }

    /**
     * Get type
     *
     * @return string
     */
    public function getType(): ?string
    {
        return $this->_type;
    }

    /**
     * Check if entity has gift message
     */
    public function hasGiftMessage(): bool
    {
        return $this->getEntity()->getGiftMessageId() > 0;
    }

    /**
     * Init message
     *
     * @return $this
     */
    protected function _initMessage(): static
    {
        /** @var Mage_GiftMessage_Helper_Message $helper */
        $helper = $this->helper('giftmessage/message');
        $this->_giftMessage = $helper->getGiftMessage($this->getEntity()->getGiftMessageId() === null ? null : (int) $this->getEntity()->getGiftMessageId());
        return $this;
    }

    /**
     * Get default value for From field
     *
     * @return string
     */
    public function getDefaultFrom(): ?string
    {
        if (Mage::getSingleton('customer/session')->isLoggedIn()) {
            return Mage::getSingleton('customer/session')->getCustomer()->getName();
        }
        return $this->getEntity()->getBillingAddress()->getName();
    }

    /**
     * Get default value for To field
     *
     * @return string
     */
    public function getDefaultTo(): ?string
    {
        if ($this->getEntity()->getShippingAddress()) {
            return $this->getEntity()->getShippingAddress()->getName();
        }
        return $this->getEntity()->getName();
    }

    /**
     * Retrieve message
     *
     * @return Mage_GiftMessage_Model_Message
     */
    public function getMessage(?Mage_Sales_Model_Quote_Item_Abstract $entity = null): ?Mage_GiftMessage_Model_Message
    {
        if (is_null($this->_giftMessage)) {
            $this->_initMessage();
        }

        if ($entity) {
            if (!$entity->getGiftMessage()) {
                /** @var Mage_GiftMessage_Helper_Message $helper */
                $helper = $this->helper('giftmessage/message');
                $entity->setGiftMessage($helper->getGiftMessage($entity->getGiftMessageId() === null ? null : (int) $entity->getGiftMessageId()));
            }
            return $entity->getGiftMessage();
        }

        return $this->_giftMessage;
    }

    /**
     * Retrieve items
     *
     * @return list<Mage_Sales_Model_Quote_Item_Abstract>
     */
    public function getItems(): array
    {
        if (!$this->getData('items')) {
            $items = [];

            $entityItems = $this->getEntity()->getAllItems();
            Mage::dispatchEvent('gift_options_prepare_items', ['items' => $entityItems]);

            foreach ($entityItems as $item) {
                if ($item->getParentItem()) {
                    continue;
                }
                if ($this->isItemMessagesAvailable($item) || $item->getIsGiftOptionsAvailable()) {
                    $items[] = $item;
                }
            }
            $this->setData('items', $items);
        }
        return $this->getData('items');
    }

    /**
     * Retrieve additional url
     */
    public function getAdditionalUrl(): string
    {
        return $this->getUrl('*/*/getAdditional');
    }

    /**
     * Check if items are available
     */
    public function isItemsAvailable(): bool
    {
        return count($this->getItems()) > 0;
    }

    /**
     * Return items count
     */
    public function countItems(): int
    {
        return count($this->getItems());
    }

    /**
     * Check if items has messages
     */
    public function getItemsHasMesssages(): bool
    {
        return array_any($this->getItems(), fn(\Mage_Sales_Model_Quote_Item_Abstract $item) => $item->getGiftMessageId());
    }

    /**
     * Check if entity has message
     */
    public function getEntityHasMessage(): bool
    {
        return $this->getEntity()->getGiftMessageId() > 0;
    }

    /**
     * Return escaped value
     *
     * @param string $value
     * @return string
     */
    public function getEscaped(?string $value, string $defaultValue = ''): ?string
    {
        if ($value === null || strlen($value) == 0) {
            return $this->escapeHtml((string) $defaultValue);
        }
        return $this->escapeHtml(trim($value));
    }

    /**
     * Check availability of giftmessages for specified entity
     */
    public function isMessagesAvailable(): bool|int
    {
        /** @var Mage_GiftMessage_Helper_Message $helper */
        $helper = $this->helper('giftmessage/message');
        return $helper->isMessagesAvailable($helper::TYPE_CONFIG, $this->getEntity());
    }

    /**
     * Check availability of giftmessages for specified entity item
     *
     * @param Mage_Sales_Model_Quote_Item $item
     */
    public function isItemMessagesAvailable(?Mage_Sales_Model_Quote_Item $item): bool|int
    {
        return Mage::helper('giftmessage/message')->isMessagesAvailable('item', $item);
    }

    public function setDontDisplayContainer(?bool $value = true): static
    {
        return $this->setData('dont_display_container', $value);
    }
}
