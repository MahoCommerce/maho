<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tax
 */

declare(strict_types=1);

/**
 * @phpstan-import-type TotalConfig from Mage_Sales_Model_Quote_Address_Total_Abstract
 * @phpstan-import-type CalculationStep from Mage_Tax_Model_Resource_Calculation
 * @phpstan-type HiddenTax array{rate_key: string, value: float, base_value: float, incl_tax: ?bool, qty?: float|int, item?: Mage_Sales_Model_Quote_Item_Abstract}
 * @phpstan-type RateTaxGroup array{tax: float|int, base_tax: float|int}
 * @phpstan-type TotalTaxGroup array{applied_rates?: list<CalculationStep>, incl_tax?: ?bool, totals?: list<float|int>, base_totals?: list<float|int>, weee_tax?: list<float|int>, base_weee_tax?: list<float|int>, tax?: list<float|int>, base_tax?: list<float|int>}
 * @phpstan-type TaxPlan array{beforeDiscount: bool, subtotal: float, baseSubtotal: float, taxSubtotal: float, baseTaxSubtotal: float, discount: float, weeeBeforeDiscount: float, baseWeeeBeforeDiscount: float, weeeAfterDiscount: ?array{float, float}, taxes: array<string, float>}
 * @phpstan-type FixedTaxStep array{id: string, percent: null, hidden: bool, rates: list<array{base_real_amount: float|int, base_amount: float|int, amount: float|int, code: string, title: string, percent: null, position: int, priority: int}>}
 */
class Mage_Tax_Model_Sales_Total_Quote_Tax extends Mage_Sales_Model_Quote_Address_Total_Abstract
{
    /**
     * Tax module helper
     */
    protected ?Mage_Tax_Helper_Data $_helper = null;

    /**
     * Tax calculation model
     */
    protected ?Mage_Tax_Model_Calculation $_calculator = null;

    /**
     * Tax configuration object
     */
    protected ?Mage_Tax_Model_Config $_config = null;

    /**
     * Flag which is initialized when collect method is start.
     * Is used for checking if store tax and customer tax requests are similar
     */
    protected bool $_areTaxRequestsSimilar = false;

    /**
     * Array for the rounding deltas
     *
     * @var array<string, array<int|string, float>>
     */
    protected array $_roundingDeltas = [];

    /**
     * Array for the base rounding deltas
     *
     * @var array<string, array<int|string, float>>
     * @deprecated since 27.1 Nothing uses it.
     */
    protected array $_baseRoundingDeltas = [];

    /** @var array<string, array<string, TaxPlan>> the plan of each item, by item and rate key */
    private array $taxPlans = [];

    /** @var array<string, array<string, float>> the rounded taxes of each group, by item or "shipping" */
    private array $totalBaseTaxes = [];

    protected ?Mage_Core_Model_Store $_store = null;

    /**
     * Hidden taxes array
     *
     * @var list<HiddenTax>
     */
    protected array $_hiddenTaxes = [];

    /**
     * Weee helper class
     */
    protected ?Mage_Weee_Helper_Data $_weeeHelper = null;

    /**
     * Class constructor
     */
    public function __construct()
    {
        $this->setCode('tax');
        $this->_helper = Mage::helper('tax');
        $this->_calculator = Mage::getSingleton('tax/calculation');
        $this->_config = Mage::getSingleton('tax/config');
        $this->_weeeHelper = Mage::helper('weee');
    }

    /**
     * Round the total amounts in address
     */
    protected function _roundTotals(Mage_Sales_Model_Quote_Address $address): static
    {
        // initialize the delta to a small number to avoid non-deterministic behavior with rounding of 0.5
        $totalDelta = 0.000001;
        $baseTotalDelta = 0.000001;
        /*
         * The order of rounding is import here.
         * Tax is rounded first, to be consistent with unit based calculation.
         * Hidden tax and shipping_hidden_tax are rounded next, which are really part of tax.
         * Shipping is rounded before subtotal to minimize the chance that subtotal is
         * rounded differently because of the delta.
         * Here is an example: 19.2% tax rate, subtotal = 49.95, shipping = 9.99, discount = 20%
         * subtotalExclTax = 41.90436, tax = 7.7238, hidden_tax = 1.609128, shippingPriceExclTax = 8.38087
         * shipping_hidden_tax = 0.321826, discount = -11.988
         * The grand total is 47.952 ~= 47.95
         * The rounded values are:
         * tax = 7.72, hidden_tax = 1.61, shipping_hidden_tax = 0.32,
         * shipping = 8.39 (instead of 8.38 from simple rounding), subtotal = 41.9, discount = -11.99
         * The grand total calculated from the rounded value is 47.95
         * If we simply round each value and add them up, the result is 47.94, which is one penny off
         */
        $totalCodes = ['tax', 'hidden_tax', 'shipping_hidden_tax', 'shipping', 'subtotal', 'weee', 'discount'];
        foreach ($totalCodes as $totalCode) {
            $exactAmount = $address->getTotalAmount($totalCode);
            $baseExactAmount = $address->getBaseTotalAmount($totalCode);
            if (!$exactAmount && !$baseExactAmount) {
                continue;
            }
            $roundedAmount = $this->_calculator->round($exactAmount + $totalDelta);
            $baseRoundedAmount = $this->_calculator->round($baseExactAmount + $baseTotalDelta);
            $address->setTotalAmount($totalCode, $roundedAmount);
            $address->setBaseTotalAmount($totalCode, $baseRoundedAmount);
            $totalDelta = $exactAmount + $totalDelta - $roundedAmount;
            $baseTotalDelta = $baseExactAmount + $baseTotalDelta - $baseRoundedAmount;
        }
        return $this;
    }

    /**
     * Collect tax totals for quote address
     */
    #[\Override]
    public function collect(Mage_Sales_Model_Quote_Address $address): static
    {
        parent::collect($address);
        $this->_roundingDeltas = [];
        $this->taxPlans = [];
        $this->totalBaseTaxes = [];
        $this->_hiddenTaxes = [];
        $address->setShippingTaxAmount(0);
        $address->setBaseShippingTaxAmount(0);

        $this->_store = $address->getQuote()->getStore();
        $this->_calculator->setCustomer($address->getQuote()->getCustomer());

        if (!$address->getAppliedTaxesReset()) {
            $address->setAppliedTaxes([]);
        }

        $items = $this->_getAddressItems($address);
        if (!count($items)) {
            return $this;
        }
        $request = $this->_calculator->getRateRequest(
            $address,
            $address->getQuote()->getBillingAddress(),
            $address->getQuote()->getCustomerTaxClassId(),
            $this->_store,
        );

        if ($this->_config->priceIncludesTax($this->_store)) {
            if ($this->_helper->isCrossBorderTradeEnabled($this->_store)) {
                $this->_areTaxRequestsSimilar = true;
            } else {
                $this->_areTaxRequestsSimilar = $this->_calculator->compareRequests(
                    $this->_calculator->getRateOriginRequest($this->_store),
                    $request,
                );
            }
        }

        switch ($this->_config->getAlgorithm($this->_store)) {
            case Mage_Tax_Model_Calculation::CALC_UNIT_BASE:
                $this->_unitBaseCalculation($address, $request);
                break;
            case Mage_Tax_Model_Calculation::CALC_ROW_BASE:
                $this->_rowBaseCalculation($address, $request);
                break;
            case Mage_Tax_Model_Calculation::CALC_TOTAL_BASE:
                $this->planTotalBase($address, $items, $request);
                $this->_totalBaseCalculation($address, $request);
                break;
            default:
                break;
        }

        $this->_addAmount($address->getExtraTaxAmount());
        $this->_addBaseAmount($address->getBaseExtraTaxAmount());
        $this->_calculateShippingTax($address, $request);

        $this->_processHiddenTaxes();

        //round total amounts in address
        $this->_roundTotals($address);
        $this->taxPlans = [];
        $this->totalBaseTaxes = [];
        return $this;
    }

    /**
     * Process hidden taxes for items and shipping (in accordance with hidden tax type)
     */
    protected function _processHiddenTaxes(): void
    {
        $this->_getAddress()->setTotalAmount('hidden_tax', 0);
        $this->_getAddress()->setBaseTotalAmount('hidden_tax', 0);
        $this->_getAddress()->setTotalAmount('shipping_hidden_tax', 0);
        $this->_getAddress()->setBaseTotalAmount('shipping_hidden_tax', 0);
        foreach ($this->_hiddenTaxes as $taxInfoItem) {
            if (isset($taxInfoItem['item'])) {
                // Item hidden taxes
                $item = $taxInfoItem['item'];
                $hiddenTax = $taxInfoItem['value'];
                $baseHiddenTax = $taxInfoItem['base_value'];
                $qty = $taxInfoItem['qty'];

                $hiddenTax = $this->_calculator->round($hiddenTax);
                $baseHiddenTax = $this->_calculator->round($baseHiddenTax);
                $item->setHiddenTaxAmount(max(0, $qty * $hiddenTax));
                $item->setBaseHiddenTaxAmount(max(0, $qty * $baseHiddenTax));
                $this->_getAddress()->addTotalAmount('hidden_tax', (float) $item->getHiddenTaxAmount());
                $this->_getAddress()->addBaseTotalAmount('hidden_tax', (float) $item->getBaseHiddenTaxAmount());
            } else {
                // Shipping hidden taxes
                $hiddenTax = $taxInfoItem['value'];
                $baseHiddenTax = $taxInfoItem['base_value'];

                $hiddenTax = $this->_calculator->round($hiddenTax);
                $baseHiddenTax = $this->_calculator->round($baseHiddenTax);

                $this->_getAddress()->addTotalAmount('shipping_hidden_tax', $hiddenTax);
                $this->_getAddress()->addBaseTotalAmount('shipping_hidden_tax', $baseHiddenTax);

                $this->_getAddress()->setShippingHiddenTaxAmount(max(0, $hiddenTax));
                $this->_getAddress()->setBaseShippingHiddenTaxAmount(max(0, $baseHiddenTax));
            }
        }
    }

