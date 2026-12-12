<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tax
 */

declare(strict_types=1);

/**
 * @phpstan-type TotalBasePlan array{mode: 'excl'|'same'|'store', rate: float, qty: float, price: float, basePrice: float, subtotal: float, baseSubtotal: float, taxPrice: float, baseTaxPrice: float, taxSubtotal: float, baseTaxSubtotal: float, taxable: float, baseTaxable: float, taxes: array<string, array{float, float}>}
 */
class Mage_Tax_Model_Sales_Total_Quote_Subtotal extends Mage_Sales_Model_Quote_Address_Total_Abstract
{
    /**
     * Tax calculation model
     */
    protected ?Mage_Tax_Model_Calculation $_calculator = null;

    /**
     * Tax configuration object
     */
    protected ?Mage_Tax_Model_Config $_config = null;

    /**
     * Tax helper instance
     */
    protected ?Mage_Tax_Helper_Data $_helper = null;

    /**
     * Default value for subtotal that include taxes
     */
    protected float $_subtotalInclTax = 0;

    /**
     * Default value for base subtotal that include taxes
     */
    protected float $_baseSubtotalInclTax = 0;

    /**
     * Default value for subtotal
     */
    protected float $_subtotal = 0;

    /**
     * Default value for base subtotal
     */
    protected float $_baseSubtotal = 0;

    /**
     * Flag which is initialized when collect method is started and catalog prices include tax.
     * Is used for checking if store tax and customer tax requests are similar
     */
    protected bool $_areTaxRequestsSimilar = false;

    /**
     * Request which can be used for tax rate calculation
     */
    protected ?\Maho\DataObject $_storeTaxRequest = null;

    /**
     *  Quote store
     */
    protected ?Mage_Core_Model_Store $_store = null;

    /**
     * Rounding deltas for prices
     *
     * @var array<string, array<int|string, float>>
     * @deprecated since 27.1 Only _deltaRound() uses it.
     */
    protected array $_roundingDeltas = [];

    /** @var array<int, TotalBasePlan> */
    private array $totalBasePlans = [];

    /** @var array<string, array<int, float>> */
    private array $totalBaseTaxes = [];

    /**
     * Class constructor
     */
    public function __construct()
    {
        $this->setCode('tax_subtotal');
        $this->_helper = Mage::helper('tax');
        $this->_calculator = Mage::getSingleton('tax/calculation');
        $this->_config = Mage::getSingleton('tax/config');
    }

    /**
     * Calculate item price including/excluding tax, row total including/excluding tax
     * and subtotal including/excluding tax.
     * Determine discount price if needed
     */
    #[\Override]
    public function collect(Mage_Sales_Model_Quote_Address $address): static
    {
        $this->_store = $address->getQuote()->getStore();
        $this->_address = $address;

        $this->_subtotalInclTax = 0;
        $this->_baseSubtotalInclTax = 0;
        $this->_subtotal = 0;
        $this->_baseSubtotal = 0;
        $this->totalBasePlans = [];
        $this->totalBaseTaxes = [];
        $address->setRoundingDeltas([]);

        $address->setSubtotalInclTax(0);
        $address->setBaseSubtotalInclTax(0);
        $address->setTotalAmount('subtotal', 0);
        $address->setBaseTotalAmount('subtotal', 0);

        $items = $this->_getAddressItems($address);
        if (!$items) {
            return $this;
        }

        $addressRequest = $this->_getAddressTaxRequest($address);
        $storeRequest = $this->_getStoreTaxRequest($address);
        $this->_calculator->setCustomer($address->getQuote()->getCustomer());
        if ($this->_config->priceIncludesTax($this->_store)) {
            $classIds = [];
            foreach ($items as $item) {
                $classIds[] = $item->getProduct()->getTaxClassId();
                if ($item->getHasChildren()) {
                    foreach ($item->getChildren() as $child) {
                        $classIds[] = $child->getProduct()->getTaxClassId();
                    }
                }
            }
            $classIds = array_unique($classIds);
            $storeRequest->setProductClassId($classIds);
            $addressRequest->setProductClassId($classIds);
            if ($this->_helper->isCrossBorderTradeEnabled($this->_store)) {
                $this->_areTaxRequestsSimilar = true;
            } else {
                $this->_areTaxRequestsSimilar = $this->_calculator->compareRequests($storeRequest, $addressRequest);
            }
        }

        if ($this->_config->getAlgorithm($this->_store) === Mage_Tax_Model_Calculation::CALC_TOTAL_BASE) {
            $this->planTotalBase($address, $items, $addressRequest);
        }
        foreach ($items as $item) {
            if ($item->getParentItem()) {
                continue;
            }
            if ($item->getHasChildren() && $item->isChildrenCalculated()) {
                foreach ($item->getChildren() as $child) {
                    $this->_processItem($child, $addressRequest);
                }
                $this->_recalculateParent($item);
            } else {
                $this->_processItem($item, $addressRequest);
            }
            $this->_addSubtotalAmount($address, $item);
        }
        $this->totalBasePlans = [];
        $this->totalBaseTaxes = [];
        return $this;
    }

