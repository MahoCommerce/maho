<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Sales_Order_Comments_View extends Mage_Adminhtml_Block_Template
{
    /**
     * Retrieve required options from parent
     */
    #[\Override]
    protected function _beforeToHtml(): static
    {
        if (!$this->getParentBlock()) {
            Mage::throwException(Mage::helper('adminhtml')->__('Invalid parent block for this block.'));
        }
        $this->setEntity($this->getParentBlock()->getSource());
        return parent::_beforeToHtml();
    }

    #[\Override]
    protected function _prepareLayout(): static
    {
        $button = $this->getLayout()->createBlock('adminhtml/widget_button')
            ->setData([
                'id'      => 'submit_comment_button',
                'label'   => Mage::helper('sales')->__('Submit'),
                'class'   => 'save',
            ]);
        $this->setChild('submit_button', $button);

        return parent::_prepareLayout();
    }

    public function getSubmitUrl(): string
    {
        return $this->getUrl('*/*/addComment', ['id' => $this->getEntity()->getId()]);
    }

    public function canSendCommentEmail(): bool
    {
        return match ($this->getParentType()) {
            'invoice' => Mage::helper('sales')->canSendInvoiceCommentEmail(
                $this->getEntity()->getOrder()->getStore()->getId(),
            ),
            'shipment' => Mage::helper('sales')->canSendShipmentCommentEmail(
                $this->getEntity()->getOrder()->getStore()->getId(),
            ),
            'creditmemo' => Mage::helper('sales')->canSendCreditmemoCommentEmail(
                $this->getEntity()->getOrder()->getStore()->getId(),
            ),
            default => true,
        };
    }

    /**
     * Replace links in string
     *
     * @param array<string>|float|int|string|false|null $data
     * @param null|string[] $allowedTags
     * @return ($data is array ? array<?string> : ?string)
     */
    #[\Override]
    public function escapeHtml(array|string|int|float|false|null $data, ?array $allowedTags = null): array|string|null
    {
        if (is_array($data)) {
            return parent::escapeHtml($data, $allowedTags);
        }
        return Mage::helper('adminhtml/sales')->escapeHtmlWithLinks(is_scalar($data) ? (string) $data : null, $allowedTags);
    }
}