    /**
     * Check if price include tax should be used for calculations.
     * We are using price include tax just in case when catalog prices are including tax
     * and customer tax request is same as store tax request
     */
    protected function _usePriceIncludeTax(Mage_Core_Model_Store|int|string|null $store): bool
    {
        if ($this->_config->priceIncludesTax($store) || $this->_config->getNeedUsePriceExcludeTax()) {
            return $this->_areTaxRequestsSimilar;
        }
        return false;
    }

    /**
     * @param list<CalculationStep> $appliedRates
     */
    protected function _calculateShippingTaxByRate(
        Mage_Sales_Model_Quote_Address $address,
        float $rate,
        array $appliedRates,
        ?string $taxId = null,
    ): void {
        $inclTax = $address->getIsShippingInclTax();
        $rateKey = ($taxId == null) ? (string) $rate : $taxId;
        $plan = $this->planShippingTaxByRate($address, $rate);
        if ($plan === null) {
            return;
        }
        $totalBase = $this->_config->getAlgorithm($this->_store) == Mage_Tax_Model_Calculation::CALC_TOTAL_BASE;
        $round = fn(string $type, float $amount): float => $totalBase
            ? $this->roundedTotalBaseTax($type, $inclTax, $rateKey, 'shipping', $amount)
            : $this->_calculator->round($amount);

        $tax = $round('regular', $plan['tax']);
        $baseTax = $round('base', $plan['base_tax']);
        $this->_addAmount(max(0, $tax));
        $this->_addBaseAmount(max(0, $baseTax));

        if ($inclTax && $plan['discount']) {
            if ($totalBase) {
                $taxBeforeDiscount = $tax + $round('hidden', $plan['tax_before_discount'] - $plan['tax']);
                $baseTaxBeforeDiscount = $baseTax + $round('hidden_base', $plan['base_tax_before_discount'] - $plan['base_tax']);
            } else {
                $taxBeforeDiscount = $this->_calculator->round($plan['tax_before_discount']);
                $baseTaxBeforeDiscount = $this->_calculator->round($plan['base_tax_before_discount']);
            }
            $this->_hiddenTaxes[] = [
                'rate_key' => $rateKey,
                'value' => max(0, $taxBeforeDiscount - max(0, $tax)),
                'base_value' => max(0, $baseTaxBeforeDiscount - max(0, $baseTax)),
                'incl_tax' => $inclTax,
            ];
        }

        $address->setShippingTaxAmount($address->getShippingTaxAmount() + max(0, $tax));
        $address->setBaseShippingTaxAmount($address->getBaseShippingTaxAmount() + max(0, $baseTax));
        $this->_saveAppliedTaxes($address, $appliedRates, $tax, $baseTax, $rate);
    }

    /**
     * Compute the exact shipping tax for one rate, after and before the shipping discount.
     * Return null when the calculation sequence of the store is unknown.
     *
     * @return array{tax: float, base_tax: float, tax_before_discount: float, base_tax_before_discount: float, discount: float}|null
     */
    private function planShippingTaxByRate(Mage_Sales_Model_Quote_Address $address, float $rate): ?array
    {
        $inclTax = $address->getIsShippingInclTax();
        $shipping = (float) $address->getShippingTaxable();
        $baseShipping = (float) $address->getBaseShippingTaxable();
        $discount = 0.0;
        $baseDiscount = 0.0;
        switch ($this->_helper->getCalculationSequence($this->_store)) {
            case Mage_Tax_Model_Calculation::CALC_TAX_BEFORE_DISCOUNT_ON_EXCL:
            case Mage_Tax_Model_Calculation::CALC_TAX_BEFORE_DISCOUNT_ON_INCL:
                break;
            case Mage_Tax_Model_Calculation::CALC_TAX_AFTER_DISCOUNT_ON_EXCL:
            case Mage_Tax_Model_Calculation::CALC_TAX_AFTER_DISCOUNT_ON_INCL:
                $discount = (float) $address->getShippingDiscountAmount();
                $baseDiscount = (float) $address->getBaseShippingDiscountAmount();
                break;
            default:
                return null;
        }
        return [
            'tax' => $this->_calculator->calcTaxAmount($shipping - $discount, $rate, $inclTax, false),
            'base_tax' => $this->_calculator->calcTaxAmount($baseShipping - $baseDiscount, $rate, $inclTax, false),
            'tax_before_discount' => $this->_calculator->calcTaxAmount($shipping, $rate, $inclTax, false),
            'base_tax_before_discount' => $this->_calculator->calcTaxAmount($baseShipping, $rate, $inclTax, false),
            'discount' => $discount,
        ];
    }

    /**
     * Plan the total based calculation: compute the exact taxes of the items and of the shipping, then round the
     * taxes of each rate as one group with the money allocator.
     *
     * @param Mage_Sales_Model_Quote_Item[] $items
     */
    private function planTotalBase(Mage_Sales_Model_Quote_Address $address, array $items, \Maho\DataObject $request): void
    {
        $exact = [];
        $record = static function (array $amounts, ?bool $inclTax, string $rateKey, string $owner) use (&$exact): void {
            foreach ($amounts as $type => $amount) {
                $exact[$type . ($inclTax ? '1' : '') . '|' . $rateKey][$owner] = $amount;
            }
        };
        $catalogPriceInclTax = $this->_config->priceIncludesTax($this->_store);
        foreach ($items as $item) {
            if ($item->getParentItem()) {
                continue;
            }
            $targets = $item->getHasChildren() && $item->isChildrenCalculated() ? $item->getChildren() : [$item];
            foreach ($targets as $target) {
                $request->setProductClassId($target->getProduct()->getTaxClassId());
                $owner = (string) spl_object_id($target);
                $rates = $catalogPriceInclTax
                    ? [(string) $this->_calculator->getRate($request) => $this->_calculator->getRate($request)]
                    : array_column($this->_calculator->getAppliedRates($request), 'percent', 'id');
                foreach ($rates as $rateKey => $rate) {
                    $this->taxPlans[$owner][(string) $rateKey] = $this->planTaxPerRate($target, (float) $rate);
                    $record($this->taxPlans[$owner][(string) $rateKey]['taxes'], $target->getIsPriceInclTax(), (string) $rateKey, $owner);
                }
            }
        }

        $request->setProductClassId($this->_config->getShippingTaxClass($this->_store));
        $inclTax = $address->getIsShippingInclTax();
        $rates = $inclTax
            ? [(string) $this->_calculator->getRate($request) => $this->_calculator->getRate($request)]
            : array_column($this->_calculator->getAppliedRates($request), 'percent', 'id');
        foreach ($rates as $rateKey => $rate) {
            $plan = $this->planShippingTaxByRate($address, (float) $rate);
            if ($plan === null) {
                continue;
            }
            $amounts = ['regular' => $plan['tax'], 'base' => $plan['base_tax']];
            if ($inclTax && $plan['discount']) {
                $amounts['hidden'] = $plan['tax_before_discount'] - $plan['tax'];
                $amounts['hidden_base'] = $plan['base_tax_before_discount'] - $plan['base_tax'];
            }
            $record($amounts, $inclTax, (string) $rateKey, 'shipping');
        }

        $precision = $this->_store->getPricePrecision();
        // Round the items as the subtotal collector does, so their net and tax agree, and give the shipping the rest.
        $items = array_map(static fn(array $amounts): array => array_diff_key($amounts, ['shipping' => true]), $exact);
        $this->totalBaseTaxes = $this->_helper->roundTaxGroups($items, $precision);
        foreach ($exact as $group => $amounts) {
            if (isset($amounts['shipping'])) {
                $this->totalBaseTaxes[$group]['shipping'] = round(\Maho\Money\Allocator::round(array_sum($amounts), $precision) - array_sum($this->totalBaseTaxes[$group]), $precision);
            }
        }
        // The tax and the hidden tax of a rate must add up to its rounded tax before the discount.
        foreach ($exact as $group => $hidden) {
            $type = rtrim((string) strstr($group, '|', true), '1');
            if ($type !== 'hidden' && $type !== 'hidden_base') {
                continue;
            }
            $regular = array_sum($exact[($type === 'hidden' ? 'regular' : 'base') . substr($group, strlen($type))] ?? []);
            $total = \Maho\Money\Allocator::round($regular + array_sum($hidden), $precision) - \Maho\Money\Allocator::round($regular, $precision);
            $this->totalBaseTaxes[$group] = \Maho\Money\Allocator::allocate($total, $hidden, $precision);
        }
    }

