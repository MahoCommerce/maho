<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Weee
 */

class Mage_Weee_Helper_Data extends Mage_Core_Helper_Abstract
{
    /**
     * Config Path for FPT
     */
    public const XML_PATH_FPT_ENABLED = 'tax/weee/enable';

    /**
     *'FPT Tax Configuration' for TAXED
     */
    public const TAXED = '1';

    /**
     *'FPT Tax Configuration' for LOADED_AND_DISPLAY_WITH_TAX
     */
    public const LOADED_AND_DISPLAY_WITH_TAX = '2';

    #[\Override]
    protected $_moduleName = 'Mage_Weee';

    /**
     * Current store, in the case of backend order, it could be different from admin store
     *
     * @var Mage_Core_Model_Store
     */
    protected $_store;

    /**
     * @var array
     */
    protected $_storeDisplayConfig   = [];

    /**
     * Get weee amount display type on product view page
     *
     * @param   bool|int|Mage_Core_Model_Store|null|string $store
     * @return  int
     */
    public function getPriceDisplayType($store = null)
    {
        return Mage::getStoreConfig('tax/weee/display', $store);
    }

    /**
     * Get weee amount display type on product list page
     *
     * @param   bool|int|Mage_Core_Model_Store|null|string $store
     * @return  int
     */
    public function getListPriceDisplayType($store = null)
    {
        return Mage::getStoreConfig('tax/weee/display_list', $store);
    }

    /**
     * Get weee amount display type in sales modules
     *
     * @param   bool|int|Mage_Core_Model_Store|null|string $store
     * @return  int
     */
    public function getSalesPriceDisplayType($store = null)
    {
        return Mage::getStoreConfig('tax/weee/display_sales', $store);
    }

    /**
     * Get weee amount display type in email templates
     *
     * @param   bool|int|Mage_Core_Model_Store|null|string $store
     * @return  int
     */
    public function getEmailPriceDisplayType($store = null)
    {
        return Mage::getStoreConfig('tax/weee/display_email', $store);
    }

    /**
     * Check if weee tax amount should be discounted
     *
     * @param   bool|int|Mage_Core_Model_Store|null|string $store
     * @return  bool
     */
    public function isDiscounted($store = null)
    {
        return Mage::getStoreConfigFlag('tax/weee/discount', $store);
    }

    /**
     * Check if weee tax amount should be taxable
     *
     * @param   bool|int|Mage_Core_Model_Store|null|string $store
     * @return  bool
     */
    public function isTaxable($store = null)
    {
        return Mage::getStoreConfig('tax/weee/apply_vat', $store) == self::TAXED
            || Mage::getStoreConfig('tax/weee/apply_vat', $store) == self::LOADED_AND_DISPLAY_WITH_TAX;
    }

    /**
     * Returns true if default store tax is already applied to the FPT(weee)
     *
     * @param bool|int|Mage_Core_Model_Store|null|string $store
     * @return bool
     */
    public function isTaxIncluded($store = null)
    {
        return Mage::getStoreConfig('tax/weee/apply_vat', $store) == self::LOADED_AND_DISPLAY_WITH_TAX;
    }

    /**
     * Get Weee Tax Configuration Type
     *
     * @param   bool|int|Mage_Core_Model_Store|null|string $store
     * @return  int
     */
    public function getTaxType($store = null)
    {
        return Mage::getStoreConfig('tax/weee/apply_vat', $store);
    }

    /**
     * Check if weee tax amount should be included to subtotal
     *
     * @param   bool|int|Mage_Core_Model_Store|null|string $store
     * @return  bool
     */
    public function includeInSubtotal($store = null)
    {
        return Mage::getStoreConfigFlag('tax/weee/include_in_subtotal', $store);
    }

    /**
     * Get weee tax amount for product based on shipping and billing addresses, website and tax settings
     *
     * @param   Mage_Catalog_Model_Product $product
     * @param   null|Mage_Customer_Model_Address_Abstract $shipping
     * @param   null|Mage_Customer_Model_Address_Abstract $billing
     * @param   mixed $website
     * @param   bool $calculateTaxes
     * @return  float
     */
    public function getAmount($product, $shipping = null, $billing = null, $website = null, $calculateTaxes = false)
    {
        if ($this->isEnabled()) {
            return Mage::getSingleton('weee/tax')
                ->getWeeeAmount($product, $shipping, $billing, $website, $calculateTaxes);
        }
        return 0;
    }

