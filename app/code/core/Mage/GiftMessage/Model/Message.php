<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_GiftMessage
 */

declare(strict_types=1);

/**
 * Gift Message model
 *
 * @package    Mage_GiftMessage
 *
 * @method Mage_GiftMessage_Model_Resource_Message _getResource()
 * @method Mage_GiftMessage_Model_Resource_Message getResource()
 * @method Mage_GiftMessage_Model_Resource_Message_Collection getCollection()
 */
class Mage_GiftMessage_Model_Message extends Mage_Core_Model_Abstract
{
    /**
     * Allowed types of entities for using of gift messages
     *
     * @var array<string, string>
     */
    protected static array $_allowedEntityTypes = [
        'order'         => 'sales/order',
        'order_item'    => 'sales/order_item',
        'order_address' => 'sales/order_address',
        'quote'         => 'sales/quote',
        'quote_item'    => 'sales/quote_item',
        'quote_address' => 'sales/quote_address',
    ];

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('giftmessage/message');
    }

    /**
     * Return model from entity type
     */
    public function getEntityModelByType(?string $type): Mage_Core_Model_Abstract
    {
        $types = self::getAllowedEntityTypes();
        $model = isset($types[$type]) ? Mage::getModel($types[$type]) : false;
        if (!$model instanceof Mage_Core_Model_Abstract) {
            Mage::throwException(Mage::helper('giftmessage')->__('Unknown entity type'));
        }

        return $model;
    }

    /**
     * Checks that gift message is empty
     */
    public function isMessageEmpty(): bool
    {
        return trim($this->getMessage() ?? '') == '';
    }

    /**
     * Return list of allowed entities for using in gift messages
     *
     * @return array<string, string>
     */
    public static function getAllowedEntityTypes(): array
    {
        return self::$_allowedEntityTypes;
    }

    public function getCustomerId(): ?int
    {
        $value = $this->getData('customer_id');
        return $value === null ? null : (int) $value;
    }

    public function setCustomerId(?int $value): static
    {
        return $this->setData('customer_id', $value);
    }

    public function getMessage(): ?string
    {
        $value = $this->getData('message');
        return $value === null ? null : (string) $value;
    }

    public function setMessage(?string $value): static
    {
        return $this->setData('message', $value);
    }

    public function getRecipient(): ?string
    {
        $value = $this->getData('recipient');
        return $value === null ? null : (string) $value;
    }

    public function setRecipient(?string $value): static
    {
        return $this->setData('recipient', $value);
    }

    public function getSender(): ?string
    {
        $value = $this->getData('sender');
        return $value === null ? null : (string) $value;
    }

    public function setSender(?string $value): static
    {
        return $this->setData('sender', $value);
    }

}