    /**
     * Return the planned rounded tax of $type for $owner, an item or the shipping. Without a plan, round $amount alone.
     */
    private function roundedTotalBaseTax(string $type, ?bool $inclTax, string $rateKey, string $owner, float $amount): float
    {
        return $this->totalBaseTaxes[$type . ($inclTax ? '1' : '') . '|' . $rateKey][$owner] ?? $this->_calculator->round($amount);
    }

    /**
     * Tax calculation for shipping price
     */
    protected function _calculateShippingTax(Mage_Sales_Model_Quote_Address $address, \Maho\DataObject $taxRateRequest): static
    {
        $taxRateRequest->setProductClassId($this->_config->getShippingTaxClass($this->_store));
        $rate = $this->_calculator->getRate($taxRateRequest);
        $inclTax = $address->getIsShippingInclTax();

        $address->setShippingTaxAmount(0);
        $address->setBaseShippingTaxAmount(0);
        $address->setShippingHiddenTaxAmount(0);
        $address->setBaseShippingHiddenTaxAmount(0);
        $appliedRates = $this->_calculator->getAppliedRates($taxRateRequest);
        if ($inclTax) {
            $this->_calculateShippingTaxByRate($address, $rate, $appliedRates);
        } else {
            foreach ($appliedRates as $appliedRate) {
                $taxRate = $appliedRate['percent'];
                $taxId = $appliedRate['id'];
                $this->_calculateShippingTaxByRate($address, $taxRate, [$appliedRate], $taxId);
            }
        }
        return $this;
    }

    /**
     * Calculate address tax amount based on one unit price and tax amount
     */
    protected function _unitBaseCalculation(Mage_Sales_Model_Quote_Address $address, \Maho\DataObject $taxRateRequest): static
    {
        $items = $this->_getAddressItems($address);
        $itemTaxGroups = [];
        $store = $address->getQuote()->getStore();
        $catalogPriceInclTax = $this->_config->priceIncludesTax($store);

        foreach ($items as $item) {
            if ($item->getParentItem()) {
                continue;
            }

            if ($item->getHasChildren() && $item->isChildrenCalculated()) {
                foreach ($item->getChildren() as $child) {
                    $this->_unitBaseProcessItemTax(
                        $address,
                        $child,
                        $taxRateRequest,
                        $itemTaxGroups,
                        $catalogPriceInclTax,
                    );
                }
                $this->_recalculateParent($item);
            } else {
                $this->_unitBaseProcessItemTax(
                    $address,
                    $item,
                    $taxRateRequest,
                    $itemTaxGroups,
                    $catalogPriceInclTax,
                );
            }
        }
        if ($address->getQuote()->getTaxesForItems()) {
            $itemTaxGroups += $address->getQuote()->getTaxesForItems();
        }
        $address->getQuote()->setTaxesForItems($itemTaxGroups);
        return $this;
    }

    /**
     * @param array<int|string, list<CalculationStep>> $itemTaxGroups
     */
    protected function _unitBaseProcessItemTax(
        Mage_Sales_Model_Quote_Address $address,
        Mage_Sales_Model_Quote_Item_Abstract $item,
        \Maho\DataObject $taxRateRequest,
        array &$itemTaxGroups,
        bool $catalogPriceInclTax,
    ): void {
        $taxRateRequest->setProductClassId($item->getProduct()->getTaxClassId());
        $rate = $this->_calculator->getRate($taxRateRequest);

        $item->setTaxAmount(0);
        $item->setBaseTaxAmount(0);
        $item->setHiddenTaxAmount(0);
        $item->setBaseHiddenTaxAmount(0);
        $item->setTaxPercent($rate);
        $item->setDiscountTaxCompensation(0);
        $rowTotalInclTax = $item->getRowTotalInclTax();
        $recalculateRowTotalInclTax = false;
        if (!isset($rowTotalInclTax)) {
            $qty = $item->getTotalQty();
            $item->setRowTotalInclTax($this->_store->roundPrice($item->getTaxableAmount() * $qty));
            $item->setBaseRowTotalInclTax(
                $this->_store->roundPrice($item->getBaseTaxableAmount() * $qty),
            );
            $recalculateRowTotalInclTax = true;
        }

        $appliedRates = $this->_calculator->getAppliedRates($taxRateRequest);
        $item->setTaxRates($appliedRates);
        if ($catalogPriceInclTax) {
            $this->_calcUnitTaxAmount($item, $rate);
            $this->_saveAppliedTaxes(
                $address,
                $appliedRates,
                $item->getTaxAmount(),
                $item->getBaseTaxAmount(),
                $rate,
            );
        } else {
            //need to calculate each tax separately
            $taxGroups = [];
            foreach ($appliedRates as $appliedTax) {
                $taxId = $appliedTax['id'];
                $taxRate = $appliedTax['percent'];
                $this->_calcUnitTaxAmount($item, $taxRate, $taxGroups, $taxId, $recalculateRowTotalInclTax);
                $this->_saveAppliedTaxes(
                    $address,
                    [$appliedTax],
                    $taxGroups[$taxId]['tax'],
                    $taxGroups[$taxId]['base_tax'],
                    $taxRate,
                );
            }
            //We need to calculate weeeAmountInclTax using multiple tax rate here
            //because the _calculateWeeeTax and _calculateRowWeeeTax only take one tax rate
            if ($this->_weeeHelper->isEnabled() && $this->_weeeHelper->isTaxable()) {
                $this->_calculateWeeeAmountInclTax($item, $appliedRates, false);
                $this->_calculateWeeeAmountInclTax($item, $appliedRates, true);
            }
        }
        if ($rate > 0) {
            $itemTaxGroups[$item->getId()] = $appliedRates;
        }
        $this->_addAmount($item->getTaxAmount());
        $this->_addBaseAmount($item->getBaseTaxAmount());
    }

