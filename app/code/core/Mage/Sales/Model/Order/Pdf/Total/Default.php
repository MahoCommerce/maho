<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 * @phpstan-import-type CalculationStep from Mage_Tax_Model_Resource_Calculation
 * @phpstan-import-type CalculatedTax from Mage_Tax_Helper_Data
 * @phpstan-type PdfTotal array{amount: string, label: string, font_size: int, tax_amount?: float|string, base_tax_amount?: float|string, hidden_tax_amount?: float, title?: DbValue, percent?: DbValue}
 */
class Mage_Sales_Model_Order_Pdf_Total_Default extends \Maho\DataObject
{
    /**
     * Get array of arrays with totals information for display in PDF
     *
     * @return list<PdfTotal>
     */
    public function getTotalsForDisplay(): array
    {
        $amount = $this->getOrder()->formatPriceTxt((float) $this->getAmount());
        if ($this->getAmountPrefix()) {
            $amount = $this->getAmountPrefix() . $amount;
        }
        $title = $this->_getSalesHelper()->__($this->getTitle());
        if ($this->getTitleSourceField()) {
            $label = $title . ' (' . $this->getTitleDescription() . '):';
        } else {
            $label = $title . ':';
        }

        $fontSize = $this->getFontSize() ?: 7;
        $total = [
            'amount'    => $amount,
            'label'     => $label,
            'font_size' => $fontSize,
        ];
        return [$total];
    }

    /**
     * @return Mage_Sales_Helper_Data
     */
    protected function _getSalesHelper()
    {
        return Mage::helper('sales');
    }

    /**
     * Get array of arrays with tax information for display in PDF
     *
     * @return list<PdfTotal>
     */
    public function getFullTaxInfo(): array
    {
        $fontSize       = $this->getFontSize() ?: 7;
        $taxClassAmount = $this->_getCalculatedTaxes();
        $shippingTax    = $this->_getShippingTax();
        $taxClassAmount = array_merge($taxClassAmount, $shippingTax);

        if (!empty($taxClassAmount)) {
            foreach ($taxClassAmount as &$tax) {
                $percent          = $tax['percent'] ? ' (' . $tax['percent'] . '%)' : '';
                $tax['amount']    = $this->getAmountPrefix() . $this->getOrder()->formatPriceTxt((float) $tax['tax_amount']);
                $tax['label']     = $this->_getTaxHelper()->__($tax['title']) . $percent . ':';
                $tax['font_size'] = $fontSize;
            }
        } else {
            $fullInfo = $this->_getFullRateInfo();
            $taxInfo = [];

            if ($fullInfo) {
                foreach ($fullInfo as $info) {
                    if (isset($info['hidden']) && $info['hidden']) {
                        continue;
                    }

                    $_amount = $info['amount'];

                    foreach ($info['rates'] as $rate) {
                        $percent = $rate['percent'] ? ' (' . $rate['percent'] . '%)' : '';

                        $taxInfo[] = [
                            'amount'    => $this->getAmountPrefix() . $this->getOrder()->formatPriceTxt((float) $_amount),
                            'label'     => $this->_getTaxHelper()->__($rate['title']) . $percent . ':',
                            'font_size' => $fontSize,
                        ];
                    }
                }
            }
            $taxClassAmount = $taxInfo;
        }

        return $taxClassAmount;
    }

    /**
     * Get full rate info
     *
     * @return list<CalculationStep>
     */
    protected function _getFullRateInfo(): array
    {
        $rates = Mage::getModel('tax/sales_order_tax')->getCollection()->loadByOrder($this->getOrder())->toArray();
        return Mage::getSingleton('tax/calculation')->reproduceProcess($rates['items']);
    }

    /**
     * @return Mage_Tax_Helper_Data
     */
    protected function _getTaxHelper()
    {
        return Mage::helper('tax');
    }

    /**
     * Get shipping tax
     *
     * @return list<array{tax_amount: float, base_tax_amount: float, hidden_tax_amount?: float, title: string, percent: null}>
     */
    protected function _getShippingTax(): array
    {
        return $this->_getTaxHelper()->getShippingTax($this->getOrder());
    }

    /**
     * Get calculated taxes
     *
     * @return list<CalculatedTax>
     */
    protected function _getCalculatedTaxes(): array
    {
        return $this->_getTaxHelper()->getCalculatedTaxes($this->getOrder());
    }

    /**
     * Check if we can display total information in PDF
     *
     * @return bool
     */
    public function canDisplay()
    {
        $amount = $this->getAmount();
        return $this->getDisplayZero() || ($amount != 0);
    }

    /**
     * Get Total amount from source
     *
     * @return float
     */
    public function getAmount()
    {
        return $this->getSource()->getDataUsingMethod($this->getSourceField());
    }

    /**
     * Get title description from source
     *
     * @return mixed
     */
    public function getTitleDescription()
    {
        return $this->getSource()->getDataUsingMethod($this->getTitleSourceField());
    }

    public function getAmountPrefix(): ?string
    {
        $value = $this->getData('amount_prefix');
        return $value === null ? null : (string) $value;
    }

    public function getDisplayZero(): ?bool
    {
        $value = $this->getData('display_zero');
        return $value === null ? null : (bool) $value;
    }

    public function getFontSize(): ?int
    {
        $value = $this->getData('font_size');
        return $value === null ? null : (int) $value;
    }

    public function getOrder(): ?Mage_Sales_Model_Order
    {
        return $this->getData('order');
    }

    public function getSource(): ?\Maho\DataObject
    {
        return $this->getData('source');
    }

    public function getSourceField(): ?string
    {
        $value = $this->getData('source_field');
        return $value === null ? null : (string) $value;
    }

    public function getTitle(): ?string
    {
        $value = $this->getData('title');
        return $value === null ? null : (string) $value;
    }

    public function getTitleSourceField(): ?string
    {
        $value = $this->getData('title_source_field');
        return $value === null ? null : (string) $value;
    }

}