    /**
     * Calculate item price and row total with configured rounding level
     */
    protected function _processItem(Mage_Sales_Model_Quote_Item_Abstract $item, \Maho\DataObject $taxRequest): static
    {
        switch ($this->_config->getAlgorithm($this->_store)) {
            case Mage_Tax_Model_Calculation::CALC_UNIT_BASE:
                $this->_unitBaseCalculation($item, $taxRequest);
                break;
            case Mage_Tax_Model_Calculation::CALC_ROW_BASE:
                $this->_rowBaseCalculation($item, $taxRequest);
                break;
            case Mage_Tax_Model_Calculation::CALC_TOTAL_BASE:
                $this->_totalBaseCalculation($item, $taxRequest);
                break;
            default:
                break;
        }
        return $this;
    }

    /**
     * Calculate item price and row total including/excluding tax based on unit price rounding level
     */
    protected function _unitBaseCalculation(Mage_Sales_Model_Quote_Item_Abstract $item, \Maho\DataObject $request): static
    {
        $request->setProductClassId($item->getProduct()->getTaxClassId());
        $rate = $this->_calculator->getRate($request);
        $qty = $item->getTotalQty();

        $price = $this->_calculator->round($item->getCalculationPriceOriginal());
        $basePrice = $this->_calculator->round($item->getBaseCalculationPriceOriginal());
        $subtotal = $this->_calculator->round($item->getRowTotal());
        $baseSubtotal = $this->_calculator->round($item->getBaseRowTotal());

        // if we have a custom price, determine if tax should be based on the original price
        $taxOnOrigPrice = !$this->_helper->applyTaxOnCustomPrice($this->_store) && $item->hasCustomPrice();
        if ($taxOnOrigPrice) {
            $origPrice = $item->getOriginalPrice();
            $baseOrigPrice = $item->getBaseOriginalPrice();
        }

        $item->setTaxPercent($rate);
        if ($this->_config->priceIncludesTax($this->_store)) {
            if ($this->_sameRateAsStore($request)) {
                // determine which price to use when we calculate the tax
                if ($taxOnOrigPrice) {
                    $taxable        = $origPrice;
                    $baseTaxable    = $baseOrigPrice;
                } else {
                    $taxable        = $price;
                    $baseTaxable    = $basePrice;
                }
                $tax             = $this->_calculator->calcTaxAmount($taxable, $rate, true);
                $baseTax         = $this->_calculator->calcTaxAmount($baseTaxable, $rate, true);
                $taxPrice        = $price;
                $baseTaxPrice    = $basePrice;
                $taxSubtotal     = $subtotal;
                $baseTaxSubtotal = $baseSubtotal;
                $price = $price - $tax;
                $basePrice = $basePrice - $baseTax;
                $subtotal = $price * $qty;
                $baseSubtotal = $basePrice * $qty;
                $isPriceInclTax  = true;

                $item->setRowTax($tax * $qty);
                $item->setBaseRowTax($baseTax * $qty);
            } else {
                $storeRate       = $this->_calculator->getStoreRate($request, $this->_store);
                if ($taxOnOrigPrice) {
                    // the merchant already provided a customer's price that includes tax
                    $taxPrice     = $price;
                    $baseTaxPrice = $basePrice;
                    // determine which price to use when we calculate the tax
                    $taxable      = $this->_calculatePriceInclTax($origPrice, $storeRate, $rate);
                    $baseTaxable  = $this->_calculatePriceInclTax($baseOrigPrice, $storeRate, $rate);
                } else {
                    // determine the customer's price that includes tax
                    $taxPrice     = $this->_calculatePriceInclTax($price, $storeRate, $rate);
                    $baseTaxPrice = $this->_calculatePriceInclTax($basePrice, $storeRate, $rate);
                    // determine which price to use when we calculate the tax
                    $taxable      = $taxPrice;
                    $baseTaxable  = $baseTaxPrice;
                }
                // determine the customer's tax amount
                $tax             = $this->_calculator->calcTaxAmount($taxable, $rate, true, true);
                $baseTax         = $this->_calculator->calcTaxAmount($baseTaxable, $rate, true, true);
                // determine the customer's price without taxes
                $price = $taxPrice - $tax;
                $basePrice = $baseTaxPrice - $baseTax;
                // determine subtotal amounts
                $taxSubtotal = $taxPrice * $qty;
                $baseTaxSubtotal = $baseTaxPrice * $qty;
                $subtotal = $price * $qty;
                $baseSubtotal = $basePrice * $qty;
                $isPriceInclTax  = true;

                $item->setRowTax($tax * $qty);
                $item->setBaseRowTax($baseTax * $qty);
            }
        } else {
            // determine which price to use when we calculate the tax
            if ($taxOnOrigPrice) {
                $taxable = $origPrice;
                $baseTaxable = $baseOrigPrice;
            } else {
                $taxable = $price;
                $baseTaxable = $basePrice;
            }
            $appliedRates = $this->_calculator->getAppliedRates($request);
            $taxes = [];
            $baseTaxes = [];
            foreach ($appliedRates as $appliedRate) {
                $taxRate = $appliedRate['percent'];
                $taxes[] = $this->_calculator->calcTaxAmount($taxable, $taxRate, false);
                $baseTaxes[] = $this->_calculator->calcTaxAmount($baseTaxable, $taxRate, false);
            }
            $tax             = array_sum($taxes);
            $baseTax         = array_sum($baseTaxes);
            $taxPrice        = $price + $tax;
            $baseTaxPrice    = $basePrice + $baseTax;
            $taxSubtotal     = $taxPrice * $qty;
            $baseTaxSubtotal = $baseTaxPrice * $qty;
            $isPriceInclTax  = false;
        }

        if ($item->hasCustomPrice()) {
            /**
             * Initialize item original price before declaring custom price
             */
            $item->getOriginalPrice();
            $item->setCustomPrice($price);
            $item->setBaseCustomPrice($basePrice);
        }
        $item->setPrice($basePrice);
        $item->setBasePrice($basePrice);
        $item->setRowTotal($subtotal);
        $item->setBaseRowTotal($baseSubtotal);
        $item->setPriceInclTax($taxPrice);
        $item->setBasePriceInclTax($baseTaxPrice);
        $item->setRowTotalInclTax($taxSubtotal);
        $item->setBaseRowTotalInclTax($baseTaxSubtotal);
        $item->setTaxableAmount($taxable);
        $item->setBaseTaxableAmount($baseTaxable);
        $item->setIsPriceInclTax($isPriceInclTax);
        if ($this->_config->discountTax($this->_store)) {
            $item->setDiscountCalculationPrice($taxPrice);
            $item->setBaseDiscountCalculationPrice($baseTaxPrice);
        }
        return $this;
    }