    /**
     * Calculate unit tax amount based on unit price
     *
     * @param array<int|string, RateTaxGroup>|null $taxGroups
     */
    protected function _calcUnitTaxAmount(
        Mage_Sales_Model_Quote_Item_Abstract $item,
        float $rate,
        ?array &$taxGroups = null,
        ?string $taxId = null,
        bool $recalculateRowTotalInclTax = false,
    ): static {
        $qty = $item->getTotalQty();
        $inclTax = $item->getIsPriceInclTax();
        $price = $item->getTaxableAmount();
        $basePrice = $item->getBaseTaxableAmount();
        $rateKey = ($taxId == null) ? (string) $rate : $taxId;

        $isWeeeEnabled = $this->_weeeHelper->isEnabled();
        $isWeeeTaxable = $this->_weeeHelper->isTaxable();

        $unitTaxBeforeDiscount = null;
        $weeeTaxBeforeDiscount = null;
        $baseUnitTaxBeforeDiscount = null;
        $baseWeeeTaxBeforeDiscount = null;

        switch ($this->_config->getCalculationSequence($this->_store)) {
            case Mage_Tax_Model_Calculation::CALC_TAX_BEFORE_DISCOUNT_ON_EXCL:
            case Mage_Tax_Model_Calculation::CALC_TAX_BEFORE_DISCOUNT_ON_INCL:
                $unitTaxBeforeDiscount = $this->_calculator->calcTaxAmount($price, $rate, $inclTax, false);
                $baseUnitTaxBeforeDiscount = $this->_calculator->calcTaxAmount($basePrice, $rate, $inclTax, false);

                if ($isWeeeEnabled && $isWeeeTaxable) {
                    $weeeTaxBeforeDiscount = $this->_calculateWeeeTax(0, $item, $rate, false);
                    $unitTaxBeforeDiscount += $weeeTaxBeforeDiscount;
                    $baseWeeeTaxBeforeDiscount = $this->_calculateWeeeTax(0, $item, $rate);
                    $baseUnitTaxBeforeDiscount += $baseWeeeTaxBeforeDiscount;
                }
                $unitTaxBeforeDiscount = $unitTax = $this->_calculator->round($unitTaxBeforeDiscount);
                $baseUnitTaxBeforeDiscount = $baseUnitTax = $this->_calculator->round($baseUnitTaxBeforeDiscount);
                break;
            case Mage_Tax_Model_Calculation::CALC_TAX_AFTER_DISCOUNT_ON_EXCL:
            case Mage_Tax_Model_Calculation::CALC_TAX_AFTER_DISCOUNT_ON_INCL:
                $discountAmount = $item->getDiscountAmount() / $qty;
                $baseDiscountAmount = $item->getBaseDiscountAmount() / $qty;

                //We want to remove weee
                if ($isWeeeEnabled && $this->_weeeHelper->includeInSubtotal()) {
                    $discountAmount = $discountAmount - $item->getWeeeDiscount() / $qty;
                    $baseDiscountAmount = $baseDiscountAmount - $item->getBaseWeeeDiscount() / $qty;
                }

                $unitTaxBeforeDiscount = $this->_calculator->calcTaxAmount($price, $rate, $inclTax, false);
                $unitTaxDiscount = $this->_calculator->calcTaxAmount($discountAmount, $rate, $inclTax, false);
                $unitTax = $this->_calculator->round(max($unitTaxBeforeDiscount - $unitTaxDiscount, 0));

                $baseUnitTaxBeforeDiscount = $this->_calculator->calcTaxAmount($basePrice, $rate, $inclTax, false);
                $baseUnitTaxDiscount = $this->_calculator->calcTaxAmount($baseDiscountAmount, $rate, $inclTax, false);
                $baseUnitTax = $this->_calculator->round(max($baseUnitTaxBeforeDiscount - $baseUnitTaxDiscount, 0));

                if ($isWeeeEnabled && $this->_weeeHelper->isTaxable()) {
                    $weeeTax = $this->_calculateRowWeeeTax($item->getWeeeDiscount(), $item, $rate, false);
                    $weeeTax = $weeeTax / $qty;
                    $unitTax += $weeeTax;
                    $baseWeeeTax = $this->_calculateRowWeeeTax($item->getBaseWeeeDiscount(), $item, $rate);
                    $baseWeeeTax = $baseWeeeTax / $qty;
                    $baseUnitTax += $baseWeeeTax;
                }

                $unitTax = $this->_calculator->round($unitTax);
                $baseUnitTax = $this->_calculator->round($baseUnitTax);

                //Calculate the weee taxes before discount
                $weeeTaxBeforeDiscount = 0;
                $baseWeeeTaxBeforeDiscount = 0;

                if ($isWeeeTaxable) {
                    $weeeTaxBeforeDiscount = $this->_calculateWeeeTax(0, $item, $rate, false);
                    $unitTaxBeforeDiscount += $weeeTaxBeforeDiscount;
                    $baseWeeeTaxBeforeDiscount = $this->_calculateWeeeTax(0, $item, $rate);
                    $baseUnitTaxBeforeDiscount += $baseWeeeTaxBeforeDiscount;
                }

                $unitTaxBeforeDiscount = max(0, $this->_calculator->round($unitTaxBeforeDiscount));
                $baseUnitTaxBeforeDiscount = max(0, $this->_calculator->round($baseUnitTaxBeforeDiscount));

                if ($inclTax && $discountAmount > 0) {
                    $hiddenTax = $unitTaxBeforeDiscount - $unitTax;
                    $baseHiddenTax = $baseUnitTaxBeforeDiscount - $baseUnitTax;
                    $this->_hiddenTaxes[] = [
                        'rate_key' => $rateKey,
                        'qty' => $qty,
                        'item' => $item,
                        'value' => $hiddenTax,
                        'base_value' => $baseHiddenTax,
                        'incl_tax' => $inclTax,
                    ];
                } elseif ($discountAmount > $price) { // case with 100% discount on price incl. tax
                    $hiddenTax = $discountAmount - $price;
                    $baseHiddenTax = $baseDiscountAmount - $basePrice;
                    $this->_hiddenTaxes[] = [
                        'rate_key' => $rateKey,
                        'qty' => $qty,
                        'item' => $item,
                        'value' => $hiddenTax,
                        'base_value' => $baseHiddenTax,
                        'incl_tax' => $inclTax,
                    ];
                }
                // calculate discount compensation
                // We need the discount compensation when don't calculate the hidden taxes
                // (when product does not include taxes)
                if (!$item->getNoDiscount() && $item->getWeeeTaxApplied()) {
                    $item->setDiscountTaxCompensation($item->getDiscountTaxCompensation()
                    + $unitTaxBeforeDiscount * $qty - max(0, $unitTax) * $qty);
                }
                break;
        }

        if (isset($unitTax, $baseUnitTax)) {
            $rowTax = $this->_store->roundPrice(max(0, $qty * $unitTax));
            $baseRowTax = $this->_store->roundPrice(max(0, $qty * $baseUnitTax));
            $item->setTaxAmount($item->getTaxAmount() + $rowTax);
            $item->setBaseTaxAmount($item->getBaseTaxAmount() + $baseRowTax);
            if (is_array($taxGroups)) {
                $taxGroups[$rateKey] = ['tax' => max(0, $rowTax), 'base_tax' => max(0, $baseRowTax)];
            }
        }

        $rowTotalInclTax = $item->getRowTotalInclTax();
        if (!isset($rowTotalInclTax) || $recalculateRowTotalInclTax) {
            if ($this->_config->priceIncludesTax($this->_store)) {
                $item->setRowTotalInclTax($price * $qty);
                $item->setBaseRowTotalInclTax($basePrice * $qty);
            } else {
                $item->setRowTotalInclTax(
                    $item->getRowTotalInclTax() + ($unitTaxBeforeDiscount - $weeeTaxBeforeDiscount) * $qty,
                );
                $item->setBaseRowTotalInclTax(
                    $item->getBaseRowTotalInclTax()
                    + ($baseUnitTaxBeforeDiscount - $baseWeeeTaxBeforeDiscount) * $qty,
                );
            }
        }

        return $this;
    }

    /**
     * Calculate address total tax based on row total
     */
    protected function _rowBaseCalculation(Mage_Sales_Model_Quote_Address $address, \Maho\DataObject $taxRateRequest): static
    {
        $items = $this->_getAddressItems($address);
        $itemTaxGroups = [];
        $store = $address->getQuote()->getStore();
        $catalogPriceInclTax = $this->_config->priceIncludesTax($store);

        foreach ($items as $item) {
            if ($item->getParentItem()) {
                continue;
            }
            if ($item->getHasChildren() && $item->isChildrenCalculated()) {
                foreach ($item->getChildren() as $child) {
                    $this->_rowBaseProcessItemTax(
                        $address,
                        $child,
                        $taxRateRequest,
                        $itemTaxGroups,
                        $catalogPriceInclTax,
                    );
                }
                $this->_recalculateParent($item);
            } else {
                $this->_rowBaseProcessItemTax(
                    $address,
                    $item,
                    $taxRateRequest,
                    $itemTaxGroups,
                    $catalogPriceInclTax,
                );
            }
        }

        if ($address->getQuote()->getTaxesForItems()) {
            $itemTaxGroups += $address->getQuote()->getTaxesForItems();
        }
        $address->getQuote()->setTaxesForItems($itemTaxGroups);
        return $this;
    }

    /**
     * @param array<int|string, list<CalculationStep>> $itemTaxGroups
     */
    protected function _rowBaseProcessItemTax(Mage_Sales_Model_Quote_Address $address, Mage_Sales_Model_Quote_Item_Abstract $item, \Maho\DataObject $taxRateRequest, array &$itemTaxGroups, bool $catalogPriceInclTax): void
    {
        $taxRateRequest->setProductClassId($item->getProduct()->getTaxClassId());
        $rate = $this->_calculator->getRate($taxRateRequest);

        $item->setTaxAmount(0);
        $item->setBaseTaxAmount(0);
        $item->setHiddenTaxAmount(0);
        $item->setBaseHiddenTaxAmount(0);
        $item->setTaxPercent($rate);
        $item->setDiscountTaxCompensation(0);
        $rowTotalInclTax = $item->getRowTotalInclTax();
        $recalculateRowTotalInclTax = false;
        if (!isset($rowTotalInclTax)) {
            $item->setRowTotalInclTax($item->getTaxableAmount());
            $item->setBaseRowTotalInclTax($item->getBaseTaxableAmount());
            $recalculateRowTotalInclTax = true;
        }

        $appliedRates = $this->_calculator->getAppliedRates($taxRateRequest);
        $item->setTaxRates($appliedRates);
        if ($catalogPriceInclTax) {
            $this->_calcRowTaxAmount($item, $rate);
            $this->_saveAppliedTaxes(
                $address,
                $appliedRates,
                $item->getTaxAmount(),
                $item->getBaseTaxAmount(),
                $rate,
            );
        } else {
            //need to calculate each tax separately
            $taxGroups = [];
            foreach ($appliedRates as $appliedTax) {
                $taxId = $appliedTax['id'];
                $taxRate = $appliedTax['percent'];
                $this->_calcRowTaxAmount($item, $taxRate, $taxGroups, $taxId, $recalculateRowTotalInclTax);
                $this->_saveAppliedTaxes(
                    $address,
                    [$appliedTax],
                    $taxGroups[$taxId]['tax'],
                    $taxGroups[$taxId]['base_tax'],
                    $taxRate,
                );
            }
            //We need to calculate weeeAmountInclTax using multiple tax rate here
            //because the _calculateWeeeTax and _calculateRowWeeeTax only take one tax rate
            if ($this->_weeeHelper->isEnabled() && $this->_weeeHelper->isTaxable()) {
                $this->_calculateWeeeAmountInclTax($item, $appliedRates, false);
                $this->_calculateWeeeAmountInclTax($item, $appliedRates, true);
            }
        }
        if ($rate > 0) {
            $itemTaxGroups[$item->getId()] = $appliedRates;
        }
        $this->_addAmount($item->getTaxAmount());
        $this->_addBaseAmount($item->getBaseTaxAmount());
    }

