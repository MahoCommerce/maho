<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @phpstan-import-type SqlCondition from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Adminhtml_Block_Widget_Grid_Column_Filter_Checkbox extends Mage_Adminhtml_Block_Widget_Grid_Column_Filter_Select
{
    #[\Override]
    public function getHtml(): string
    {
        return '<span class="head-massaction">' . parent::getHtml() . '</span>';
    }

    #[\Override]
    protected function _getOptions(): array
    {
        return [
            [
                'label' => '',
                'value' => '',
            ],
            [
                'label' => Mage::helper('adminhtml')->__('Yes'),
                'value' => 1,
            ],
            [
                'label' => Mage::helper('adminhtml')->__('No'),
                'value' => 0,
            ],
        ];
    }

    /**
     * @return SqlCondition the column value to match, or a value that differs from it or is null
     */
    #[\Override]
    public function getCondition(): array
    {
        if ($this->getValue()) {
            return ['eq' => $this->getColumn()->getValue()];
        }
        return [
            ['neq' => $this->getColumn()->getValue()],
            ['is' => new Maho\Db\Expr('NULL')],
        ];
    }
}