    /**
     * Calculate item price and row total including/excluding tax based on row total price rounding level
     */
    protected function _rowBaseCalculation(Mage_Sales_Model_Quote_Item_Abstract $item, \Maho\DataObject $request): static
    {
        $request->setProductClassId($item->getProduct()->getTaxClassId());
        $rate = $this->_calculator->getRate($request);
        $qty = $item->getTotalQty();

        $price = $this->_calculator->round($item->getCalculationPriceOriginal());
        $basePrice = $this->_calculator->round($item->getBaseCalculationPriceOriginal());
        $subtotal = $taxSubtotal = $this->_calculator->round($item->getRowTotal());
        $baseSubtotal = $baseTaxSubtotal = $this->_calculator->round($item->getBaseRowTotal());

        // if we have a custom price, determine if tax should be based on the original price
        $taxOnOrigPrice = !$this->_helper->applyTaxOnCustomPrice($this->_store) && $item->hasCustomPrice();
        if ($taxOnOrigPrice) {
            $origSubtotal = $item->getOriginalPrice() * $qty;
            $baseOrigSubtotal = $item->getBaseOriginalPrice() * $qty;
        }

        $item->setTaxPercent($rate);
        if ($this->_config->priceIncludesTax($this->_store)) {
            if ($this->_sameRateAsStore($request)) {
                // determine which price to use when we calculate the tax
                if ($taxOnOrigPrice) {
                    $taxable        = $origSubtotal;
                    $baseTaxable    = $baseOrigSubtotal;
                } else {
                    $taxable        = $taxSubtotal;
                    $baseTaxable    = $baseTaxSubtotal;
                }
                $rowTax          = $this->_calculator->calcTaxAmount($taxable, $rate, true, true);
                $baseRowTax      = $this->_calculator->calcTaxAmount($baseTaxable, $rate, true, true);
                $taxPrice        = $price;
                $baseTaxPrice    = $basePrice;
                $taxSubtotal     = $subtotal;
                $baseTaxSubtotal = $baseSubtotal;
                $subtotal = $this->_calculator->round($subtotal - $rowTax);
                $baseSubtotal = $this->_calculator->round($baseSubtotal - $baseRowTax);
                $price = $this->_calculator->round($subtotal / $qty);
                $basePrice = $this->_calculator->round($baseSubtotal / $qty);
                $isPriceInclTax  = true;

                $item->setRowTax($rowTax);
                $item->setBaseRowTax($baseRowTax);
            } else {
                $storeRate       = $this->_calculator->getStoreRate($request, $this->_store);
                if ($taxOnOrigPrice) {
                    // the merchant already provided a customer's price that includes tax
                    $taxPrice     = $price;
                    $baseTaxPrice = $basePrice;
                    // determine which price to use when we calculate the tax
                    $taxable      = $this->_calculatePriceInclTax($item->getOriginalPrice(), $storeRate, $rate);
                    $baseTaxable  = $this->_calculatePriceInclTax($item->getBaseOriginalPrice(), $storeRate, $rate);
                } else {
                    // determine the customer's price that includes tax
                    $taxPrice     = $this->_calculatePriceInclTax($price, $storeRate, $rate);
                    $baseTaxPrice = $this->_calculatePriceInclTax($basePrice, $storeRate, $rate);
                    // determine which price to use when we calculate the tax
                    $taxable      = $taxPrice;
                    $baseTaxable  = $baseTaxPrice;
                }
                // determine the customer's tax amount
                $tax             = $this->_calculator->calcTaxAmount($taxable, $rate, true, true);
                $baseTax         = $this->_calculator->calcTaxAmount($baseTaxable, $rate, true, true);
                // determine the customer's price without taxes
                $price = $taxPrice - $tax;
                $basePrice = $baseTaxPrice - $baseTax;
                // determine subtotal amounts
                $taxable        *= $qty;
                $baseTaxable    *= $qty;
                $taxSubtotal     = $taxPrice * $qty;
                $baseTaxSubtotal = $baseTaxPrice * $qty;
                $rowTax          = $this->_calculator->calcTaxAmount($taxable, $rate, true, true);
                $baseRowTax      = $this->_calculator->calcTaxAmount($baseTaxable, $rate, true, true);
                $subtotal        = $taxSubtotal - $rowTax;
                $baseSubtotal    = $baseTaxSubtotal - $baseRowTax;
                $isPriceInclTax  = true;

                $item->setRowTax($rowTax);
                $item->setBaseRowTax($baseRowTax);
            }
        } else {
            // determine which price to use when we calculate the tax
            if ($taxOnOrigPrice) {
                $taxable = $origSubtotal;
                $baseTaxable = $baseOrigSubtotal;
            } else {
                $taxable = $subtotal;
                $baseTaxable = $baseSubtotal;
            }

            $appliedRates = $this->_calculator->getAppliedRates($request);
            $rowTaxes = [];
            $baseRowTaxes = [];
            foreach ($appliedRates as $appliedRate) {
                $taxRate = $appliedRate['percent'];
                $rowTaxes[] = $this->_calculator->calcTaxAmount($taxable, $taxRate, false, true);
                $baseRowTaxes[] = $this->_calculator->calcTaxAmount($baseTaxable, $taxRate, false, true);
            }
            $rowTax          = array_sum($rowTaxes);
            $baseRowTax      = array_sum($baseRowTaxes);
            $taxSubtotal     = $subtotal + $rowTax;
            $baseTaxSubtotal = $baseSubtotal + $baseRowTax;
            $taxPrice        = $this->_calculator->round($taxSubtotal / $qty);
            $baseTaxPrice    = $this->_calculator->round($baseTaxSubtotal / $qty);
            $isPriceInclTax  = false;
        }

        if ($item->hasCustomPrice()) {
            /**
             * Initialize item original price before declaring custom price
             */
            $item->getOriginalPrice();
            $item->setCustomPrice($price);
            $item->setBaseCustomPrice($basePrice);
        }
        $item->setPrice($basePrice);
        $item->setBasePrice($basePrice);
        $item->setRowTotal($subtotal);
        $item->setBaseRowTotal($baseSubtotal);
        $item->setPriceInclTax($taxPrice);
        $item->setBasePriceInclTax($baseTaxPrice);
        $item->setRowTotalInclTax($taxSubtotal);
        $item->setBaseRowTotalInclTax($baseTaxSubtotal);
        $item->setTaxableAmount($taxable);
        $item->setBaseTaxableAmount($baseTaxable);
        $item->setIsPriceInclTax($isPriceInclTax);
        if ($this->_config->discountTax($this->_store)) {
            $item->setDiscountCalculationPrice($taxSubtotal / $qty);
            $item->setBaseDiscountCalculationPrice($baseTaxSubtotal / $qty);
        } elseif ($isPriceInclTax) {
            $item->setDiscountCalculationPrice($subtotal / $qty);
            $item->setBaseDiscountCalculationPrice($baseSubtotal / $qty);
        }

        return $this;
    }