    /**
     * Returns display type for price accordingly to current zone
     *
     * @param mixed                      $product
     * @param array|int|null             $compareTo
     * @param string                     $zone
     * @param Mage_Core_Model_Store      $store
     * @return bool|int
     */
    public function typeOfDisplay($product, $compareTo = null, $zone = null, $store = null)
    {
        if (!$this->isEnabled($store)) {
            return false;
        }
        switch ($zone) {
            case 'product_view':
                $type = $this->getPriceDisplayType($store);
                break;
            case 'product_list':
                $type = $this->getListPriceDisplayType($store);
                break;
            case 'sales':
                $type = $this->getSalesPriceDisplayType($store);
                break;
            case 'email':
                $type = $this->getEmailPriceDisplayType($store);
                break;
            default:
                if (Mage::registry('current_product')) {
                    $type = $this->getPriceDisplayType($store);
                } else {
                    $type = $this->getListPriceDisplayType($store);
                }
                break;
        }

        if (is_null($compareTo)) {
            return $type;
        }
        if (is_array($compareTo)) {
            return in_array($type, $compareTo);
        }
        return $type == $compareTo;
    }

    /**
     * Proxy for Mage_Weee_Model_Tax::getProductWeeeAttributes()
     *
     * @param Mage_Catalog_Model_Product $product
     * @param null|false|\Maho\DataObject $shipping
     * @param null|false|\Maho\DataObject $billing
     * @param int|Mage_Core_Model_Website|null|string|true $website
     * @param bool                       $calculateTaxes
     * @return array
     */
    public function getProductWeeeAttributes(
        $product,
        $shipping = null,
        $billing = null,
        $website = null,
        $calculateTaxes = false,
    ) {
        return Mage::getSingleton('weee/tax')
            ->getProductWeeeAttributes($product, $shipping, $billing, $website, $calculateTaxes);
    }

    /**
     * Returns applied weee taxes
     *
     * @param Mage_Sales_Model_Quote_Item_Abstract|\Maho\DataObject $item
     * @return array
     */
    public function getApplied($item)
    {
        if ($item instanceof Mage_Sales_Model_Quote_Item_Abstract) {
            if ($item->getHasChildren() && $item->isChildrenCalculated()) {
                $result = [];
                foreach ($item->getChildren() as $child) {
                    $childData = $this->getApplied($child);
                    if (is_array($childData)) {
                        $result = array_merge($result, $childData);
                    }
                }
                return $result;
            }
        }

        return $this->getAppliedToItem($item);
    }

    /**
     * @return array<array-key, array<string, mixed>>
     */
    public function getAppliedToItem(\Maho\DataObject $item): array
    {
        $data = $item->getWeeeTaxApplied();
        if (empty($data)) {
            return [];
        }
        $applied = Mage::helper('core/string')->unserialize($data);
        return is_array($applied) ? $applied : [];
    }

    /**
     * Sets applied weee taxes
     *
     * @param Mage_Sales_Model_Quote_Item_Abstract $item
     * @param array                                $value
     * @return $this
     */
    public function setApplied($item, $value)
    {
        $item->setWeeeTaxApplied(Mage::helper('core')->jsonEncode($value));
        return $this;
    }