    /**
     * Calculate item tax amount based on row total
     *
     * @param array<int|string, RateTaxGroup>|null $taxGroups
     */
    protected function _calcRowTaxAmount(
        Mage_Sales_Model_Quote_Item_Abstract $item,
        float $rate,
        ?array &$taxGroups = null,
        ?string $taxId = null,
        bool $recalculateRowTotalInclTax = false,
    ): static {
        $inclTax = $item->getIsPriceInclTax();
        $subtotal = $item->getTaxableAmount();
        $baseSubtotal = $item->getBaseTaxableAmount();
        $rateKey = ($taxId == null) ? (string) $rate : $taxId;

        $isWeeeEnabled = $this->_weeeHelper->isEnabled();
        $isWeeeTaxable = $this->_weeeHelper->isTaxable();

        $rowTaxBeforeDiscount = null;
        $baseRowTaxBeforeDiscount = null;
        $weeeRowTaxBeforeDiscount = null;
        $baseWeeeRowTaxBeforeDiscount = null;

        switch ($this->_helper->getCalculationSequence($this->_store)) {
            case Mage_Tax_Model_Calculation::CALC_TAX_BEFORE_DISCOUNT_ON_EXCL:
            case Mage_Tax_Model_Calculation::CALC_TAX_BEFORE_DISCOUNT_ON_INCL:
                $rowTaxBeforeDiscount = $this->_calculator->calcTaxAmount($subtotal, $rate, $inclTax, false);
                $baseRowTaxBeforeDiscount = $this->_calculator->calcTaxAmount($baseSubtotal, $rate, $inclTax, false);

                if ($isWeeeEnabled && $isWeeeTaxable) {
                    $weeeRowTaxBeforeDiscount = $this->_calculateRowWeeeTax(0, $item, $rate, false);
                    $rowTaxBeforeDiscount += $weeeRowTaxBeforeDiscount;
                    $baseWeeeRowTaxBeforeDiscount = $this->_calculateRowWeeeTax(0, $item, $rate);
                    $baseRowTaxBeforeDiscount += $baseWeeeRowTaxBeforeDiscount;
                }
                $rowTaxBeforeDiscount = $rowTax = $this->_calculator->round($rowTaxBeforeDiscount);
                $baseRowTaxBeforeDiscount = $baseRowTax = $this->_calculator->round($baseRowTaxBeforeDiscount);
                break;
            case Mage_Tax_Model_Calculation::CALC_TAX_AFTER_DISCOUNT_ON_EXCL:
            case Mage_Tax_Model_Calculation::CALC_TAX_AFTER_DISCOUNT_ON_INCL:
                $discountAmount = $item->getDiscountAmount();
                $baseDiscountAmount = $item->getBaseDiscountAmount();

                if ($isWeeeEnabled && $this->_weeeHelper->includeInSubtotal()) {
                    $discountAmount = $discountAmount - $item->getWeeeDiscount();
                    $baseDiscountAmount = $baseDiscountAmount - $item->getBaseWeeeDiscount();
                }

                $rowTax = $this->_calculator->calcTaxAmount(
                    max($subtotal - $discountAmount, 0),
                    $rate,
                    $inclTax,
                );
                $baseRowTax = $this->_calculator->calcTaxAmount(
                    max($baseSubtotal - $baseDiscountAmount, 0),
                    $rate,
                    $inclTax,
                );

                if ($isWeeeEnabled && $this->_weeeHelper->isTaxable()) {
                    $weeeTax = $this->_calculateRowWeeeTax($item->getWeeeDiscount(), $item, $rate, false);
                    $rowTax += $weeeTax;
                    $baseWeeeTax = $this->_calculateRowWeeeTax($item->getBaseWeeeDiscount(), $item, $rate);
                    $baseRowTax += $baseWeeeTax;
                }

                $rowTax = $this->_calculator->round($rowTax);
                $baseRowTax = $this->_calculator->round($baseRowTax);

                //Calculate the Row Tax before discount
                $rowTaxBeforeDiscount = $this->_calculator->calcTaxAmount(
                    $subtotal,
                    $rate,
                    $inclTax,
                    false,
                );
                $baseRowTaxBeforeDiscount = $this->_calculator->calcTaxAmount(
                    $baseSubtotal,
                    $rate,
                    $inclTax,
                    false,
                );

                //Calculate the Weee taxes before discount
                $weeeRowTaxBeforeDiscount = 0;
                $baseWeeeRowTaxBeforeDiscount = 0;
                if ($isWeeeTaxable) {
                    $weeeRowTaxBeforeDiscount = $this->_calculateRowWeeeTax(0, $item, $rate, false);
                    $rowTaxBeforeDiscount += $weeeRowTaxBeforeDiscount;
                    $baseWeeeRowTaxBeforeDiscount = $this->_calculateRowWeeeTax(0, $item, $rate);
                    $baseRowTaxBeforeDiscount += $baseWeeeRowTaxBeforeDiscount;
                }

                $rowTaxBeforeDiscount = max(0, $this->_calculator->round($rowTaxBeforeDiscount));
                $baseRowTaxBeforeDiscount = max(0, $this->_calculator->round($baseRowTaxBeforeDiscount));

                if ($inclTax && $discountAmount > 0) {
                    $hiddenTax = $rowTaxBeforeDiscount - $rowTax;
                    $baseHiddenTax = $baseRowTaxBeforeDiscount - $baseRowTax;
                    $this->_hiddenTaxes[] = [
                        'rate_key' => $rateKey,
                        'qty' => 1,
                        'item' => $item,
                        'value' => $hiddenTax,
                        'base_value' => $baseHiddenTax,
                        'incl_tax' => $inclTax,
                    ];
                } elseif ($discountAmount > $subtotal) { // case with 100% discount on price incl. tax
                    $hiddenTax = $discountAmount - $subtotal;
                    $baseHiddenTax = $baseDiscountAmount - $baseSubtotal;
                    $this->_hiddenTaxes[] = [
                        'rate_key' => $rateKey,
                        'qty' => 1,
                        'item' => $item,
                        'value' => $hiddenTax,
                        'base_value' => $baseHiddenTax,
                        'incl_tax' => $inclTax,
                    ];
                }
                // calculate discount compensation
                if (!$item->getNoDiscount() && $item->getWeeeTaxApplied()) {
                    $item->setDiscountTaxCompensation($item->getDiscountTaxCompensation()
                    + $rowTaxBeforeDiscount - max(0, $rowTax));
                }
                break;
        }

        if (isset($rowTax, $baseRowTax)) {
            $item->setTaxAmount($item->getTaxAmount() + max(0, $rowTax));
            $item->setBaseTaxAmount($item->getBaseTaxAmount() + max(0, $baseRowTax));
            if (is_array($taxGroups)) {
                $taxGroups[$rateKey] = ['tax' => max(0, $rowTax), 'base_tax' => max(0, $baseRowTax)];
            }
        }

        $rowTotalInclTax = $item->getRowTotalInclTax();
        if (!isset($rowTotalInclTax) || $recalculateRowTotalInclTax) {
            if ($this->_config->priceIncludesTax($this->_store)) {
                $item->setRowTotalInclTax($subtotal);
                $item->setBaseRowTotalInclTax($baseSubtotal);
            } else {
                $item->setRowTotalInclTax(
                    $item->getRowTotalInclTax() + $rowTaxBeforeDiscount - $weeeRowTaxBeforeDiscount,
                );
                $item->setBaseRowTotalInclTax($item->getBaseRowTotalInclTax()
                + $baseRowTaxBeforeDiscount - $baseWeeeRowTaxBeforeDiscount);
            }
        }
        return $this;
    }

    /**
     * Calculate address total tax based on address subtotal
     */
    protected function _totalBaseCalculation(Mage_Sales_Model_Quote_Address $address, \Maho\DataObject $taxRateRequest): static
    {
        $items = $this->_getAddressItems($address);
        $store = $address->getQuote()->getStore();
        $taxGroups = [];
        $itemTaxGroups = [];
        $catalogPriceInclTax = $this->_config->priceIncludesTax($store);

        foreach ($items as $item) {
            if ($item->getParentItem()) {
                continue;
            }

            if ($item->getHasChildren() && $item->isChildrenCalculated()) {
                foreach ($item->getChildren() as $child) {
                    $this->_totalBaseProcessItemTax(
                        $child,
                        $taxRateRequest,
                        $taxGroups,
                        $itemTaxGroups,
                        $catalogPriceInclTax,
                    );
                }
                $this->_recalculateParent($item);
            } else {
                $this->_totalBaseProcessItemTax(
                    $item,
                    $taxRateRequest,
                    $taxGroups,
                    $itemTaxGroups,
                    $catalogPriceInclTax,
                );
            }
        }

        if ($address->getQuote()->getTaxesForItems()) {
            $itemTaxGroups += $address->getQuote()->getTaxesForItems();
        }
        $address->getQuote()->setTaxesForItems($itemTaxGroups);

        foreach ($taxGroups as $taxId => $data) {
            if ($catalogPriceInclTax) {
                $rate = (float) $taxId;
            } else {
                $rate = $data['applied_rates'][0]['percent'];
            }

            $totalTax = array_sum($data['tax']);
            $baseTotalTax = array_sum($data['base_tax']);
            $this->_addAmount($totalTax);
            $this->_addBaseAmount($baseTotalTax);
            $totalTaxRounded = $this->_calculator->round($totalTax);
            $baseTotalTaxRounded = $this->_calculator->round($baseTotalTax);
            $this->_saveAppliedTaxes($address, $data['applied_rates'], $totalTaxRounded, $baseTotalTaxRounded, $rate);
        }
        return $this;
    }