    /**
     * Calculate item price and row total including/excluding tax based on total price rounding level
     */
    protected function _totalBaseCalculation(Mage_Sales_Model_Quote_Item_Abstract $item, \Maho\DataObject $request): static
    {
        $calc = $this->_calculator;
        $id = spl_object_id($item);
        $plan = $this->totalBasePlans[$id] ?? $this->planTotalBaseCalculation($item, $request);
        $qty = $plan['qty'];
        $rowTax = 0.0;
        $baseRowTax = 0.0;
        foreach ($plan['taxes'] as $group => [$tax, $baseTax]) {
            $rowTax += $this->totalBaseTaxes['regular' . $group][$id] ?? $calc->round($tax);
            $baseRowTax += $this->totalBaseTaxes['base' . $group][$id] ?? $calc->round($baseTax);
        }

        ['price' => $price, 'basePrice' => $basePrice, 'taxPrice' => $taxPrice, 'baseTaxPrice' => $baseTaxPrice] = $plan;
        ['taxSubtotal' => $taxSubtotal, 'baseTaxSubtotal' => $baseTaxSubtotal] = $plan;
        $isPriceInclTax = $plan['mode'] !== 'excl';
        if ($plan['mode'] === 'same') {
            $subtotal = $plan['subtotal'] - $rowTax;
            $baseSubtotal = $plan['baseSubtotal'] - $baseRowTax;
            $price = $calc->round($subtotal / $qty);
            $basePrice = $calc->round($baseSubtotal / $qty);
        } elseif ($plan['mode'] === 'store') {
            $subtotal = $taxSubtotal - $rowTax;
            $baseSubtotal = $baseTaxSubtotal - $baseRowTax;
        } else {
            $subtotal = $plan['subtotal'];
            $baseSubtotal = $plan['baseSubtotal'];
            $taxSubtotal = $subtotal + $rowTax;
            $baseTaxSubtotal = $baseSubtotal + $baseRowTax;
            $taxPrice = $calc->round($taxSubtotal / $qty);
            $baseTaxPrice = $calc->round($baseTaxSubtotal / $qty);
        }
        if ($isPriceInclTax) {
            $item->setRowTax($rowTax);
            $item->setBaseRowTax($baseRowTax);
        }

        $item->setTaxPercent($plan['rate']);
        if ($item->hasCustomPrice()) {
            /**
             * Initialize item original price before declaring custom price
             */
            $item->getOriginalPrice();
            $item->setCustomPrice($price);
            $item->setBaseCustomPrice($basePrice);
        } else {
            $item->setConvertedPrice($price);
        }
        $item->setPrice($basePrice);
        $item->setBasePrice($basePrice);
        $item->setRowTotal($subtotal);
        $item->setBaseRowTotal($baseSubtotal);
        $item->setPriceInclTax($taxPrice);
        $item->setBasePriceInclTax($baseTaxPrice);
        $item->setRowTotalInclTax($taxSubtotal);
        $item->setBaseRowTotalInclTax($baseTaxSubtotal);
        $item->setTaxableAmount($plan['taxable']);
        $item->setBaseTaxableAmount($plan['baseTaxable']);
        $item->setIsPriceInclTax($isPriceInclTax);
        if ($this->_config->discountTax($this->_store)) {
            $item->setDiscountCalculationPrice($taxSubtotal / $qty);
            $item->setBaseDiscountCalculationPrice($baseTaxSubtotal / $qty);
        } elseif ($isPriceInclTax) {
            $item->setDiscountCalculationPrice($subtotal / $qty);
            $item->setBaseDiscountCalculationPrice($baseSubtotal / $qty);
        }
        return $this;
    }