    /**
     * @param array<array-key, array<string, mixed>> $applied
     * @return array<array-key, array<string, mixed>>
     */
    public function allocateTaxDiscounts(
        array $applied,
        float $discount,
        float $baseDiscount,
        ?Mage_Core_Model_Store $store = null,
    ): array {
        $store ??= Mage::app()->getStore();
        foreach ([
            ['weee_discount', 'row_amount', 'total_weee_discount', $discount],
            ['base_weee_discount', 'base_row_amount', 'total_base_weee_discount', $baseDiscount],
        ] as [$discountKey, $amountKey, $totalKey, $total]) {
            $weights = array_map(static fn(array $tax): float => max(0.0, (float) ($tax[$discountKey] ?? 0)), $applied);
            if (!array_sum($weights)) {
                $weights = array_map(static fn(array $tax): float => max(0.0, (float) ($tax[$amountKey] ?? 0)), $applied);
            }
            $total = $store->roundPrice($total);
            foreach ($this->allocateByWeight($weights, $total, $store) as $key => $share) {
                $applied[$key][$discountKey] = $share;
                $applied[$key][$totalKey] = $total;
                $applied[$key]['weee_discount_allocated'] = true;
            }
        }
        return $applied;
    }

    /**
     * Split $amount over the keys of $weights. Round each running total with $store, and give the rest to the last key.
     *
     * @param array<array-key, float> $weights
     * @return array<array-key, float>
     */
    public function allocateByWeight(array $weights, float $amount, ?Mage_Core_Model_Store $store): array
    {
        $weight = array_sum($weights);
        $last = array_key_last($weights);
        $seen = 0.0;
        $previous = 0.0;
        foreach ($weights as $index => &$share) {
            $seen += $share;
            $cumulative = $index === $last ? $amount : ($weight ? $amount * $seen / $weight : 0.0);
            if ($store && $index !== $last) {
                $cumulative = $store->roundPrice($cumulative);
            }
            $share = $store?->roundPrice($cumulative - $previous) ?? ($cumulative - $previous);
            $previous = $cumulative;
        }
        unset($share);
        return $weights;
    }

    /**
     * Older documents repeat the row discount under each fee title. Split that discount over the titles.
     * Return null when the fees do not repeat one discount.
     *
     * @param array<array-key, array<string, mixed>> $applied
     * @return ?array<array-key, array<string, mixed>>
     */
    public function recoverRepeatedRowDiscount(array $applied, Mage_Core_Model_Store $store): ?array
    {
        $discounts = array_column($applied, 'weee_discount');
        $baseDiscounts = array_column($applied, 'base_weee_discount');
        if (count($applied) < 2
            || count(array_unique($discounts, SORT_NUMERIC)) > 1
            || count(array_unique($baseDiscounts, SORT_NUMERIC)) > 1
        ) {
            return null;
        }

        foreach ($applied as &$tax) {
            unset($tax['weee_discount'], $tax['base_weee_discount']);
        }
        unset($tax);
        return $this->allocateTaxDiscounts($applied, (float) reset($discounts), (float) reset($baseDiscounts), $store);
    }

    /**
     * @param iterable<\Maho\DataObject> $items
     * @return array<array-key, float>
     */
    public function getDiscountedAmountsByTitle(iterable $items, Mage_Core_Model_Store $store, ?bool $includedInSubtotal = null): array
    {
        if ($includedInSubtotal ?? $this->includeInSubtotal($store)) {
            return [];
        }
        $amountKey = $this->isTaxIncluded($store) ? 'row_amount_incl_tax' : 'row_amount';
        $totals = [];
        foreach ($items as $item) {
            if ($item instanceof Mage_Sales_Model_Quote_Item_Abstract && $item->getHasChildren() && $item->isChildrenCalculated()) {
                continue;
            }
            foreach ($this->getAppliedForDisplay($this->getApplied($item), $item, $store) as $tax) {
                $title = (string) ($tax['title'] ?? '');
                if ($title === '') {
                    $title = $this->__('Fixed Product Tax');
                }
                $amount = $tax[$amountKey] ?? $tax['row_amount'] ?? 0.0;
                $totals[$title] = ($totals[$title] ?? 0.0) + $amount - ($tax['weee_discount'] ?? 0.0);
            }
        }

        $rawTotal = 0.0;
        $roundedTotal = 0.0;
        foreach ($totals as $title => $amount) {
            $rawTotal += $amount;
            $nextTotal = $store->roundPrice($rawTotal);
            $totals[$title] = $store->roundPrice($nextTotal - $roundedTotal);
            $roundedTotal = $nextTotal;
        }
        return $totals;
    }

