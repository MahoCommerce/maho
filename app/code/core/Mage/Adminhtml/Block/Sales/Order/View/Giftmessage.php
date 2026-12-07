<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Block_Sales_Order_View_Giftmessage extends Mage_Adminhtml_Block_Widget
{
    /**
     * Entity for editing of gift message
     */
    protected ?Mage_Sales_Model_Order $_entity = null;

    /**
     * Retrieve order model instance
     *
     * @return Mage_Sales_Model_Order
     */
    public function getOrder(): ?Mage_Sales_Model_Order
    {
        return Mage::registry('current_order');
    }

    /**
     * Giftmessage object
     */
    protected ?Mage_GiftMessage_Model_Message $_giftMessage = null;

    #[\Override]
    protected function _beforeToHtml(): ?static
    {
        if ($this->isModuleOutputEnabled('Mage_GiftMessage')) {
            if ($this->getParentBlock() && ($order = $this->getOrder())) {
                $this->setEntity($order);
            }
            return parent::_beforeToHtml();
        }
        return parent::_beforeToHtml();
    }

    /**
     * @return $this
     */
    #[\Override]
    protected function _prepareLayout(): static
    {
        if ($this->isModuleOutputEnabled('Mage_GiftMessage')) {
            $this->setChild(
                'save_button',
                $this->getLayout()->createBlock('adminhtml/widget_button')
                    ->setData([
                        'label'   => Mage::helper('giftmessage')->__('Save Gift Message'),
                        'class'   => 'save',
                    ]),
            );
        }
        return $this;
    }

    /**
     * @throws Exception
     */
    public function getSaveButtonHtml(): string
    {
        $this->getChild('save_button')->setOnclick(
            'GiftMessagesController.saveGiftMessage(\'' . $this->getHtmlId() . '\')',
        );

        return $this->getChildHtml('save_button');
    }

    /**
     * Set entity for form
     *
     * @param Mage_Sales_Model_Order $entity
     * @return $this
     */
    public function setEntity(\Maho\DataObject $entity): static
    {
        $this->_entity  = $entity;
        return $this;
    }

    /**
     * Retrieve entity for form
     *
     * @return Mage_Sales_Model_Order
     * @throws Exception
     */
    public function getEntity(): ?Mage_Sales_Model_Order
    {
        if (is_null($this->_entity)) {
            $this->setEntity(Mage::getModel('sales/order'));
            $this->getEntity()->load($this->getRequest()->getParam('entity'));
        }
        return $this->_entity;
    }

    /**
     * Retrieve default value for giftmessage sender
     *
     * @return string
     * @throws Exception
     */
    public function getDefaultSender(): ?string
    {
        if (!$this->getEntity()) {
            return '';
        }

        if ($this->getEntity()->getOrder()) {
            return $this->getEntity()->getOrder()->getCustomerName();
        }

        return $this->getEntity()->getCustomerName();
    }

    /**
     * Retrieve default value for giftmessage recipient
     *
     * @return string
     * @throws Exception
     */
    public function getDefaultRecipient(): ?string
    {
        if (!$this->getEntity()) {
            return '';
        }

        if ($this->getEntity()->getOrder()) {
            if ($this->getEntity()->getOrder()->getShippingAddress()) {
                return $this->getEntity()->getOrder()->getShippingAddress()->getName();
            }

            if ($this->getEntity()->getOrder()->getBillingAddress()) {
                return $this->getEntity()->getOrder()->getBillingAddress()->getName();
            }
        }

        if ($this->getEntity()->getShippingAddress()) {
            return $this->getEntity()->getShippingAddress()->getName();
        }

        if ($this->getEntity()->getBillingAddress()) {
            return $this->getEntity()->getBillingAddress()->getName();
        }

        return '';
    }

    /**
     * Retrieve real name for field
     *
     * @throws Exception
     */
    public function getFieldName(string $name): string
    {
        return 'giftmessage[' . $this->getEntity()->getId() . '][' . $name . ']';
    }

    /**
     * Retrieve real html id for field
     *
     * @throws Exception
     */
    public function getFieldId(string $id): string
    {
        return $this->getFieldIdPrefix() . $id;
    }

    /**
     * Retrieve field html id prefix
     *
     * @throws Exception
     */
    public function getFieldIdPrefix(): string
    {
        return 'giftmessage_order_' . $this->getEntity()->getId() . '_';
    }

    /**
     * Initialize gift message for entity
     *
     * @return $this
     * @throws Exception
     */
    protected function _initMessage(): static
    {
        /** @var Mage_GiftMessage_Helper_Message $helper */
        $helper = $this->helper('giftmessage/message');
        $this->_giftMessage = $helper->getGiftMessage($this->getEntity()->getGiftMessageId() === null ? null : (int) $this->getEntity()->getGiftMessageId());

        // init default values for giftmessage form
        if (!$this->getMessage()->getSender()) {
            $this->getMessage()->setSender($this->getDefaultSender());
        }
        if (!$this->getMessage()->getRecipient()) {
            $this->getMessage()->setRecipient($this->getDefaultRecipient());
        }

        return $this;
    }

    /**
     * Retrieve gift message for entity
     *
     * @return Mage_GiftMessage_Model_Message
     * @throws Exception
     */
    public function getMessage(): ?Mage_GiftMessage_Model_Message
    {
        if (is_null($this->_giftMessage)) {
            $this->_initMessage();
        }

        return $this->_giftMessage;
    }

    /**
     * @throws Exception
     */
    public function getSaveUrl(): string
    {
        return $this->getUrl(
            '*/sales_order_view_giftmessage/save',
            [
                'entity' => $this->getEntity()->getId(),
                'type'  => 'order',
                'reload' => 1,
            ],
        );
    }

    /**
     * Retrieve block html id
     *
     * @throws Exception
     */
    #[\Override]
    public function getHtmlId(): string
    {
        return substr($this->getFieldIdPrefix(), 0, -1);
    }

    /**
     * Indicates that block can display giftmessages form
     *
     * @throws Exception
     */
    public function canDisplayGiftmessage(): bool
    {
        if (!$this->isModuleOutputEnabled('Mage_GiftMessage')) {
            return false;
        }
        /** @var Mage_GiftMessage_Helper_Message $helper */
        $helper = $this->helper('giftmessage/message');
        return $helper->getIsMessagesAvailable($helper::TYPE_ORDER, $this->getEntity(), $this->getEntity()->getStoreId());
    }
}