    /**
     * Compute the prices and the exact row taxes of $item for the total based calculation, with no change to $item.
     * The taxes are by group: "1" and the rate for prices that include tax, "" and the rate ID for the others.
     *
     * @return TotalBasePlan
     */
    private function planTotalBaseCalculation(Mage_Sales_Model_Quote_Item_Abstract $item, \Maho\DataObject $request): array
    {
        $calc = $this->_calculator;
        $request->setProductClassId($item->getProduct()->getTaxClassId());
        $rate = $calc->getRate($request);
        $rateKey = (string) $rate;
        $qty = $item->getTotalQty();

        $price = $calc->round($item->getCalculationPriceOriginal());
        $basePrice = $calc->round($item->getBaseCalculationPriceOriginal());
        $subtotal = $calc->round($item->getRowTotal());
        $baseSubtotal = $calc->round($item->getBaseRowTotal());

        // if we have a custom price, determine if tax should be based on the original price
        $taxOnOrigPrice = !$this->_helper->applyTaxOnCustomPrice($this->_store) && $item->hasCustomPrice();
        $taxable = $taxOnOrigPrice ? $item->getOriginalPrice() * $qty : $subtotal;
        $baseTaxable = $taxOnOrigPrice ? $item->getBaseOriginalPrice() * $qty : $baseSubtotal;
        $plan = [
            'mode' => 'excl', 'rate' => $rate, 'qty' => $qty, 'price' => $price, 'basePrice' => $basePrice,
            'subtotal' => $subtotal, 'baseSubtotal' => $baseSubtotal, 'taxPrice' => $price, 'baseTaxPrice' => $basePrice,
            'taxSubtotal' => $subtotal, 'baseTaxSubtotal' => $baseSubtotal, 'taxable' => $taxable, 'baseTaxable' => $baseTaxable,
            'taxes' => [],
        ];

        if (!$this->_config->priceIncludesTax($this->_store)) {
            foreach ($this->_calculator->getAppliedRates($request) as $appliedRate) {
                $plan['taxes']['|' . $appliedRate['id']] = [
                    $calc->calcTaxAmount($taxable, $appliedRate['percent'], false, false),
                    $calc->calcTaxAmount($baseTaxable, $appliedRate['percent'], false, false),
                ];
            }
            return $plan;
        }

        if ($this->_sameRateAsStore($request)) {
            $plan['mode'] = 'same';
        } else {
            $plan['mode'] = 'store';
            $storeRate = $calc->getStoreRate($request, $this->_store);
            if ($taxOnOrigPrice) {
                // the merchant already provided a customer's price that includes tax
                $taxPrice = $price;
                $baseTaxPrice = $basePrice;
                $taxable = $this->_calculatePriceInclTax($item->getOriginalPrice(), $storeRate, $rate);
                $baseTaxable = $this->_calculatePriceInclTax($item->getBaseOriginalPrice(), $storeRate, $rate);
            } else {
                // determine the customer's price that includes tax
                $taxPrice = $this->_calculatePriceInclTax($price, $storeRate, $rate);
                $baseTaxPrice = $this->_calculatePriceInclTax($basePrice, $storeRate, $rate);
                $taxable = $taxPrice;
                $baseTaxable = $baseTaxPrice;
            }
            // determine the customer's price without taxes, from the tax amount based on the taxable price
            $plan['price'] = $taxPrice - $calc->calcTaxAmount($taxable, $rate, true, true);
            $plan['basePrice'] = $baseTaxPrice - $calc->calcTaxAmount($baseTaxable, $rate, true, true);
            $taxable *= $qty;
            $baseTaxable *= $qty;
            $plan = [
                'taxPrice' => $taxPrice, 'baseTaxPrice' => $baseTaxPrice, 'taxSubtotal' => $taxPrice * $qty,
                'baseTaxSubtotal' => $baseTaxPrice * $qty, 'taxable' => $taxable, 'baseTaxable' => $baseTaxable,
            ] + $plan;
        }
        $plan['taxes']['1|' . $rateKey] = [
            $calc->calcTaxAmount($taxable, $rate, true, false),
            $calc->calcTaxAmount($baseTaxable, $rate, true, false),
        ];
        return $plan;
    }

