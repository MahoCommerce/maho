<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2021-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @phpstan-import-type StringTree from \Maho\Simplexml\Element
 * The value of a price filter of a grid: the limits of the range and the currency code
 * @phpstan-type PriceFilterValue array{from?: string, to?: string, currency?: string}
 */
class Mage_Adminhtml_Block_Widget_Grid_Column_Filter_Price extends Mage_Adminhtml_Block_Widget_Grid_Column_Filter_Abstract
{
    /**
     * @var array<int, string>|null
     */
    protected ?array $_currencyList = null;
    protected ?Mage_Directory_Model_Currency $_currencyModel = null;

    #[\Override]
    public function getHtml(): string
    {
        $fromLabel = Mage::helper('adminhtml')->__('From');
        $toLabel = Mage::helper('adminhtml')->__('To');

        $html  = '<div class="range filter-price">';
        $html .= '<div class="range-line">'
            . '<span class="label" aria-hidden="true" title="' . $this->quoteEscape($fromLabel) . '">&ge;</span>'
            . '<input type="number" name="' . $this->_getHtmlName() . '[from]" id="' . $this->_getHtmlId() . '_from"'
                . ' aria-label="' . $this->quoteEscape($fromLabel) . '" title="' . $this->quoteEscape($fromLabel) . '"'
                . ' value="' . $this->getEscapedValue('from') . '" class="input-text no-changes"' . $this->_getUnboundFormAttribute() . '></div>';
        $html .= '<div class="range-line">'
            . '<span class="label" aria-hidden="true" title="' . $this->quoteEscape($toLabel) . '">&le;</span>'
            . '<input type="number" name="' . $this->_getHtmlName() . '[to]" id="' . $this->_getHtmlId() . '_to"'
                . ' aria-label="' . $this->quoteEscape($toLabel) . '" title="' . $this->quoteEscape($toLabel) . '"'
                . ' value="' . $this->getEscapedValue('to') . '" class="input-text no-changes"' . $this->_getUnboundFormAttribute() . '></div>';
        if ($this->getDisplayCurrencySelect()) {
            $currencyLabel = Mage::helper('adminhtml')->__('Currency');
            $html .= '<div class="range-line">'
                . '<span class="label" aria-hidden="true"></span>'
                . $this->_getCurrencySelectHtml($currencyLabel) . '</div>';
        }
        $html .= '</div>';

        return $html;
    }

    public function getDisplayCurrencySelect(): bool
    {
        if (!is_null($this->getColumn()->getData('display_currency_select'))) {
            return (bool) $this->getColumn()->getData('display_currency_select');
        }
        return true;
    }

    public function getCurrencyAffect(): bool
    {
        if (!is_null($this->getColumn()->getData('currency_affect'))) {
            return (bool) $this->getColumn()->getData('currency_affect');
        }
        return true;
    }

    protected function _getCurrencyModel(): Mage_Directory_Model_Currency
    {
        $this->_currencyModel ??= Mage::getModel('directory/currency');

        return $this->_currencyModel;
    }

    protected function _getCurrencySelectHtml(?string $label = null): string
    {
        $value = $this->getEscapedValue('currency');
        if (!$value) {
            $value = $this->getColumn()->getCurrencyCode();
        }

        $label = $label ?: Mage::helper('adminhtml')->__('Currency');
        $html  = '';
        $html .= '<select name="' . $this->_getHtmlName() . '[currency]" id="' . $this->_getHtmlId() . '_currency"'
            . ' aria-label="' . $this->quoteEscape($label) . '" title="' . $this->quoteEscape($label) . '"' . $this->_getUnboundFormAttribute() . '>';
        foreach ($this->_getCurrencyList() as $currency) {
            $html .= '<option value="' . $currency . '" ' . ($currency == $value ? 'selected="selected"' : '') . '>'
                . $currency . '</option>';
        }
        $html .= '</select>';
        return $html;
    }

    /**
     * @return array<int, string>
     */
    protected function _getCurrencyList(): array
    {
        $this->_currencyList ??= $this->_getCurrencyModel()->getConfigAllowCurrencies();
        return $this->_currencyList;
    }

    /**
     * @param StringTree|string|null $value
     */
    public function setValue(array|string|null $value): static
    {
        return $this->setData('value', is_array($value) ? array_filter(array_intersect_key($value, array_flip(['from', 'to', 'currency'])), is_string(...)) : null);
    }

    /**
     * @return ($index is null ? PriceFilterValue|null : string|null)
     */
    public function getValue(?string $index = null): array|string|null
    {
        if ($index) {
            return $this->getData('value', $index);
        }
        $value = $this->getData('value');
        if ((isset($value['from']) && $value['from'] !== '')
            || (isset($value['to']) && $value['to'] !== '')
        ) {
            return $value;
        }
        return null;
    }

    /**
     * @return PriceFilterValue|null the from and to prices of the filter in the currency of the column, or null for no filter
     */
    #[\Override]
    public function getCondition(): ?array
    {
        $value = $this->getValue();

        if (isset($value['currency']) && $this->getCurrencyAffect()) {
            $displayCurrency = $value['currency'];
        } else {
            $displayCurrency = $this->getColumn()->getCurrencyCode();
        }
        $rate = $this->_getRate($displayCurrency, $this->getColumn()->getCurrencyCode());
        if ($rate === null) {
            // Filter at parity rather than on zero bounds, with the miss on the record
            Mage::helper('directory')->warnMissingRate(
                (string) $displayCurrency,
                (string) $this->getColumn()->getCurrencyCode(),
                'a grid price filter',
            );
            $rate = 1.0;
        }

        foreach (['from', 'to'] as $key) {
            if (isset($value[$key]) && is_numeric($value[$key])) {
                $value[$key] = sprintf('%F', $value[$key] * $rate);
            }
        }

        $this->prepareRates($displayCurrency);
        return $value;
    }

    protected function _getRate(?string $from, ?string $to): ?float
    {
        return Mage::helper('directory')->getAnyRate((string) $from, (string) $to);
    }

    public function prepareRates(?string $displayCurrency): void
    {
        $storeCurrency = $this->getColumn()->getCurrencyCode();

        $rate = $this->_getRate($storeCurrency, $displayCurrency);
        if ($rate) {
            $this->getColumn()->setRate($rate);
            $this->getColumn()->setCurrencyCode($displayCurrency);
        }
    }
}