    /**
     * @param array<int|string, TotalTaxGroup> $taxGroups
     * @param array<int|string, list<CalculationStep>> $itemTaxGroups
     */
    protected function _totalBaseProcessItemTax(
        Mage_Sales_Model_Quote_Item_Abstract $item,
        \Maho\DataObject $taxRateRequest,
        array &$taxGroups,
        array &$itemTaxGroups,
        bool $catalogPriceInclTax,
    ): void {
        $taxRateRequest->setProductClassId($item->getProduct()->getTaxClassId());
        $rate = $this->_calculator->getRate($taxRateRequest);

        $item->setTaxAmount(0);
        $item->setBaseTaxAmount(0);
        $item->setHiddenTaxAmount(0);
        $item->setBaseHiddenTaxAmount(0);
        $item->setTaxPercent($rate);
        $item->setDiscountTaxCompensation(0);
        $rowTotalInclTax = $item->getRowTotalInclTax();
        $recalculateRowTotalInclTax = false;
        if (!isset($rowTotalInclTax)) {
            $item->setRowTotalInclTax($item->getTaxableAmount());
            $item->setBaseRowTotalInclTax($item->getBaseTaxableAmount());
            $recalculateRowTotalInclTax = true;
        }

        $appliedRates = $this->_calculator->getAppliedRates($taxRateRequest);
        if ($catalogPriceInclTax) {
            $taxGroups[(string) $rate]['applied_rates'] = $appliedRates;
            $taxGroups[(string) $rate]['incl_tax'] = $item->getIsPriceInclTax();
            $this->_aggregateTaxPerRate($item, $rate, $taxGroups);
        } else {
            //need to calculate each tax separately
            foreach ($appliedRates as $appliedTax) {
                $taxId = $appliedTax['id'];
                $taxRate = $appliedTax['percent'];
                $taxGroups[$taxId]['applied_rates'] = [$appliedTax];
                $taxGroups[$taxId]['incl_tax'] = $item->getIsPriceInclTax();
                $this->_aggregateTaxPerRate($item, $taxRate, $taxGroups, $taxId, $recalculateRowTotalInclTax);
            }

            //We need to calculate weeeAmountInclTax using multiple tax rate here
            //because the _calculateWeeeTax and _calculateRowWeeeTax only take one tax rate
            if ($this->_weeeHelper->isEnabled() && $this->_weeeHelper->isTaxable()) {
                $this->_calculateWeeeAmountInclTax($item, $appliedRates, false);
                $this->_calculateWeeeAmountInclTax($item, $appliedRates, true);
            }
        }
        if ($rate > 0 && $item->getId() !== null) {
            $itemTaxGroups[$item->getId()] = $appliedRates;
        }
    }

    /**
     * Aggregate row totals per tax rate in array
     *
     * @param array<int|string, TotalTaxGroup> $taxGroups
     */
    protected function _aggregateTaxPerRate(
        Mage_Sales_Model_Quote_Item_Abstract $item,
        float $rate,
        array &$taxGroups,
        ?string $taxId = null,
        bool $recalculateRowTotalInclTax = false,
    ): static {
        $inclTax = $item->getIsPriceInclTax();
        $rateKey = ($taxId == null) ? (string) $rate : $taxId;
        $owner = (string) spl_object_id($item);
        $plan = $this->taxPlans[$owner][$rateKey] ?? $this->planTaxPerRate($item, $rate);
        $round = fn(string $type): float => $this->roundedTotalBaseTax($type, $inclTax, $rateKey, $owner, $plan['taxes'][$type]);
        $subtotal = $plan['subtotal'];
        $baseSubtotal = $plan['baseSubtotal'];

        if (!isset($taxGroups[$rateKey]['totals'])) {
            $taxGroups[$rateKey]['totals'] = [];
            $taxGroups[$rateKey]['base_totals'] = [];
            $taxGroups[$rateKey]['weee_tax'] = [];
            $taxGroups[$rateKey]['base_weee_tax'] = [];
        }

        if (isset($plan['taxes']['weee'])) {
            $taxGroups[$rateKey]['weee_tax'][] = $round('weee');
            $taxGroups[$rateKey]['base_weee_tax'][] = $round('base_weee');
        } elseif ($plan['weeeAfterDiscount'] !== null) {
            $taxGroups[$rateKey]['weee_tax'][] = $plan['weeeAfterDiscount'][0];
            $taxGroups[$rateKey]['base_weee_tax'][] = $plan['weeeAfterDiscount'][1];
        }

        $rowTax = $round('regular');
        $baseRowTax = $round('base');
        $item->setTaxAmount($item->getTaxAmount() + max(0, $rowTax));
        $item->setBaseTaxAmount($item->getBaseTaxAmount() + max(0, $baseRowTax));
        $weeeRowTaxBeforeDiscount = $plan['weeeBeforeDiscount'];
        $baseWeeeRowTaxBeforeDiscount = $plan['baseWeeeBeforeDiscount'];
        if ($plan['beforeDiscount']) {
            $taxBeforeDiscountRounded = $rowTax;
            $baseTaxBeforeDiscountRounded = $baseRowTax;
        } else {
            $taxBeforeDiscountRounded = max(0, $rowTax + $round('hidden'));
            $baseTaxBeforeDiscountRounded = max(0, $baseRowTax + $round('hidden_base'));

            if (!$item->getNoDiscount() && $item->getWeeeTaxApplied()) {
                $item->setDiscountTaxCompensation($item->getDiscountTaxCompensation()
                + $taxBeforeDiscountRounded - max(0, $rowTax));
            }

            if ($inclTax && $plan['discount'] > 0) {
                $this->_hiddenTaxes[] = [
                    'rate_key' => $rateKey,
                    'qty' => 1,
                    'item' => $item,
                    'value' => $taxBeforeDiscountRounded - max(0, $rowTax),
                    'base_value' => $baseTaxBeforeDiscountRounded - max(0, $baseRowTax),
                    'incl_tax' => $inclTax,
                ];
            }
        }

        $rowTotalInclTax = $item->getRowTotalInclTax();
        if (!isset($rowTotalInclTax) || $recalculateRowTotalInclTax) {
            if ($this->_config->priceIncludesTax($this->_store)) {
                $item->setRowTotalInclTax($subtotal);
                $item->setBaseRowTotalInclTax($baseSubtotal);
            } else {
                $item->setRowTotalInclTax(
                    $item->getRowTotalInclTax() + $taxBeforeDiscountRounded - $weeeRowTaxBeforeDiscount,
                );
                $item->setBaseRowTotalInclTax(
                    $item->getBaseRowTotalInclTax()
                    + $baseTaxBeforeDiscountRounded
                    - $baseWeeeRowTaxBeforeDiscount,
                );
            }
        }

        $taxGroups[$rateKey]['totals'][] = max(0, $plan['taxSubtotal']);
        $taxGroups[$rateKey]['base_totals'][] = max(0, $plan['baseTaxSubtotal']);
        $taxGroups[$rateKey]['tax'][] = max(0, $rowTax);
        $taxGroups[$rateKey]['base_tax'][] = max(0, $baseRowTax);
        return $this;
    }

