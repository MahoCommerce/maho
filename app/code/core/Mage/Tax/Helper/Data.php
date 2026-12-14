<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tax
 */

declare(strict_types=1);

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 * @phpstan-import-type CalculationStep from Mage_Tax_Model_Resource_Calculation
 * @phpstan-type CalculatedTax array{tax_amount: float|string, base_tax_amount: float|string, hidden_tax_amount?: float, title: DbValue, percent: DbValue}
 */
class Mage_Tax_Helper_Data extends Mage_Core_Helper_Abstract
{
    /**
     * Price conversion constant for positive
     */
    public const int PRICE_CONVERSION_PLUS = 1;

    /**
     * Price conversion constant for negative
     */
    public const int PRICE_CONVERSION_MINUS = 2;

    #[\Override]
    protected ?string $_moduleName = 'Mage_Tax';

    /**
     * Tax configuration object
     */
    protected ?Mage_Tax_Model_Config $_config = null;

    /**
     * Tax calculator
     */
    protected ?Mage_Tax_Model_Calculation $_calculator = null;

    /**
     * Display tax column
     */
    protected ?bool $_displayTaxColumn = null;

    /**
     * Tax data
     */
    protected null $_taxData = null;

    /**
     * Price includes tax
     */
    protected ?bool $_priceIncludesTax = null;

    /**
     * Shipping price includes tax
     */
    protected ?bool $_shippingPriceIncludesTax = null;

    /**
     * Apply tax after discount
     */
    protected ?bool $_applyTaxAfterDiscount = null;

    /**
     * Price display type
     */
    protected ?int $_priceDisplayType = null;

    /**
     * Shipping price display type
     */
    protected ?int $_shippingPriceDisplayType = null;

    /**
     * Postcode cut to this length when creating search templates
     */
    protected int $_postCodeSubStringLength = 10;

    /**
     * Application instance
     */
    protected ?Mage_Core_Model_App $_app = null;

    /**
     * Initialize helper instance
     *
     * @param array{app?: Mage_Core_Model_App} $args
     */
    public function __construct(array $args = [])
    {
        $this->_config = Mage::getSingleton('tax/config');
        $this->_app = empty($args['app']) ? Mage::app() : $args['app'];
    }

    /**
     * Return max postcode length to create search templates
     *
     * @return int $len
     */
    public function getPostCodeSubStringLength(): int
    {
        $len = (int) $this->_postCodeSubStringLength;
        if ($len <= 0) {
            $len = 10;
        }
        return $len;
    }

    /**
     * Get tax configuration object
     */
    public function getConfig(): ?Mage_Tax_Model_Config
    {
        return $this->_config;
    }

    /**
     * Get tax calculation object
     */
    public function getCalculator(): Mage_Tax_Model_Calculation
    {
        $this->_calculator ??= Mage::getSingleton('tax/calculation');
        return $this->_calculator;
    }

    /**
     * Get product price including store conversion rate
     *
     * @return float|string The formatted string when $format is true
     */
    public function getProductPrice(Mage_Catalog_Model_Product $product, bool $format = false): float|string
    {
        try {
            $value = $product->getPrice();
            $value = $this->_app->getStore()->convertPrice($value, $format);
        } catch (Exception $e) {
            $value = $e->getMessage();
        }
        return $value;
    }

    /**
     * Check if product prices inputted include tax
     */
    public function priceIncludesTax(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return $this->_config->priceIncludesTax($store) || $this->_config->getNeedUseShippingExcludeTax();
    }

    /**
     * Check what taxes should be applied after discount
     */
    public function applyTaxAfterDiscount(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return $this->_config->applyTaxAfterDiscount($store);
    }

    /**
     * Output
     */
    public function getIncExcText(bool $flag, Mage_Core_Model_Store|int|string|null $store = null): string
    {
        if ($flag) {
            $s = $this->__('Incl. Tax');
        } else {
            $s = $this->__('Excl. Tax');
        }
        return $s;
    }

    /**
     * Get product price display type
     *  1 - Excluding tax
     *  2 - Including tax
     *  3 - Both
     */
    public function getPriceDisplayType(Mage_Core_Model_Store|int|string|null $store = null): int
    {
        return $this->_config->getPriceDisplayType($store);
    }

