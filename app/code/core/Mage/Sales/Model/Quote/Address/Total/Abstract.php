<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

/**
 * @phpstan-type TotalConfig array{before: list<string>, after: list<string>, _code: string, ...<string, mixed>}
 */
abstract class Mage_Sales_Model_Quote_Address_Total_Abstract
{
    /**
     * Total Code name
     */
    protected ?string $_code = null;

    protected ?Mage_Sales_Model_Quote_Address $_address = null;

    /**
     * Various abstract abilities
     */
    protected bool $_canAddAmountToAddress = true;
    protected bool $_canSetAddressAmount   = true;

    /**
     * Key for item row total getting
     */
    protected ?string $_itemRowTotalKey = null;

    /**
     * Set total code code name
     */
    public function setCode(string $code): Mage_Sales_Model_Quote_Address_Total_Abstract
    {
        $this->_code = $code;
        return $this;
    }

    /**
     * Retrieve total code name
     */
    public function getCode(): ?string
    {
        return $this->_code;
    }

    public function getLabel(): string
    {
        return '';
    }

    /**
     * Collect totals process.
     */
    public function collect(Mage_Sales_Model_Quote_Address $address): static
    {
        $this->_setAddress($address);
        /**
         * Reset amounts
         */
        $this->_setAmount(0);
        $this->_setBaseAmount(0);
        return $this;
    }

    /**
     * Add the totals of this collector to $address
     */
    public function fetch(Mage_Sales_Model_Quote_Address $address): static
    {
        $this->_setAddress($address);
        return $this;
    }

    /**
     * Set address which can be used inside totals calculation
     */
    protected function _setAddress(Mage_Sales_Model_Quote_Address $address): Mage_Sales_Model_Quote_Address_Total_Abstract
    {
        $this->_address = $address;
        return $this;
    }

    /**
     * Get quote address object
     *
     * @throw   Mage_Core_Exception if address not declared
     */
    protected function _getAddress(): Mage_Sales_Model_Quote_Address
    {
        if ($this->_address === null) {
            Mage::throwException(
                Mage::helper('sales')->__('Address model is not defined.'),
            );
        }
        return $this->_address;
    }

    /**
     * Set total model amount value to address
     */
    protected function _setAmount(float $amount): Mage_Sales_Model_Quote_Address_Total_Abstract
    {
        if ($this->_canSetAddressAmount) {
            $this->_getAddress()->setTotalAmount($this->getCode(), $amount);
        }
        return $this;
    }

    /**
     * Set total model base amount value to address
     */
    protected function _setBaseAmount(float $baseAmount): Mage_Sales_Model_Quote_Address_Total_Abstract
    {
        if ($this->_canSetAddressAmount) {
            $this->_getAddress()->setBaseTotalAmount($this->getCode(), $baseAmount);
        }
        return $this;
    }

    /**
     * Add total model amount value to address
     */
    protected function _addAmount(float $amount): Mage_Sales_Model_Quote_Address_Total_Abstract
    {
        if ($this->_canAddAmountToAddress) {
            $this->_getAddress()->addTotalAmount($this->getCode(), $amount);
        }
        return $this;
    }

    /**
     * Add total model base amount value to address
     */
    protected function _addBaseAmount(float $baseAmount): Mage_Sales_Model_Quote_Address_Total_Abstract
    {
        if ($this->_canAddAmountToAddress) {
            $this->_getAddress()->addBaseTotalAmount($this->getCode(), $baseAmount);
        }
        return $this;
    }

    /**
     * Run $collect, which rounds amounts with $plan. When $plan splits a group in another way than the run rounded it,
     * put back the data of the address, its quote and its items, and run $collect again with the parts of $plan.
     *
     * @param callable(): void $collect
     */
    protected function _collectWithRoundingPlan(
        Mage_Sales_Model_Quote_Address $address,
        \Maho\Money\RoundingPlan $plan,
        callable $collect,
    ): void {
        $quote = $address->getQuote();
        $items = $address->getAllItems() ?? [];
        $addressData = $address->getData();
        $quoteData = $quote->getData();
        $itemData = array_map(static fn(Mage_Sales_Model_Quote_Item_Abstract $item): array => $item->getData(), $items);
        $totals = [$address->getAllTotalAmounts(), $address->getAllBaseTotalAmounts()];
        $collect();
        if (!$plan->allocate()) {
            return;
        }

        foreach (array_keys($address->getAllTotalAmounts() + $totals[0]) as $code) {
            $address->setTotalAmount((string) $code, $totals[0][$code] ?? 0.0);
        }
        foreach (array_keys($address->getAllBaseTotalAmounts() + $totals[1]) as $code) {
            $address->setBaseTotalAmount((string) $code, $totals[1][$code] ?? 0.0);
        }
        foreach ($items as $index => $item) {
            $item->setData($itemData[$index]);
        }
        $address->setData($addressData);
        $quote->setData($quoteData);
        $collect();
    }

    /**
     * @return Mage_Sales_Model_Quote_Item[]
     */
    protected function _getAddressItems(Mage_Sales_Model_Quote_Address $address): array
    {
        return $address->getAllItems();
    }

    /**
     * Getter for row default total
     */
    public function getItemRowTotal(Mage_Sales_Model_Quote_Item_Abstract $item): ?float
    {
        if (!$this->_itemRowTotalKey) {
            return 0;
        }
        return $item->getDataUsingMethod($this->_itemRowTotalKey);
    }

    /**
     * Getter for row default base total
     */
    public function getItemBaseRowTotal(Mage_Sales_Model_Quote_Item_Abstract $item): ?float
    {
        if (!$this->_itemRowTotalKey) {
            return 0;
        }
        return $item->getDataUsingMethod('base_' . $this->_itemRowTotalKey);
    }

    /**
     * Whether the item row total may be compounded with others
     */
    public function getIsItemRowTotalCompoundable(Mage_Sales_Model_Quote_Item_Abstract $item): bool
    {
        if ($item->getData("skip_compound_{$this->_itemRowTotalKey}")) {
            return false;
        }
        return true;
    }

    /**
     * Process model configuration array.
     * This method can be used for changing models apply sort order
     *
     * @param TotalConfig $config
     * @return TotalConfig
     */
    public function processConfigArray(array $config, Mage_Core_Model_Store $store): array
    {
        return $config;
    }
}