    /**
     * Compute the exact row taxes of $item for one rate, in the calculation sequence of the store.
     * The fixed product tax methods update the tax properties of the fees on $item, as in the calculation itself.
     *
     * @return TaxPlan
     */
    private function planTaxPerRate(Mage_Sales_Model_Quote_Item_Abstract $item, float $rate): array
    {
        $inclTax = $item->getIsPriceInclTax();
        $subtotal = (float) $item->getTaxableAmount();
        $baseSubtotal = (float) $item->getBaseTaxableAmount();
        $isWeeeEnabled = $this->_weeeHelper->isEnabled();
        $isWeeeTaxable = $this->_weeeHelper->isTaxable();
        $plan = [
            'beforeDiscount' => true, 'subtotal' => $subtotal, 'baseSubtotal' => $baseSubtotal,
            'taxSubtotal' => $subtotal, 'baseTaxSubtotal' => $baseSubtotal, 'discount' => 0.0,
            'weeeBeforeDiscount' => 0.0, 'baseWeeeBeforeDiscount' => 0.0,
            'weeeAfterDiscount' => null, 'taxes' => [],
        ];
        $rowTaxBeforeDiscount = $this->_calculator->calcTaxAmount($subtotal, $rate, $inclTax, false);
        $baseRowTaxBeforeDiscount = $this->_calculator->calcTaxAmount($baseSubtotal, $rate, $inclTax, false);

        $sequence = $this->_helper->getCalculationSequence($this->_store);
        if (in_array($sequence, [
            Mage_Tax_Model_Calculation::CALC_TAX_BEFORE_DISCOUNT_ON_EXCL,
            Mage_Tax_Model_Calculation::CALC_TAX_BEFORE_DISCOUNT_ON_INCL,
        ], true)) {
            if ($isWeeeEnabled && $isWeeeTaxable) {
                $plan['weeeBeforeDiscount'] = $this->_calculateRowWeeeTax(0, $item, $rate, false);
                $plan['baseWeeeBeforeDiscount'] = $this->_calculateRowWeeeTax(0, $item, $rate);
                $rowTaxBeforeDiscount += $plan['weeeBeforeDiscount'];
                $baseRowTaxBeforeDiscount += $plan['baseWeeeBeforeDiscount'];
                $plan['taxes']['weee'] = $plan['weeeBeforeDiscount'];
                $plan['taxes']['base_weee'] = $plan['baseWeeeBeforeDiscount'];
            }
            $plan['taxes']['regular'] = $rowTaxBeforeDiscount;
            $plan['taxes']['base'] = $baseRowTaxBeforeDiscount;
            return $plan;
        }

        if ($this->_helper->applyTaxOnOriginalPrice($this->_store)) {
            $discount = (float) $item->getOriginalDiscountAmount();
            $baseDiscount = (float) $item->getBaseOriginalDiscountAmount();
        } else {
            $discount = (float) $item->getDiscountAmount();
            $baseDiscount = (float) $item->getBaseDiscountAmount();
        }

        //We remove weee discount from discount if weee is not taxed
        if ($isWeeeEnabled && $this->_weeeHelper->includeInSubtotal()) {
            $discount = $discount - $item->getWeeeDiscount();
            $baseDiscount = $baseDiscount - $item->getBaseWeeeDiscount();
        }
        $plan['beforeDiscount'] = false;
        $plan['discount'] = $discount;
        $plan['taxSubtotal'] = max($subtotal - $discount, 0);
        $plan['baseTaxSubtotal'] = max($baseSubtotal - $baseDiscount, 0);

        $rowTax = $this->_calculator->calcTaxAmount($plan['taxSubtotal'], $rate, $inclTax, false);
        $baseRowTax = $this->_calculator->calcTaxAmount($plan['baseTaxSubtotal'], $rate, $inclTax, false);
        if ($isWeeeEnabled && $isWeeeTaxable) {
            $weeeTax = $this->_calculateRowWeeeTax($item->getWeeeDiscount(), $item, $rate, false);
            $baseWeeeTax = $this->_calculateRowWeeeTax($item->getBaseWeeeDiscount(), $item, $rate);
            $plan['weeeAfterDiscount'] = [$weeeTax, $baseWeeeTax];
            $rowTax += $weeeTax;
            $baseRowTax += $baseWeeeTax;
        }
        $plan['taxes']['regular'] = $rowTax;
        $plan['taxes']['base'] = $baseRowTax;

        if ($isWeeeTaxable) {
            $plan['weeeBeforeDiscount'] = $this->_calculateRowWeeeTax(0, $item, $rate, false);
            $plan['baseWeeeBeforeDiscount'] = $this->_calculateRowWeeeTax(0, $item, $rate);
            $rowTaxBeforeDiscount += $plan['weeeBeforeDiscount'];
            $baseRowTaxBeforeDiscount += $plan['baseWeeeBeforeDiscount'];
        }
        $plan['taxes']['hidden'] = $rowTaxBeforeDiscount - $rowTax;
        $plan['taxes']['hidden_base'] = $baseRowTaxBeforeDiscount - $baseRowTax;
        return $plan;
    }

    /**
     * Calculates the weeeAmountInclTax for display purpose
     *
     * @param list<CalculationStep> $appliedRates
     */
    protected function _calculateWeeeAmountInclTax(Mage_Sales_Model_Quote_Item_Abstract $item, array $appliedRates, bool $base = true): void
    {
        foreach ($this->_weeeHelper->getApplied($item) as $tax) {
            if ($base) {
                $weeeAmountInclTax = (float) ($tax['base_amount_incl_tax'] ?? 0);
                $weeeAmountExclTax = (float) ($tax['base_amount'] ?? 0);
                $weeeRowAmountInclTax = (float) ($tax['base_row_amount_incl_tax'] ?? 0);
                $weeeRowAmountExclTax = (float) ($tax['base_row_amount'] ?? 0);
            } else {
                $weeeAmountInclTax = (float) ($tax['amount_incl_tax'] ?? 0);
                $weeeAmountExclTax = (float) ($tax['amount'] ?? 0);
                $weeeRowAmountInclTax = (float) ($tax['row_amount_incl_tax'] ?? 0);
                $weeeRowAmountExclTax = (float) ($tax['row_amount'] ?? 0);
            }

            $weeeTax = [];
            $weeeRowTax = [];
            foreach ($appliedRates as $appliedRate) {
                $rate = $appliedRate['percent'];
                $weeeTax[] = $this->_getWeeeTax($rate, $item, 0, $weeeAmountInclTax, $weeeAmountExclTax);
                $weeeRowTax[] = $this->_getWeeeTax($rate, $item, 0, $weeeRowAmountInclTax, $weeeRowAmountExclTax);
            }

            //We want to update the tax calculated on Weee to the Item with out discount for display purpose
            $weeeAmountInclTax = array_sum($weeeTax) + $weeeAmountExclTax;
            $weeeRowAmountInclTax = array_sum($weeeRowTax) + $weeeRowAmountExclTax;
            $calculationMethod = $this->_config->getAlgorithm($this->_store);
            if ($calculationMethod == Mage_Tax_Model_Calculation::CALC_UNIT_BASE) {
                $weeeRowAmountInclTax = $this->_calculator->round($weeeAmountInclTax * $item->getQty());
            } else {
                $weeeAmountInclTax = $this->_calculator->round($weeeRowAmountInclTax / $item->getQty());
            }
            if ($base) {
                $this->_weeeHelper->setWeeeTaxesAppliedProperty(
                    $item,
                    $tax['title'],
                    'base_amount_incl_tax',
                    $weeeAmountInclTax,
                );
                $this->_weeeHelper->setWeeeTaxesAppliedProperty(
                    $item,
                    $tax['title'],
                    'base_row_amount_incl_tax',
                    $weeeRowAmountInclTax,
                );
            } else {
                $this->_weeeHelper->setWeeeTaxesAppliedProperty(
                    $item,
                    $tax['title'],
                    'amount_incl_tax',
                    $weeeAmountInclTax,
                );
                $this->_weeeHelper->setWeeeTaxesAppliedProperty(
                    $item,
                    $tax['title'],
                    'row_amount_incl_tax',
                    $weeeRowAmountInclTax,
                );
            }
        }
    }

    /**
     * Calculates the weee tax based on the customer tax rate and discount
     */
    protected function _calculateWeeeTax(float $discountAmount, Mage_Sales_Model_Quote_Item_Abstract $item, float $rate, bool $base = true): float
    {
        $totalWeeeAmountInclTax = 0;
        $totalWeeeAmountExclTax = 0;

        foreach ($this->_weeeHelper->getApplied($item) as $tax) {
            if ($base) {
                $weeeAmountInclTax = (float) ($tax['base_amount_incl_tax'] ?? 0);
                $weeeAmountExclTax = (float) ($tax['base_amount'] ?? 0);
            } else {
                $weeeAmountInclTax = (float) ($tax['amount_incl_tax'] ?? 0);
                $weeeAmountExclTax = (float) ($tax['amount'] ?? 0);
            }

            $weeeTaxWithOutDiscount = $this->_getWeeeTax($rate, $item, 0, $weeeAmountInclTax, $weeeAmountExclTax);

            //We want to update the tax calculated on Weee to the Item with out discount for display purpose
            $weeeAmountInclTax = $weeeTaxWithOutDiscount + $weeeAmountExclTax;
            if ($base) {
                $this->_weeeHelper->setWeeeTaxesAppliedProperty(
                    $item,
                    $tax['title'],
                    'base_amount_incl_tax',
                    $weeeAmountInclTax,
                );
            } else {
                $this->_weeeHelper->setWeeeTaxesAppliedProperty(
                    $item,
                    $tax['title'],
                    'amount_incl_tax',
                    $weeeAmountInclTax,
                );
            }

            $totalWeeeAmountInclTax += $weeeAmountInclTax;
            $totalWeeeAmountExclTax += $weeeAmountExclTax;
        }
        return $this->_getWeeeTax($rate, $item, $discountAmount, $totalWeeeAmountInclTax, $totalWeeeAmountExclTax);
    }

