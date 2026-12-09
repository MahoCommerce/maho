<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Currency extends Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Abstract
{
    #[\Override]
    protected ?int $_defaultWidth = 100;

    #[\Override]
    public function render(\Maho\DataObject $row): string
    {
        if ($data = (string) $row->getData($this->getColumn()->getIndex())) {
            $currencyCode = $this->_getCurrencyCode($row);

            if (!$currencyCode) {
                return (string) $data;
            }

            $data = (float) $data * $this->_getRate($row);
            $sign = (bool) (int) $this->getColumn()->getShowNumberSign() && ($data > 0) ? '+' : '';
            $data = Mage::app()->getLocale()->formatCurrency($data, $currencyCode);
            return $sign . $data;
        }
        return (string) $this->getColumn()->getDefault();
    }

    /**
     * Returns currency code, false on error
     */
    protected function _getCurrencyCode(Maho\DataObject $row): string|false
    {
        if ($code = $this->getColumn()->getCurrencyCode()) {
            return (string) $code;
        }
        if ($code = $row->getData($this->getColumn()->getCurrency())) {
            return (string) $code;
        }
        return false;
    }

    /**
     * Get rate for current row, 1 by default
     */
    protected function _getRate(Maho\DataObject $row): float|int
    {
        if ($rate = $this->getColumn()->getRate()) {
            return (float) $rate;
        }
        if (($rateField = $this->getColumn()->getRateField()) && ($rate = $row->getData($rateField))) {
            return (float) $rate;
        }
        return 1;
    }
}