    /**
     * @param array<array-key, array<string, mixed>> $applied
     * @return array<array-key, array<string, mixed>>
     */
    private function getAppliedForDisplay(
        array $applied,
        \Maho\DataObject $item,
        Mage_Core_Model_Store $store,
    ): array {
        $first = reset($applied);
        if ($first === false || !empty($first['weee_discount_allocated'])) {
            return $applied;
        }

        if ($item instanceof Mage_Sales_Model_Order_Invoice_Item || $item instanceof Mage_Sales_Model_Order_Creditmemo_Item) {
            return $this->recoverRepeatedRowDiscount($applied, $store) ?? $applied;
        }

        if (isset($first['total_weee_discount'], $first['total_base_weee_discount'])) {
            return $this->allocateTaxDiscounts(
                $applied,
                (float) $first['total_weee_discount'],
                (float) $first['total_base_weee_discount'],
                $store,
            );
        }
        return $applied;
    }

    /**
     * Returns array of weee attributes allowed for display
     *
     * @param Mage_Catalog_Model_Product $product
     * @return array
     */
    public function getProductWeeeAttributesForDisplay($product)
    {
        if ($this->isEnabled()) {
            return $this->getProductWeeeAttributes($product, null, null, null, $this->typeOfDisplay($product, 1));
        }
        return [];
    }

    /**
     * Get Product Weee attributes for price renderer
     *
     * @param Mage_Catalog_Model_Product $product
     * @param null|false|\Maho\DataObject $shipping Shipping Address
     * @param null|false|\Maho\DataObject $billing Billing Address
     * @param int|Mage_Core_Model_Website|null|string|true $website
     * @param mixed $calculateTaxes
     * @return array
     */
    public function getProductWeeeAttributesForRenderer(
        $product,
        $shipping = null,
        $billing = null,
        $website = null,
        $calculateTaxes = false,
    ) {
        if ($this->isEnabled()) {
            return $this->getProductWeeeAttributes(
                $product,
                $shipping,
                $billing,
                $website,
                $calculateTaxes ?: $this->typeOfDisplay($product, 1),
            );
        }
        return [];
    }

    /**
     * Returns amount to display excluding taxes
     *
     * @param Mage_Catalog_Model_Product $product
     * @return float
     */
    public function getAmountForDisplay($product)
    {
        if ($this->isEnabled()) {
            $attributes = $this->getProductWeeeAttributesForRenderer(
                $product,
                null,
                null,
                null,
                true,
            );

            if (is_array($attributes)) {
                $amount = 0;
                foreach ($attributes as $attribute) {
                    /** @var \Maho\DataObject $attribute */
                    $amount += $attribute->getAmount();
                }
                return $amount;
            }
        }
        return 0;
    }

    /**
     * Returns amount to display including taxes
     *
     * @param Mage_Catalog_Model_Product $product
     * @return float
     */
    public function getAmountForDisplayInclTaxes($product)
    {
        if ($this->isEnabled()) {
            $attributes = $this->getProductWeeeAttributesForRenderer(
                $product,
                null,
                null,
                null,
                true,
            );
            return $this->getAmountInclTaxes($attributes);
        }
        return 0;
    }

    /**
     * Returns original amount
     *
     * @param Mage_Catalog_Model_Product $product
     * @return float|int
     */
    public function getOriginalAmount($product)
    {
        if ($this->isEnabled()) {
            return Mage::getModel('weee/tax')->getWeeeAmount($product, null, null, null, false, true);
        }
        return 0;
    }

    /**
     * Returns original amount to display excluding taxes, the counterpart of getAmountForDisplay()
     */
    public function getOriginalAmountForDisplay(Mage_Catalog_Model_Product $product): float
    {
        $amount = 0;
        foreach ($this->_getOriginalProductWeeeAttributes($product) as $attribute) {
            $amount += $attribute->getAmount();
        }
        return (float) $amount;
    }

    /**
     * Returns original amount to display including taxes, the counterpart of getAmountForDisplayInclTaxes()
     */
    public function getOriginalAmountInclTaxes(Mage_Catalog_Model_Product $product): float
    {
        return $this->getAmountInclTaxes($this->_getOriginalProductWeeeAttributes($product));
    }