    /**
     * Plan the total based calculation of all the items, and round the exact row taxes of each rate as one group.
     * Store the exact sum minus the rounded sum of each group on the address, for the shipping tax.
     *
     * @param Mage_Sales_Model_Quote_Item[] $items
     */
    private function planTotalBase(Mage_Sales_Model_Quote_Address $address, array $items, \Maho\DataObject $request): void
    {
        $exact = [];
        foreach ($items as $item) {
            if ($item->getParentItem()) {
                continue;
            }
            $targets = $item->getHasChildren() && $item->isChildrenCalculated() ? $item->getChildren() : [$item];
            foreach ($targets as $target) {
                $id = spl_object_id($target);
                $this->totalBasePlans[$id] = $this->planTotalBaseCalculation($target, $request);
                foreach ($this->totalBasePlans[$id]['taxes'] as $group => [$tax, $baseTax]) {
                    $exact['regular' . $group][$id] = $tax;
                    $exact['base' . $group][$id] = $baseTax;
                }
            }
        }

        $this->totalBaseTaxes = $this->_helper->roundTaxGroups($exact, $this->_store->getPricePrecision());
        $remainders = [];
        foreach ($exact as $group => $amounts) {
            [$type, $rateKey] = explode('|', $group, 2);
            $remainders[$type][$rateKey] = array_sum($amounts) - array_sum($this->totalBaseTaxes[$group]);
        }
        $address->setRoundingDeltas($remainders);
    }