    /**
     * Check if necessary do product price conversion
     * If its necessary will be returned conversion type (minus or plus)
     */
    public function needPriceConversion(Mage_Core_Model_Store|int|string|null $store = null): int|bool
    {
        $res = false;
        if ($this->priceIncludesTax($store)) {
            switch ($this->getPriceDisplayType($store)) {
                case Mage_Tax_Model_Config::DISPLAY_TYPE_EXCLUDING_TAX:
                case Mage_Tax_Model_Config::DISPLAY_TYPE_BOTH:
                    return self::PRICE_CONVERSION_MINUS;
                case Mage_Tax_Model_Config::DISPLAY_TYPE_INCLUDING_TAX:
                    $res = true;
            }
        } else {
            switch ($this->getPriceDisplayType($store)) {
                case Mage_Tax_Model_Config::DISPLAY_TYPE_INCLUDING_TAX:
                case Mage_Tax_Model_Config::DISPLAY_TYPE_BOTH:
                    return self::PRICE_CONVERSION_PLUS;
            }
        }

        if ($res === false) {
            $res = $this->displayTaxColumn($store);
        }
        return $res;
    }

    /**
     * Check if we need display full tax summary information in totals block
     */
    public function displayFullSummary(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return $this->_config->displayCartFullSummary($store);
    }

    /**
     * Check if we need display zero tax in subtotal
     */
    public function displayZeroTax(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return $this->_config->displayCartZeroTax($store);
    }

    /**
     * Check if we need display cart prices included tax
     */
    public function displayCartPriceInclTax(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return $this->_config->displayCartPricesInclTax($store);
    }

    /**
     * Check if we need display cart prices excluding price
     */
    public function displayCartPriceExclTax(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return $this->_config->displayCartPricesExclTax($store);
    }

    /**
     * Check if we need display cart prices excluding and including tax
     */
    public function displayCartBothPrices(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return $this->_config->displayCartPricesBoth($store);
    }

    /**
     * Check if we need display order prices included tax
     */
    public function displaySalesPriceInclTax(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return $this->_config->displaySalesPricesInclTax($store);
    }

    /**
     * Check if we need display order prices excluding price
     */
    public function displaySalesPriceExclTax(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return $this->_config->displaySalesPricesExclTax($store);
    }

    /**
     * Check if we need display order prices excluding and including tax
     */
    public function displaySalesBothPrices(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return $this->_config->displaySalesPricesBoth($store);
    }

    /**
     * Check if we need display price include and exclude tax for order/invoice subtotal
     */
    public function displaySalesSubtotalBoth(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return $this->_config->displaySalesSubtotalBoth($store);
    }

    /**
     * Check if we need display price include tax for order/invoice subtotal
     */
    public function displaySalesSubtotalInclTax(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return $this->_config->displaySalesSubtotalInclTax($store);
    }

    /**
     * Check if we need display price exclude tax for order/invoice subtotal
     */
    public function displaySalesSubtotalExclTax(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return $this->_config->displaySalesSubtotalExclTax($store);
    }

    /**
     * Check if we need display tax column in for shopping cart/order items
     */
    public function displayTaxColumn(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return $this->_config->displayCartPricesBoth();
    }

    /**
     * Get prices javascript format json
     */
    public function getPriceFormat(Mage_Core_Model_Store|int|string|null $store = null): string
    {
        if (!$store) {
            return Mage::helper('core')->jsonEncode($this->_app->getLocale()->getJsPriceFormat());
        }
        $store = $this->_app->getStore($store);
        $priceFormat = $this->_app->emulate((int) $store->getId(), fn(): array => [
            ...$this->_app->getLocale()->getJsPriceFormat(),
            'pattern' => $store->getCurrentCurrency()->getOutputFormat(),
        ]);
        return Mage::helper('core')->jsonEncode($priceFormat);
    }

    /**
     * Get all tax rates JSON for all product tax classes of specific store
     *
     * [value_{$productTaxClassId} => $rate]
     */
    public function getAllRatesByProductClass(Mage_Core_Model_Store|int|string|null $store = null): string
    {
        return $this->_getAllRatesByProductClass($store);
    }

    /**
     * Get all tax rates JSON for all product tax classes of specific store
     *
     * [value_{$productTaxClassId} => $rate]
     */
    protected function _getAllRatesByProductClass(Mage_Core_Model_Store|int|string|null $store = null): string
    {
        $result = [];
        $calc = Mage::getSingleton('tax/calculation');
        $rates = $calc->getRatesForAllProductTaxClasses($calc->getDefaultRateRequest($store));

        foreach ($rates as $class => $rate) {
            $result["value_{$class}"] = $rate;
        }

        return Mage::helper('core')->jsonEncode($result);
    }