    /**
     * @return \Maho\DataObject[]
     */
    protected function _getOriginalProductWeeeAttributes(Mage_Catalog_Model_Product $product): array
    {
        if (!$this->isEnabled()) {
            return [];
        }
        return Mage::getSingleton('weee/tax')
            ->getProductWeeeAttributes($product, null, null, null, true, true);
    }

    /**
     * Adds HTML containers and formats tier prices accordingly to the currency used
     *
     * @param Mage_Catalog_Model_Product $product
     * @param array                      $tierPrices
     * @param bool                    $includeIndex
     * @return $this
     */
    public function processTierPrices($product, &$tierPrices, $includeIndex = true)
    {
        $weeeAmountInclTax = $this->getAmountForDisplayInclTaxes($product);
        $weeeAmount = $this->getAmountForDisplay($product);
        $store = Mage::app()->getStore();
        foreach ($tierPrices as $index => &$tier) {
            $spanTag = '<span class="price tier-' . ($includeIndex ? $index : 'fixed');
            $html = $store->formatPrice($store->convertPrice(
                Mage::helper('tax')->getPrice($product, $tier['website_price'], true) + $weeeAmountInclTax,
            ), false);
            $tier['formated_price_incl_weee'] = $spanTag . '-incl-tax">' . $html . '</span>';
            $html = $store->formatPrice($store->convertPrice(
                Mage::helper('tax')->getPrice($product, $tier['website_price']) + $weeeAmount,
            ), false);
            $tier['formated_price_incl_weee_only'] = $spanTag . '">' . $html . '</span>';
            $tier['formated_weee'] = $store->formatPrice($store->convertPrice($weeeAmount));
        }
        return $this;
    }

    /**
     * Check if fixed taxes are used in system
     *
     * @param bool|int|Mage_Core_Model_Store|null|string $store
     * @return bool
     */
    public function isEnabled($store = null)
    {
        if ($store == null && $this->_store) {
            //This is needed when order is created from backend
            $store = $this->_store;
        }
        return Mage::getStoreConfig(self::XML_PATH_FPT_ENABLED, $store);
    }

    /**
     * Set the store for the current quote
     *
     * @param Mage_Core_Model_Store $store
     */
    public function setStore($store)
    {
        $this->_store = $store;
    }

    /**
     * Returns all summed weee taxes with all local taxes applied
     *
     * @throws Mage_Core_Exception
     * @param array $attributes Array of \Maho\DataObject, result from getProductWeeeAttributes()
     * @return float
     */
    public function getAmountInclTaxes($attributes)
    {
        if (is_array($attributes)) {
            $amount = 0;
            foreach ($attributes as $attribute) {
                /** @var \Maho\DataObject $attribute */
                $amount += $attribute->getAmount() + $attribute->getTaxAmount();
            }
        } else {
            throw new Mage_Core_Exception('$attributes must be an array');
        }

        return (float) $amount;
    }

    /**
     * Check if the configuration for the particular store causes conflicts
     *
     * @param Mage_Core_Model_Store|null $store
     * @return bool
     */
    public function validateCatalogPricesAndFptConfiguration($store = null)
    {
        // Check the configuration - Weee enabled and catalog display
        $priceIncludesTax = Mage::helper('tax')->priceIncludesTax($store);
        // $priceIncludesTax = Mage::getStoreConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_PRICE_INCLUDES_TAX, $store);
        $fptTaxConfig = $this->getTaxType($store);

        // If FPT == Including tax & Catalog Prices Excluding Tax or
        // FPT = Taxed (Meaning - go ahead and calculate tax on fpt and Catalog Prices Include tax)
        return (($fptTaxConfig == Mage_Tax_Model_Config::FPT_LOADED_DISPLAY_WITH_TAX && !$priceIncludesTax)
            || ($fptTaxConfig == Mage_Tax_Model_Config::FPT_TAXED && $priceIncludesTax));
    }