    /**
     * Given a store price that includes tax at the store rate, this function will back out the store's tax, and add in
     * the customer's tax.  Returns this new price which is the customer's price including tax.
     */
    protected function _calculatePriceInclTax(float $storePriceInclTax, float $storeRate, float $customerRate): float
    {
        $storeTax = $this->_calculator->calcTaxAmount($storePriceInclTax, $storeRate, true, false);
        $priceExclTax = $storePriceInclTax - $storeTax;
        $customerTax = $this->_calculator->calcTaxAmount($priceExclTax, $customerRate, false, false);
        return $this->_calculator->round($priceExclTax + $customerTax);
    }

    /**
     * Checks whether request for an item has same rate as store one
     * Used only after collect() started, as far as uses optimized $_areTaxRequestsSimilar property
     * Used only in case of prices including tax
     */
    protected function _sameRateAsStore(\Maho\DataObject $request): bool
    {
        // Maybe we know that all requests for currently collected items have same rates
        if ($this->_areTaxRequestsSimilar) {
            return true;
        }

        // Check current request individually
        $rate = $this->_calculator->getRate($request);
        $storeRate = $this->_calculator->getStoreRate($request, $this->_store);
        return $rate == $storeRate;
    }

    /**
     * Round price based on previous rounding operation delta
     *
     * $rateKey is the tax rate as a string, or the ID of the applied rates.
     */
    #[\Deprecated(message: 'the total based calculation rounds the taxes of each rate as one group', since: '27.1')]
    protected function _deltaRound(float $price, string $rateKey, bool $direction, string $type = 'regular'): float
    {
        if ($price) {
            $type = $type . $direction;
            // initialize the delta to a small number to avoid non-deterministic behavior with rounding of 0.5
            $delta = $this->_roundingDeltas[$type][$rateKey] ?? 0.000001;
            $price += $delta;
            $this->_roundingDeltas[$type][$rateKey] = $price - $this->_calculator->round($price);
            $price = $this->_calculator->round($price);
        }
        return $price;
    }