    /**
     * Calculates and updates the wee tax based on the customer tax rate and discount for Row
     */
    protected function _calculateRowWeeeTax(?float $discountAmount, Mage_Sales_Model_Quote_Item_Abstract $item, float $rate, bool $base = true): float
    {
        //We want to update the weee tax for the unit too. discount amount set on the item is by row
        $discountAmountByUnit = $discountAmount / ($item->getTotalQty() ?: 1);
        $this->_calculateWeeeTax($discountAmountByUnit, $item, $rate, $base);

        $totalWeeeAmountInclTax = 0;
        $totalWeeeAmountExclTax = 0;

        foreach ($this->_weeeHelper->getApplied($item) as $tax) {
            if ($base) {
                $weeeAmountInclTax = (float) ($tax['base_row_amount_incl_tax'] ?? 0);
                $weeeAmountExclTax = (float) ($tax['base_row_amount'] ?? 0);
            } else {
                $weeeAmountInclTax = (float) ($tax['row_amount_incl_tax'] ?? 0);
                $weeeAmountExclTax = (float) ($tax['row_amount'] ?? 0);
            }

            $weeeTaxWithOutDiscount = $this->_getWeeeTax($rate, $item, 0, $weeeAmountInclTax, $weeeAmountExclTax);

            //We want to update the tax calculated on Weee to the Item without discount.
            //We do not show the discount to the user.
            $weeeAmountIncludingTax = $weeeTaxWithOutDiscount + $weeeAmountExclTax;
            if ($base) {
                $this->_weeeHelper->setWeeeTaxesAppliedProperty(
                    $item,
                    $tax['title'],
                    'base_row_amount_incl_tax',
                    $weeeAmountIncludingTax,
                );
            } else {
                $this->_weeeHelper->setWeeeTaxesAppliedProperty(
                    $item,
                    $tax['title'],
                    'row_amount_incl_tax',
                    $weeeAmountIncludingTax,
                );
            }
            $totalWeeeAmountInclTax += $weeeAmountInclTax;
            $totalWeeeAmountExclTax += $weeeAmountExclTax;
        }
        return $this->_getWeeeTax($rate, $item, $discountAmount, $totalWeeeAmountInclTax, $totalWeeeAmountExclTax);
    }

    /**
     * Calculate the Weee tax based on the discount and rate
     */
    private function _getWeeeTax(float $rate, Mage_Sales_Model_Quote_Item_Abstract $item, float $discountAmount, float $weeeAmountIncludingTax, float $weeeAmountExclTax): float
    {
        $isWeeeTaxAlreadyIncluded = $this->_weeeHelper->isTaxIncluded($this->_store);

        $sameRateAsStore = $this->_helper->isCrossBorderTradeEnabled($this->_store)
                || ($rate == $this->_calculator->getStoreRateForItem($item));
        if ($sameRateAsStore && $isWeeeTaxAlreadyIncluded) {
            if (!$discountAmount || $discountAmount <= 0) {
                //We want to skip the re calculation and return the difference
                return max($weeeAmountIncludingTax - $weeeAmountExclTax, 0);
            }
            return $this->_calculator->calcTaxAmount($weeeAmountIncludingTax - $discountAmount, $rate, true, true);
        }
        $discountAmount = $discountAmount ?: 0;

        ///Regular case where weee does not have the tax and we want to calculate the tax
        return $this->_calculator->calcTaxAmount($weeeAmountExclTax - $discountAmount, $rate, false, true);
    }

    /**
     * Round price based on previous rounding operation delta
     *
     * @param ?bool $direction price including or excluding tax
     */
    #[\Deprecated(message: 'the total based calculation rounds the taxes of each rate as one group', since: '27.1')]
    protected function _deltaRound(float $price, string $rate, ?bool $direction, string $type = 'regular'): float
    {
        if ($price) {
            $rate = (string) $rate;
            $type = $type . $direction;
            // initialize the delta to a small number to avoid non-deterministic behavior with rounding of 0.5
            $delta = $this->_roundingDeltas[$type][$rate] ?? 0.000001;
            $price += $delta;
            $this->_roundingDeltas[$type][$rate] = $price - $this->_calculator->round($price);
            $price = $this->_calculator->round($price);
        }
        return $price;
    }

    /**
     * Recalculate parent item amounts base on children data
     */
    protected function _recalculateParent(Mage_Sales_Model_Quote_Item_Abstract $item): static
    {
        $rowTaxAmount = 0;
        $baseRowTaxAmount = 0;
        foreach ($item->getChildren() as $child) {
            $rowTaxAmount += $child->getTaxAmount();
            $baseRowTaxAmount += $child->getBaseTaxAmount();
        }
        $item->setTaxAmount($rowTaxAmount);
        $item->setBaseTaxAmount($baseRowTaxAmount);
        return $this;
    }

    /**
     * Collect applied tax rates information on address level
     *
     * @param list<CalculationStep|FixedTaxStep> $applied
     */
    protected function _saveAppliedTaxes(
        Mage_Sales_Model_Quote_Address $address,
        array $applied,
        float $amount,
        float $baseAmount,
        ?float $rate,
    ): void {
        $previouslyAppliedTaxes = $address->getAppliedTaxes();
        $process = count($previouslyAppliedTaxes);

        foreach ($applied as $row) {
            if ($row['percent'] == 0) {
                continue;
            }
            if (!isset($previouslyAppliedTaxes[$row['id']])) {
                $row['process'] = $process;
                $row['amount'] = 0;
                $row['base_amount'] = 0;
                $previouslyAppliedTaxes[$row['id']] = $row;
            }

            if (!is_null($row['percent'])) {
                $row['percent'] = $row['percent'] ?: 1;
                $rate = $rate ?: 1;

                $appliedAmount = $amount / $rate * $row['percent'];
                $baseAppliedAmount = $baseAmount / $rate * $row['percent'];
            } else {
                $appliedAmount = 0;
                $baseAppliedAmount = 0;
                foreach ($row['rates'] as $appliedRate) {
                    $appliedAmount += $appliedRate['amount'];
                    $baseAppliedAmount += $appliedRate['base_amount'];
                }
            }

            if ($appliedAmount || $previouslyAppliedTaxes[$row['id']]['amount']) {
                $previouslyAppliedTaxes[$row['id']]['amount'] += $appliedAmount;
                $previouslyAppliedTaxes[$row['id']]['base_amount'] += $baseAppliedAmount;
            } else {
                unset($previouslyAppliedTaxes[$row['id']]);
            }
        }
        $address->setAppliedTaxes($previouslyAppliedTaxes);
    }

    /**
     * Add tax totals information to address object
     */
    #[\Override]
    public function fetch(Mage_Sales_Model_Quote_Address $address): static
    {
        $applied = $address->getAppliedTaxes();
        $store = $address->getQuote()->getStore();
        $amount = $address->getTaxAmount();

        $items = $this->_getAddressItems($address);
        $discountTaxCompensation = 0;
        foreach ($items as $item) {
            $discountTaxCompensation += $item->getDiscountTaxCompensation();
        }
        $taxAmount = $amount + $discountTaxCompensation;
        /*
         * when weee discount is not included in extraTaxAmount, we need to add it to the total tax
         */
        if ($this->_weeeHelper->isEnabled()) {
            if (!$this->_weeeHelper->includeInSubtotal()) {
                $taxAmount += $address->getWeeeDiscount();
            }
        }

        $area = null;
        if ($this->_config->displayCartTaxWithGrandTotal($store) && $address->getGrandTotal()) {
            $area = 'taxes';
        }

        if (($amount != 0) || ($this->_config->displayCartZeroTax($store))) {
            $address->addTotal([
                'code' => $this->getCode(),
                'title' => Mage::helper('tax')->__('Tax'),
                'full_info' => $applied ?: [],
                'value' => $amount,
                'area' => $area,
            ]);
        }

        $store = $address->getQuote()->getStore();
        /**
         * Modify subtotal
         */
        if ($this->_config->displayCartSubtotalBoth($store) || $this->_config->displayCartSubtotalInclTax($store)) {
            if ($address->getSubtotalInclTax() > 0) {
                $subtotalInclTax = $address->getSubtotalInclTax();
            } else {
                $subtotalInclTax = $address->getSubtotal() + $taxAmount - $address->getShippingTaxAmount();
            }

            $address->addTotal([
                'code' => 'subtotal',
                'title' => Mage::helper('sales')->__('Subtotal'),
                'value' => $subtotalInclTax,
                'value_incl_tax' => $subtotalInclTax,
                'value_excl_tax' => $address->getSubtotal(),
            ]);
        }

        return $this;
    }

    /**
     * Process model configuration array.
     * This method can be used for changing totals collect sort order
     *
     * @param TotalConfig $config
     * @return TotalConfig
     */
    #[\Override]
    public function processConfigArray(array $config, Mage_Core_Model_Store $store): array
    {
        $calculationSequence = $this->_helper->getCalculationSequence($store);
        switch ($calculationSequence) {
            case Mage_Tax_Model_Calculation::CALC_TAX_BEFORE_DISCOUNT_ON_INCL:
                $config['before'][] = 'discount';
                break;
            default:
                $config['after'][] = 'discount';
                break;
        }
        return $config;
    }

    /**
     * Get Tax label
     */
    #[\Override]
    public function getLabel(): string
    {
        return Mage::helper('tax')->__('Tax');
    }
}