    /**
     * Set a value to a specific property searching FPT by title for the Item
     *
     * @param Mage_Core_Model_Abstract $item
     * @param string $title
     * @param string $property
     * @param string $value
     */
    public function setWeeeTaxesAppliedProperty($item, $title, $property, $value)
    {
        $weeeTaxAppliedAmounts = $this->getApplied($item);
        foreach ($weeeTaxAppliedAmounts as &$weeeTaxAppliedAmount) {
            //if the title is not set we set the value to all fields
            if (isset($title)) {
                if ($weeeTaxAppliedAmount['title'] == $title) {
                    $weeeTaxAppliedAmount[$property] = $value;
                }
            } else {
                $weeeTaxAppliedAmount[$property] = $value;
            }
        }
        $item->setWeeeTaxApplied(Mage::helper('core')->jsonEncode($weeeTaxAppliedAmounts));
    }

    /**
     * Get the total weee tax
     *
     * @param Mage_Core_Model_Abstract $item
     * @return float
     */
    public function getWeeeTaxInclTax($item)
    {
        $weeeTaxAppliedAmounts = $this->getApplied($item);
        $totalWeeeTaxIncTaxApplied = 0;
        foreach ($weeeTaxAppliedAmounts as $weeeTaxAppliedAmount) {
            $totalWeeeTaxIncTaxApplied += max($weeeTaxAppliedAmount['amount_incl_tax'], 0);
        }
        return $totalWeeeTaxIncTaxApplied;
    }

    /**
     * Get the total base weee tax
     *
     * @param Mage_Core_Model_Abstract $item
     * @return float
     */
    public function getBaseWeeeTaxInclTax($item)
    {
        $weeeTaxAppliedAmounts = $this->getApplied($item);
        $totalBaseWeeeTaxIncTaxApplied = 0;
        foreach ($weeeTaxAppliedAmounts as $weeeTaxAppliedAmount) {
            $totalBaseWeeeTaxIncTaxApplied += max($weeeTaxAppliedAmount['base_amount_incl_tax'], 0);
        }
        return $totalBaseWeeeTaxIncTaxApplied;
    }

    /**
     * Get the total weee including tax by row
     *
     * @param Mage_Core_Model_Abstract $item
     * @return float
     */
    public function getRowWeeeTaxInclTax($item)
    {
        $weeeTaxAppliedAmounts = $this->getApplied($item);
        $totalWeeeTaxIncTaxApplied = 0;
        foreach ($weeeTaxAppliedAmounts as $weeeTaxAppliedAmount) {
            $totalWeeeTaxIncTaxApplied += max($weeeTaxAppliedAmount['row_amount_incl_tax'], 0);
        }
        return $totalWeeeTaxIncTaxApplied;
    }

    /**
     * Get the total base weee including tax by row
     *
     * @param Mage_Core_Model_Abstract $item
     * @return float
     */
    public function getBaseRowWeeeTaxInclTax($item)
    {
        $weeeTaxAppliedAmounts = $this->getApplied($item);
        $totalWeeeTaxIncTaxApplied = 0;
        foreach ($weeeTaxAppliedAmounts as $weeeTaxAppliedAmount) {
            $totalWeeeTaxIncTaxApplied += max($weeeTaxAppliedAmount['base_row_amount_incl_tax'], 0);
        }
        return $totalWeeeTaxIncTaxApplied;
    }

    /**
     * Get the total tax applied on weee by unit
     *
     * @param Mage_Core_Model_Abstract $item
     * @return float
     */
    public function getTotalTaxAppliedForWeeeTax($item)
    {
        $weeeTaxAppliedAmounts = $this->getApplied($item);
        $totalTaxForWeeeTax = 0;
        foreach ($weeeTaxAppliedAmounts as $weeeTaxAppliedAmount) {
            $totalTaxForWeeeTax += max($weeeTaxAppliedAmount['amount_incl_tax']
                - $weeeTaxAppliedAmount['amount'], 0);
        }
        return $totalTaxForWeeeTax;
    }