    /**
     * Recalculate row information for item based on children calculation
     */
    protected function _recalculateParent(Mage_Sales_Model_Quote_Item_Abstract $item): static
    {
        $rowTotal = 0;
        $baseRowTotal = 0;
        $rowTotalInclTax = 0;
        $baseRowTotalInclTax = 0;
        $rowTax = 0;
        $baseRowTax = 0;
        $store = $item->getStore();
        $qty = $item->getQty();

        foreach ($item->getChildren() as $child) {
            $rowTotal += $child->getRowTotal();
            $baseRowTotal += $child->getBaseRowTotal();
            $rowTotalInclTax += $child->getRowTotalInclTax();
            $baseRowTotalInclTax += $child->getBaseRowTotalInclTax();
            $rowTax += $child->getRowTax();
            $baseRowTax += $child->getBaseRowTax();
        }

        $item->setConvertedPrice($store->roundPrice($rowTotal) / $qty);
        $item->setPrice($store->roundPrice($baseRowTotal) / $qty);
        $item->setRowTotal($rowTotal);
        $item->setBaseRowTotal($baseRowTotal);
        $item->setPriceInclTax($store->roundPrice($rowTotalInclTax) / $qty);
        $item->setBasePriceInclTax($store->roundPrice($baseRowTotalInclTax) / $qty);
        $item->setRowTotalInclTax($rowTotalInclTax);
        $item->setBaseRowTotalInclTax($baseRowTotalInclTax);
        $item->setRowTax($rowTax);
        $item->setBaseRowTax($baseRowTax);
        return $this;
    }

    /**
     * Get request for fetching store tax rate
     */
    protected function _getStoreTaxRequest(Mage_Sales_Model_Quote_Address $address): \Maho\DataObject
    {
        $this->_storeTaxRequest ??= $this->_calculator->getRateOriginRequest($address->getQuote()->getStore());
        return $this->_storeTaxRequest;
    }

    /**
     * Get request for fetching address tax rate
     */
    protected function _getAddressTaxRequest(Mage_Sales_Model_Quote_Address $address): \Maho\DataObject
    {
        return $this->_calculator->getRateRequest(
            $address,
            $address->getQuote()->getBillingAddress(),
            $address->getQuote()->getCustomerTaxClassId(),
            $address->getQuote()->getStore(),
        );
    }

    /**
     * Add row total item amount to subtotal
     */
    protected function _addSubtotalAmount(Mage_Sales_Model_Quote_Address $address, Mage_Sales_Model_Quote_Item_Abstract $item): static
    {
        if ($this->_config->priceIncludesTax($this->_store)) {
            $subTotal = $item->getRowTotalInclTax() - $item->getRowTax();
            $baseSubTotal = $item->getBaseRowTotalInclTax() - $item->getBaseRowTax();
            $address->setTotalAmount('subtotal', $address->getTotalAmount('subtotal') + $subTotal);
            $address->setBaseTotalAmount('subtotal', $address->getBaseTotalAmount('subtotal') + $baseSubTotal);
        } else {
            $address->setTotalAmount(
                'subtotal',
                $address->getTotalAmount('subtotal') + $item->getRowTotal(),
            );
            $address->setBaseTotalAmount(
                'subtotal',
                $address->getBaseTotalAmount('subtotal') + $item->getBaseRowTotal(),
            );
        }
        $address->setSubtotalInclTax($address->getSubtotalInclTax() + $item->getRowTotalInclTax());
        $address->setBaseSubtotalInclTax($address->getBaseSubtotalInclTax() + $item->getBaseRowTotalInclTax());
        return $this;
    }
}
