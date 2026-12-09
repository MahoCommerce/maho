<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Sales_Order_View_History extends Mage_Adminhtml_Block_Template
{
    #[\Override]
    protected function _prepareLayout(): static
    {
        $onclick = "submitAndReloadArea(document.getElementById('order_history_block').parentNode, '" . $this->getSubmitUrl() . "')";
        $button = $this->getLayout()->createBlock('adminhtml/widget_button')
            ->setData([
                'label'   => Mage::helper('sales')->__('Submit'),
                'class'   => 'save',
                'onclick' => $onclick,
            ]);
        $this->setChild('submit_button', $button);
        return parent::_prepareLayout();
    }

    /**
     * @return array<string, string> the label of each status, by status code
     */
    public function getStatuses(): array
    {
        $state = $this->getOrder()->getState();
        return $this->getOrder()->getConfig()->getStateStatuses($state);
    }

    public function canSendCommentEmail(): bool
    {
        return Mage::helper('sales')->canSendOrderCommentEmail($this->getOrder()->getStore()->getId());
    }

    /**
     * Retrieve order model
     */
    public function getOrder(): ?Mage_Sales_Model_Order
    {
        return Mage::registry('sales_order');
    }

    public function canAddComment(): bool
    {
        return Mage::getSingleton('admin/session')->isAllowed('sales/order/actions/comment')
               && $this->getOrder()->canComment();
    }

    public function getSubmitUrl(): string
    {
        return $this->getUrl('*/*/addComment', ['order_id' => $this->getOrder()->getId()]);
    }

    public function isCustomerNotificationNotApplicable(Mage_Sales_Model_Order_Status_History $history): bool
    {
        return $history->isCustomerNotificationNotApplicable();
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