    /**
     * Get product price with all tax settings processing
     *
     * @param Mage_Catalog_Model_Product|\Maho\DataObject $product
     * @param bool|float|int|string|null $price inputted product price
     * @param ?bool $includingTax return price include tax flag
     * @param null|int $ctc customer tax class
     * @param ?bool $priceIncludesTax flag what price parameter contain tax
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getPrice(
        ?Maho\DataObject $product,
        bool|float|int|string|null $price,
        ?bool $includingTax = null,
        Mage_Customer_Model_Address|Mage_Sales_Model_Quote_Address|null $shippingAddress = null,
        Mage_Customer_Model_Address|Mage_Sales_Model_Quote_Address|null $billingAddress = null,
        ?int $ctc = null,
        Mage_Core_Model_Store|int|string|null $store = null,
        ?bool $priceIncludesTax = null,
        bool $roundPrice = true,
    ): float {
        if (!$price) {
            return 0.0;
        }
        $price = (float) $price;
        $store = $this->_app->getStore($store);
        if (!$this->needPriceConversion($store)) {
            return $store->roundPrice($price);
        }
        $priceIncludesTax ??= $this->priceIncludesTax($store);

        $percent = $product->getTaxPercent();
        $includingPercent = null;

        $taxClassId = $product->getTaxClassId();
        if (is_null($percent)) {
            if ($taxClassId) {
                $request = Mage::getSingleton('tax/calculation')
                    ->getRateRequest($shippingAddress, $billingAddress, $ctc, $store);
                $percent = Mage::getSingleton('tax/calculation')
                    ->getRate($request->setProductClassId($taxClassId));
            }
        }
        if ($taxClassId && $priceIncludesTax) {
            if ($this->isCrossBorderTradeEnabled($store)) {
                $includingPercent = $percent;
            } else {
                $request = Mage::getSingleton('tax/calculation')->getRateOriginRequest($store);
                $includingPercent = Mage::getSingleton('tax/calculation')
                    ->getRate($request->setProductClassId($taxClassId));
            }
        }

        if ($percent === false || is_null($percent)) {
            if ($priceIncludesTax && !$includingPercent) {
                return $roundPrice ? $store->roundPrice($price) : $price;
            }
        }

        $product->setTaxPercent($percent);
        $percent = $percent === null ? null : (float) $percent;
        $includingPercent = $includingPercent === null ? null : (float) $includingPercent;
        if ($product->getAppliedRates() == null) {
            $request = Mage::getSingleton('tax/calculation')
                    ->getRateRequest($shippingAddress, $billingAddress, $ctc, $store);
            $request->setProductClassId($taxClassId);
            $appliedRates =  Mage::getSingleton('tax/calculation')->getAppliedRates($request);
            $product->setAppliedRates($appliedRates);
        }

        if (!is_null($includingTax)) {
            if ($priceIncludesTax) {
                if ($includingTax) {
                    /**
                     * Recalculate price include tax in case of different rates.  Otherwise price remains the same.
                     */
                    if ($includingPercent != $percent) {
                        // determine the customer's price that includes tax
                        $price = $this->_calculatePriceInclTax($price, $includingPercent, $percent, $store);
                    }
                } else {
                    // round the tax first, like the display-driven branch below, so both agree to the cent
                    $price = $this->_calculatePrice($price, $includingPercent, false, $roundPrice);
                }
            } else {
                if ($includingTax) {
                    $appliedRates = $product->getAppliedRates();
                    if (count($appliedRates) > 1) {
                        $price = $this->_calculatePriceInclTaxWithMultipleRates($price, $appliedRates);
                    } else {
                        $price = $this->_calculatePrice($price, $percent, true);
                    }
                }
            }
        } else {
            if ($priceIncludesTax) {
                switch ($this->getPriceDisplayType($store)) {
                    case Mage_Tax_Model_Config::DISPLAY_TYPE_EXCLUDING_TAX:
                    case Mage_Tax_Model_Config::DISPLAY_TYPE_BOTH:
                        if ($includingPercent != $percent) {
                            // determine the customer's price that includes tax
                            $taxablePrice = $this->_calculatePriceInclTax($price, $includingPercent, $percent, $store);
                            // determine the customer's tax amount,
                            // round tax unless $roundPrice is set explicitly to false
                            $tax = $this->getCalculator()->calcTaxAmount($taxablePrice, $percent, true, $roundPrice);
                            // determine the customer's price without taxes
                            $price = $taxablePrice - $tax;
                        } else {
                            //round tax first unless $roundPrice is set to false explicitly
                            $price = $this->_calculatePrice($price, $includingPercent, false, $roundPrice);
                        }
                        break;

                    case Mage_Tax_Model_Config::DISPLAY_TYPE_INCLUDING_TAX:
                        $price = $this->_calculatePrice($price, $includingPercent, false);
                        $price = $this->_calculatePrice($price, $percent, true);
                        break;
                }
            } else {
                switch ($this->getPriceDisplayType($store)) {
                    case Mage_Tax_Model_Config::DISPLAY_TYPE_INCLUDING_TAX:
                        $appliedRates = $product->getAppliedRates();
                        if (count($appliedRates) > 1) {
                            $price = $this->_calculatePriceInclTaxWithMultipleRates($price, $appliedRates);
                        } else {
                            $price = $this->_calculatePrice($price, $percent, true);
                        }
                        break;

                    case Mage_Tax_Model_Config::DISPLAY_TYPE_BOTH:
                    case Mage_Tax_Model_Config::DISPLAY_TYPE_EXCLUDING_TAX:
                        break;
                }
            }
        }
        if ($roundPrice) {
            return $store->roundPrice($price);
        }
        return $price;
    }

    /**
     * Given a store price that includes tax at the store rate, this function will back out the store's tax, and add in
     * the customer's tax.  Returns this new price which is the customer's price including tax.
     */
    protected function _calculatePriceInclTax(float $storePriceInclTax, ?float $storePercent, ?float $customerPercent, ?\Mage_Core_Model_Store $store): float
    {
        $priceExclTax         = $this->_calculatePrice($storePriceInclTax, $storePercent, false, false);
        $customerTax          = $this->getCalculator()->calcTaxAmount($priceExclTax, $customerPercent, false, false);
        return $store->roundPrice($priceExclTax + $customerTax);
    }

    /**
     * Check if we have display in catalog prices including tax
     */
    public function displayPriceIncludingTax(): bool
    {
        return $this->getPriceDisplayType() == Mage_Tax_Model_Config::DISPLAY_TYPE_INCLUDING_TAX;
    }

    /**
     * Check if we have display in catalog prices excluding tax
     */
    public function displayPriceExcludingTax(): bool
    {
        return $this->getPriceDisplayType() == Mage_Tax_Model_Config::DISPLAY_TYPE_EXCLUDING_TAX;
    }

    /**
     * Check if we have display in catalog prices including and excluding tax
     */
    public function displayBothPrices(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return $this->getPriceDisplayType($store) == Mage_Tax_Model_Config::DISPLAY_TYPE_BOTH;
    }

    /**
     * Calculate price including/excluding tax base on tax rate percent
     *
     * @param   bool $type true - to calculate the price including tax and false if calculating price to exclude tax
     */
    protected function _calculatePrice(float $price, ?float $percent, bool $type, bool $roundTaxFirst = false): float
    {
        $calculator = $this->getCalculator();
        if ($type) {
            $taxAmount = $calculator->calcTaxAmount($price, $percent, false, $roundTaxFirst);
            return $price + $taxAmount;
        }
        $taxAmount = $calculator->calcTaxAmount($price, $percent, true, $roundTaxFirst);
        return $price - $taxAmount;
    }

    /**
     * Calculate price including tax when multiple taxes is applied and rounded
     * independently.
     *
     * @param list<CalculationStep> $appliedRates
     */
    protected function _calculatePriceInclTaxWithMultipleRates(float $price, array $appliedRates): int|float
    {
        $calculator = $this->getCalculator();
        $tax = 0;
        foreach ($appliedRates as $appliedRate) {
            $taxRate = $appliedRate['percent'];
            $tax += $calculator->round($price * $taxRate / 100);
        }
        return $tax + $price;
    }

    /**
     * Returns the include / exclude tax label
     */
    public function getIncExcTaxLabel(bool $flag): string
    {
        $text = $this->getIncExcText($flag);
        return $text ? ' <span class="tax-flag">(' . $text . ')</span>' : '';
    }

    /**
     * Check if shipping prices include tax
     */
    public function shippingPriceIncludesTax(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return $this->_config->shippingPriceIncludesTax($store);
    }

    public function getShippingPriceDisplayType(Mage_Core_Model_Store|int|string|null $store = null): int
    {
        return $this->_config->getShippingPriceDisplayType($store);
    }

    /**
     * Returns whether the shipping price should display with taxes included
     */
    public function displayShippingPriceIncludingTax(): bool
    {
        return $this->getShippingPriceDisplayType() == Mage_Tax_Model_Config::DISPLAY_TYPE_INCLUDING_TAX;
    }

    /**
     * Returns whether the shipping price should display without taxes
     */
    public function displayShippingPriceExcludingTax(): bool
    {
        return $this->getShippingPriceDisplayType() == Mage_Tax_Model_Config::DISPLAY_TYPE_EXCLUDING_TAX;
    }

    /**
     * Returns whether the shipping price should display both with and without taxes
     */
    public function displayShippingBothPrices(): bool
    {
        return $this->getShippingPriceDisplayType() == Mage_Tax_Model_Config::DISPLAY_TYPE_BOTH;
    }

    /**
     * Get tax class id specified for shipping tax estimation
     */
    public function getShippingTaxClass(Mage_Core_Model_Store|int|string|null $store): int
    {
        return $this->_config->getShippingTaxClass($store);
    }

    public function getShippingPrice(?float $price, ?bool $includingTax = null, ?\Mage_Sales_Model_Quote_Address $shippingAddress = null, ?int $ctc = null, Mage_Core_Model_Store|int|string|null $store = null): float
    {
        $pseudoProduct = new \Maho\DataObject();
        $pseudoProduct->setTaxClassId($this->getShippingTaxClass($store));

        $billingAddress = $shippingAddress?->getQuote()?->getBillingAddress();

        $price = $this->getPrice(
            $pseudoProduct,
            $price,
            $includingTax,
            $shippingAddress,
            $billingAddress,
            $ctc,
            $store,
            $this->shippingPriceIncludesTax($store),
        );
        return $price;
    }

    public function getPriceTaxSql(string $priceField, string $taxClassField): string
    {
        if (!$this->priceIncludesTax() && $this->displayPriceExcludingTax()) {
            return '';
        }

        $request = Mage::getSingleton('tax/calculation')->getDefaultRateRequest();
        $defaultTaxes = Mage::getSingleton('tax/calculation')->getRatesForAllProductTaxClasses($request);

        $request = Mage::getSingleton('tax/calculation')->getRateRequest();
        $currentTaxes = Mage::getSingleton('tax/calculation')->getRatesForAllProductTaxClasses($request);

        $defaultTaxString = '';
        if (is_array($defaultTaxes)) {
            foreach ($defaultTaxes as $classId => $rate) {
                if ($rate) {
                    $defaultTaxString .= sprintf('WHEN %d THEN %12.4f ', $classId, $rate / 100);
                }
            }
            if ($defaultTaxString) {
                $defaultTaxString = "CASE {$taxClassField} {$defaultTaxString} ELSE 0 END";
            }
        }

        $currentTaxString = '';
        if (is_array($currentTaxes)) {
            foreach ($currentTaxes as $classId => $rate) {
                if ($rate) {
                    $currentTaxString .= sprintf('WHEN %d THEN %12.4f ', $classId, $rate / 100);
                }
            }
            if ($currentTaxString) {
                $currentTaxString = "CASE {$taxClassField} {$currentTaxString} ELSE 0 END";
            }
        }

        $result = '';

        if ($this->priceIncludesTax()) {
            if ($defaultTaxString) {
                $result = "-({$priceField}/(1+({$defaultTaxString}))*{$defaultTaxString})";
            }
            if (!$this->displayPriceExcludingTax() && $currentTaxString) {
                $result .= "+(({$priceField}{$result})*{$currentTaxString})";
            }
        } else {
            if ($this->displayPriceIncludingTax()) {
                if ($currentTaxString) {
                    $result .= "+({$priceField}*{$currentTaxString})";
                }
            }
        }
        return $result;
    }

    public function joinTaxClass(Maho\Db\Select $select, int $storeId, string $priceTable = 'main_table'): static
    {
        $taxClassAttribute = Mage::getSingleton('eav/config')
            ->getAttribute(Mage_Catalog_Model_Product::ENTITY, 'tax_class_id');
        $joinConditionD = implode(' AND ', [
            "tax_class_d.entity_id = {$priceTable}.entity_id",
            $select->getAdapter()->quoteInto('tax_class_d.attribute_id = ?', (int) $taxClassAttribute->getId()),
            'tax_class_d.store_id = 0',
        ]);
        $joinConditionC = implode(' AND ', [
            "tax_class_c.entity_id = {$priceTable}.entity_id",
            $select->getAdapter()->quoteInto('tax_class_c.attribute_id = ?', (int) $taxClassAttribute->getId()),
            $select->getAdapter()->quoteInto('tax_class_c.store_id = ?', (int) $storeId),
        ]);
        $select
            ->joinLeft(
                ['tax_class_d' => $taxClassAttribute->getBackend()->getTable()],
                $joinConditionD,
                [],
            )
            ->joinLeft(
                ['tax_class_c' => $taxClassAttribute->getBackend()->getTable()],
                $joinConditionC,
                [],
            );

        return $this;
    }

    /**
     * Get configuration setting "Apply Discount On Prices Including Tax" value
     *
     * @return bool 0|1
     */
    public function discountTax(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return $this->_config->discountTax($store);
    }

    /**
     * Get value of "Apply Tax On" custom/original price configuration settings.
     * Result is 0 or 1
     */
    public function getTaxBasedOn(Mage_Core_Model_Store|int|string|null $store = null): ?string
    {
        return Mage::getStoreConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_BASED_ON, $store);
    }

    /**
     * Check if tax can be applied to custom price
     */
    public function applyTaxOnCustomPrice(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return Mage::getStoreConfigAsInt(Mage_Tax_Model_Config::CONFIG_XML_PATH_APPLY_ON, $store) == 0;
    }

    /**
     * Check if tax should be applied just to original price
     */
    public function applyTaxOnOriginalPrice(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return Mage::getStoreConfigAsInt(Mage_Tax_Model_Config::CONFIG_XML_PATH_APPLY_ON, $store) == 1;
    }

    /**
     * Round the exact tax amounts of each group, so that the rounded amounts of a group add up to its rounded sum.
     *
     * @template TKey of array-key
     * @param array<string, array<TKey, float>> $groups
     * @return array<string, array<TKey, float>>
     */
    public function roundTaxGroups(array $groups, int $precision): array
    {
        return array_map(fn(array $amounts): array => $this->roundTaxAmounts($amounts, $precision), $groups);
    }

    /**
     * Round each of $amounts so that they add up to $total, or to their rounded sum when $total is null.
     * With negative amounts, the positive and the negative amounts each keep their rounded sum, so that
     * +1.00 and -1.00 do not become two zeros. A $total above the rounded sum adds to the positive amounts,
     * and a $total below it adds to the negative amounts, so that no amount changes its sign.
     *
     * @template TKey of array-key
     * @param array<TKey, float> $amounts
     * @return array<TKey, float>
     */
    public function roundTaxAmounts(array $amounts, int $precision, ?float $total = null): array
    {
        $sum = \Maho\Money\Allocator::round(array_sum($amounts), $precision);
        $total ??= $sum;
        $negative = array_filter($amounts, static fn(float $amount): bool => $amount < 0);
        if ($negative === []) {
            return \Maho\Money\Allocator::allocate($total, $amounts, $precision);
        }
        $positive = array_diff_key($amounts, $negative);
        $positiveTotal = \Maho\Money\Allocator::round(array_sum($positive), $precision);
        $negativeTotal = $sum - $positiveTotal;
        $difference = round($total - $sum, $precision);
        if ($difference > 0 && array_sum($positive) > 0) {
            $positiveTotal += $difference;
        } else {
            $negativeTotal += $difference;
        }
        return array_replace(
            $amounts,
            \Maho\Money\Allocator::allocate($positiveTotal, $positive, $precision),
            \Maho\Money\Allocator::allocate($negativeTotal, $negative, $precision),
        );
    }

    /**
     * Get taxes/discounts calculation sequence.
     * This sequence depends on "Catalog price include tax", "Apply Tax After Discount"
     * and "Apply Discount On Prices Including Tax" configuration options.
     */
    public function getCalculationSequence(Mage_Core_Model_Store|int|string|null $store = null): string
    {
        return $this->_config->getCalculationSequence($store);
    }

    /**
     * Get tax calculation algorithm code
     */
    public function getCalculationAgorithm(?int $store = null): string
    {
        return $this->_config->getAlgorithm($store);
    }

    /**
     * Get calculated taxes for each tax class
     *
     * This method returns array with format:
     * [
     *  $index => [
     *      'tax_amount'        => $taxAmount,
     *      'base_tax_amount'   => $baseTaxAmount,
     *      'hidden_tax_amount' => $hiddenTaxAmount,
     *      'title'             => $title,
     *      'percent'           => $percent
     *  ]
     * ]
     *
     * @return list<CalculatedTax>
     */
    public function getCalculatedTaxes(?Mage_Sales_Model_Order $source): array
    {
        if (Mage::registry('current_invoice')) {
            $current = Mage::registry('current_invoice');
        } elseif (Mage::registry('current_creditmemo')) {
            $current = Mage::registry('current_creditmemo');
        } else {
            $current = $source;
        }

        $taxClassAmount = [];
        if ($current && $source) {
            if ($current == $source) {
                // use the actuals
                $rates = $this->_getTaxRateSubtotals($source);
                foreach ($rates['items'] as $rate) {
                    $taxClassId = (int) $rate['tax_id'];
                    $taxClassAmount[$taxClassId]['tax_amount'] = $rate['amount'];
                    $taxClassAmount[$taxClassId]['base_tax_amount'] = $rate['base_amount'];
                    $taxClassAmount[$taxClassId]['title'] = $rate['title'];
                    $taxClassAmount[$taxClassId]['percent'] = $rate['percent'];
                }
            } else {
                // regenerate tax subtotals
                // Calculate taxes for shipping
                $shippingTaxAmount = $current->getShippingTaxAmount();
                if ($shippingTaxAmount) {
                    $shippingTax    = Mage::helper('tax')->getShippingTax($current);
                    $taxClassAmount = array_merge($taxClassAmount, $shippingTax);
                }

                foreach ($current->getItemsCollection() as $item) {
                    $taxCollection = Mage::getResourceModel('tax/sales_order_tax_item')
                        ->getTaxItemsByItemId(
                            (int) ($item->getOrderItemId() ?: $item->getItemId()),
                        );

                    foreach ($taxCollection as $tax) {
                        $taxClassId = (int) $tax['tax_id'];
                        $percent = (float) $tax['tax_percent'];

                        $price = $item->getRowTotal();
                        $basePrice = $item->getBaseRowTotal();
                        if ($this->applyTaxAfterDiscount($item->getStoreId())) {
                            $price = $price - $item->getDiscountAmount() + $item->getHiddenTaxAmount();
                            $basePrice = $basePrice - $item->getBaseDiscountAmount() + $item->getBaseHiddenTaxAmount();
                        }
                        $taxAmount = $price * $percent / 100;
                        $baseTaxAmount = $basePrice * $percent / 100;

                        if (isset($taxClassAmount[$taxClassId])) {
                            $taxClassAmount[$taxClassId]['tax_amount'] += $taxAmount;
                            $taxClassAmount[$taxClassId]['base_tax_amount'] += $baseTaxAmount;
                        } else {
                            $taxClassAmount[$taxClassId]['tax_amount'] = $taxAmount;
                            $taxClassAmount[$taxClassId]['base_tax_amount'] = $baseTaxAmount;
                            $taxClassAmount[$taxClassId]['title'] = $tax['title'];
                            $taxClassAmount[$taxClassId]['percent'] = $tax['percent'];
                        }
                    }
                }
            }

            foreach ($taxClassAmount as $key => $tax) {
                if ($tax['tax_amount'] == 0 && $tax['base_tax_amount'] == 0) {
                    unset($taxClassAmount[$key]);
                }
            }

            $taxClassAmount = array_values($taxClassAmount);
        }

        return $taxClassAmount;
    }

    /**
     * Returns the array of tax rates for the order
     *
     * @return array{totalRecords: int, items: list<array<array-key, mixed>>}|array<array-key, array<array-key, mixed>>
     */
    protected function _getTaxRateSubtotals(Mage_Sales_Model_Order $order): array
    {
        return Mage::getModel('tax/sales_order_tax')->getCollection()->loadByOrder($order)->toArray();
    }

    /**
     * Get calculated Shipping & Handling Tax
     *
     * This method returns array with format:
     * [
     *  $index => [
     *      'tax_amount'        => $taxAmount,
     *      'base_tax_amount'   => $baseTaxAmount,
     *      'hidden_tax_amount' => $hiddenTaxAmount
     *      'title'             => $title
     *      'percent'           => $percent
     *  ]
     * ]
     *
     * @return list<array{tax_amount: float, base_tax_amount: float, hidden_tax_amount?: float, title: string, percent: null}>
     */
    public function getShippingTax(Mage_Sales_Model_Order|Mage_Sales_Model_Order_Invoice|Mage_Sales_Model_Order_Creditmemo|null $source): array
    {
        if (Mage::registry('current_invoice')) {
            $current = Mage::registry('current_invoice');
        } elseif (Mage::registry('current_creditmemo')) {
            $current = Mage::registry('current_creditmemo');
        } else {
            $current = $source;
        }

        $taxClassAmount = [];
        if ($current && $source) {
            if ($current->getShippingTaxAmount() != 0 && $current->getBaseShippingTaxAmount() != 0) {
                $taxClassAmount[0]['tax_amount'] = $current->getShippingTaxAmount();
                $taxClassAmount[0]['base_tax_amount'] = $current->getBaseShippingTaxAmount();
                if ($current->getShippingHiddenTaxAmount() > 0) {
                    $taxClassAmount[0]['hidden_tax_amount'] = $current->getShippingHiddenTaxAmount();
                }
                $taxClassAmount[0]['title'] = $this->__('Shipping & Handling Tax');
                $taxClassAmount[0]['percent'] = null;
            }
        }

        return $taxClassAmount;
    }

    /**
     * Get all FPTs
     *
     * @param object|null $source A sales document, or any object with getAllItems()
     * @return array<array-key, float>
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getAllWeee(?object $source = null): array
    {
        if (Mage::registry('current_invoice')) {
            $source = Mage::registry('current_invoice');
        } elseif (Mage::registry('current_creditmemo')) {
            $source = Mage::registry('current_creditmemo');
        } elseif ($source == null) {
            $source = Mage::registry('current_order');
        }
        if ($source === null) {
            return [];
        }

        $store = is_callable([$source, 'getStore']) ? $source->getStore() : null;
        $order = $source instanceof Mage_Sales_Model_Order ? $source : null;
        if ($source instanceof Mage_Sales_Model_Order_Invoice || $source instanceof Mage_Sales_Model_Order_Creditmemo) {
            $order = $source->getOrder();
        }
        return Mage::helper('weee')->getDiscountedAmountsByTitle(
            $source->getAllItems(),
            $store instanceof Mage_Core_Model_Store ? $store : $this->_app->getStore(),
            $order ? new Mage_Weee_Model_DocumentAllocation()->feeWasIncludedInSubtotal($order) : null,
        );
    }

    /**
     * Check if we do not show notification about wrong display settings
     */
    public function isWrongDisplaySettingsIgnored(): bool
    {
        return $this->_isIgnored(Mage_Tax_Model_Config::XML_PATH_TAX_NOTIFICATION_PRICE_DISPLAY);
    }

    /**
     * Check if we do not show notification about wrong discount settings
     */
    public function isWrongDiscountSettingsIgnored(): bool
    {
        return $this->_isIgnored(Mage_Tax_Model_Config::XML_PATH_TAX_NOTIFICATION_DISCOUNT);
    }

    /**
     * Check if warning about conflicting FPT configuration should be shown
     */
    public function isConflictingFptTaxConfigurationSettingsIgnored(): bool
    {
        return $this->_isIgnored(Mage_Tax_Model_Config::XML_PATH_TAX_NOTIFICATION_FPT_CONFIGURATION);
    }

    /**
     * Return whether cross border trade is enabled or not
     */
    public function isCrossBorderTradeEnabled(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return (bool) $this->_config->crossBorderTradeEnabled($store);
    }

    /**
     * Use flag to store ignore setting rather than config to avoid config re-init/save
     * Read config value for backwards compatibility.
     *
     * @throws Mage_Core_Model_Store_Exception
     * @throws Throwable
     */
    protected function _isIgnored(string $key): bool
    {
        $flag = Mage::getModel('core/flag', ['flag_code' => $key])->loadSelf();
        if ($flag->getId()) {
            return (bool) $flag->getFlagData();
        }
        $configValue = $this->_app->getStore()->getConfig($key);
        if ($configValue !== null) {
            $flag->setFlagData((bool) $configValue)->save();
            return (bool) $configValue;
        }
        return false;
    }

    /**
     * @throws Throwable
     */
    public function setIsIgnored(string $key, bool $value): void
    {
        $flag = Mage::getModel('core/flag', ['flag_code' => $key])->loadSelf();
        $flag->setFlagData($value)->save();
    }
}