    /**
     * Get the total tax applied on weee by unit
     *
     * @param Mage_Core_Model_Abstract $item
     * @return float
     */
    public function getBaseTotalTaxAppliedForWeeeTax($item)
    {
        $weeeTaxAppliedAmounts = $this->getApplied($item);
        $totalTaxForWeeeTax = 0;
        foreach ($weeeTaxAppliedAmounts as $weeeTaxAppliedAmount) {
            $totalTaxForWeeeTax += max($weeeTaxAppliedAmount['base_amount_incl_tax']
                - $weeeTaxAppliedAmount['base_amount'], 0);
        }
        return $totalTaxForWeeeTax;
    }

    /**
     * Get the Total tax applied for Weee
     *
     * @param Mage_Core_Model_Abstract|\Maho\DataObject $item
     * @return float
     */
    public function getTotalRowTaxAppliedForWeeeTax($item)
    {
        $weeeTaxAppliedAmounts = $this->getApplied($item);
        $totalTaxForWeeeTax = 0;
        foreach ($weeeTaxAppliedAmounts as $weeeTaxAppliedAmount) {
            $totalTaxForWeeeTax += max($weeeTaxAppliedAmount['row_amount_incl_tax']
                - $weeeTaxAppliedAmount['row_amount'], 0);
        }
        return $totalTaxForWeeeTax;
    }

    /**
     * Get the Total tax applied in base for Weee
     *
     * @param Mage_Core_Model_Abstract|\Maho\DataObject $item
     * @return float
     */
    public function getBaseTotalRowTaxAppliedForWeeeTax($item)
    {
        $weeeTaxAppliedAmounts = $this->getApplied($item);
        $totalTaxForWeeeTax = 0;
        foreach ($weeeTaxAppliedAmounts as $weeeTaxAppliedAmount) {
            $totalTaxForWeeeTax += max($weeeTaxAppliedAmount['base_row_amount_incl_tax']
                - $weeeTaxAppliedAmount['base_row_amount'], 0);
        }
        return $totalTaxForWeeeTax;
    }

    /**
     * Calculate row weee amount for an order, invoice or credit memo item
     * The returned value may contain discount if the discount is not included in
     * the discount for subtotal
     *
     * @param mixed $item
     * @return float
     */
    public function getRowWeeeAmountAfterDiscount($item)
    {
        return $this->getDiscountedRowAmount($item, 'row_amount', 'weee_discount');
    }

    /**
     * Calculate base row weee amount for an order, invoice or credit memo item
     * The returned value may contain discount if the discount is not included in
     * the discount for subtotal
     *
     * @param mixed $item
     * @return float
     */
    public function getBaseRowWeeeAmountAfterDiscount($item)
    {
        return $this->getDiscountedRowAmount($item, 'base_row_amount', 'base_weee_discount');
    }

    private function getDiscountedRowAmount(\Maho\DataObject $item, string $amountKey, string $discountKey): float
    {
        if ($item instanceof Mage_Sales_Model_Quote_Item_Abstract && $item->getHasChildren() && $item->isChildrenCalculated()) {
            return array_sum(array_map(
                fn(\Maho\DataObject $child): float => $this->getDiscountedRowAmount($child, $amountKey, $discountKey),
                $item->getChildren(),
            ));
        }
        $applied = $this->getApplied($item);
        if (!$applied) {
            return 0.0;
        }

        $storeId = match (true) {
            $item instanceof Mage_Sales_Model_Quote_Item_Abstract => $item->getQuote()?->getStoreId() ?? $item->getStoreId(),
            $item instanceof Mage_Sales_Model_Order_Item => $item->getStoreId() ?? $item->getOrder()?->getStoreId(),
            $item instanceof Mage_Sales_Model_Order_Invoice_Item => $item->getInvoice()?->getStoreId() ?? $item->getStoreId(),
            $item instanceof Mage_Sales_Model_Order_Creditmemo_Item => $item->getCreditmemo()?->getStoreId() ?? $item->getStoreId(),
            default => null,
        };
        $store = Mage::app()->getStore($storeId);
        $includeInSubtotal = $this->includeInSubtotal($store);
        $total = 0.0;
        foreach ($this->getAppliedForDisplay($applied, $item, $store) as $tax) {
            $total += ($tax[$amountKey] ?? 0.0) - ($includeInSubtotal ? 0.0 : ($tax[$discountKey] ?? 0.0));
        }
        return $total;
    }
}
