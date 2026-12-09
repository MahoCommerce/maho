<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Sales_Order_Totalbar extends Mage_Adminhtml_Block_Sales_Order_Abstract
{
    /**
     * @var list<array{label: string, value: string, grand: bool}>
     */
    protected array $_totals = [];

    /**
     * Retrieve required options from parent
     */
    #[\Override]
    protected function _beforeToHtml(): static
    {
        if (!$this->getParentBlock()) {
            Mage::throwException(Mage::helper('adminhtml')->__('Invalid parent block for this block.'));
        }
        $this->setOrder($this->getParentBlock()->getOrder());
        $this->setSource($this->getParentBlock()->getSource());
        $this->setCurrency($this->getParentBlock()->getOrder()->getOrderCurrency());

        foreach ($this->getParentBlock()->getOrderTotalbarData() as $v) {
            $this->addTotal($v[0], $v[1], $v[2]);
        }

        return parent::_beforeToHtml();
    }

    /**
     * @return list<array{label: string, value: string, grand: bool}>
     */
    protected function getTotals(): array
    {
        return $this->_totals;
    }

    public function addTotal(string $label, string $value, bool $grand = false): static
    {
        $this->_totals[] = [
            'label' => $label,
            'value' => $value,
            'grand' => $grand,
        ];
        return $this;
    }
}
