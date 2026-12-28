<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Bundle
 */

declare(strict_types=1);

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 * A tier price of a bundle product, as the backend of the tier_price attribute loads it, with these keys. The tier of
 * a bundle is a discount in percent.
 * - price_id: the ID of the tier price row
 * - website_id: the website of the tier, 0 for all websites
 * - all_groups: 1 when the tier applies to all customer groups
 * - cust_group: the customer group of the tier
 * - price: the discount in percent
 * - price_qty: the quantity from which the tier applies
 * - website_price: the discount for the website
 * @phpstan-type BundleTierPrice array{price_id?: DbValue, website_id?: DbValue, all_groups?: DbValue, cust_group: DbValue, price: DbValue, price_qty: DbValue, website_price: DbValue, is_percent?: bool|int}
 */
class Mage_Bundle_Model_Product_Price extends Mage_Catalog_Model_Product_Type_Price
{
    public const int PRICE_TYPE_FIXED = 1;

    public const int PRICE_TYPE_DYNAMIC = 0;

    /**
     * Flag which indicates - is min/max prices have been calculated by index
     */
    protected ?bool $_isPricesCalculatedByIndex = null;

    /**
     * Is min/max prices have been calculated by index
     */
    public function getIsPricesCalculatedByIndex(): ?bool
    {
        return $this->_isPricesCalculatedByIndex;
    }

    /**
     * Return product base price
     */
    #[\Override]
    public function getPrice(Mage_Catalog_Model_Product $product): ?float
    {
        if ($product->getPriceType() == self::PRICE_TYPE_FIXED) {
            return $product->getPriceAttributeValue('price');
        }
        return 0.0;
    }

    /**
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getTotalBundleItemsPrice(Mage_Catalog_Model_Product $product, ?float $qty = null): float
    {
        $price = 0.0;
        if ($product->hasCustomOptions()) {
            $customOption = $product->getCustomOption('bundle_selection_ids');
            if ($customOption) {
                $selectionIds = Mage::helper('core/string')->unserialize($customOption->getValue());
                /** @var Mage_Bundle_Model_Product_Type $productType */
                $productType = $product->getTypeInstance(true);
                $selections = $productType->getSelectionsByIds($selectionIds, $product);
                $selections->addTierPriceData()->addGroupPriceData();
                $groupId = $product->getCustomerGroupId();
                $eventData = ['collection' => $selections, 'store_id' => $product->getStoreId()];
                if ($groupId !== null) {
                    $eventData['customer_group_id'] = $groupId;
                }
                Mage::dispatchEvent('prepare_catalog_product_collection_prices', $eventData);
                foreach ($selections->getItems() as $selection) {
                    if ($groupId !== null) {
                        $selection->setCustomerGroupId($groupId);
                    }
                    if ($selection->isSalable()) {
                        $selectionQty = $product->getCustomOption('selection_qty_' . $selection->getSelectionId());
                        if ($selectionQty) {
                            $price += $this->getSelectionFinalTotalPrice(
                                $product,
                                $selection,
                                $qty,
                                (float) $selectionQty->getValue(),
                            );
                        }
                    }
                }
            }
        }
        return $price;
    }

    /**
     * Get product final price
     *
     * @throws Mage_Core_Model_Store_Exception
     */
    #[\Override]
    public function getFinalPrice(?float $qty, Mage_Catalog_Model_Product $product): ?float
    {
        if (is_null($qty) && !is_null($product->getCalculatedFinalPrice())) {
            return $product->getCalculatedFinalPrice();
        }

        $finalPrice = $this->getBasePrice($product, $qty);
        $product->setFinalPrice($finalPrice);
        Mage::dispatchEvent('catalog_product_get_final_price', ['product' => $product, 'qty' => $qty]);
        $finalPrice = $product->getData('final_price');

        $finalPrice = $this->_applyOptionsPrice($product, $qty, $finalPrice);
        $finalPrice += $this->getTotalBundleItemsPrice($product, $qty);

        $product->setFinalPrice($finalPrice);
        return max(0, $product->getData('final_price'));
    }

    /**
     * Returns final price of a child product
     *
     * @throws Mage_Core_Model_Store_Exception
     */
    #[\Override]
    public function getChildFinalPrice(Mage_Catalog_Model_Product $product, ?float $productQty, Mage_Catalog_Model_Product $childProduct, ?float $childProductQty): float
    {
        return $this->getSelectionFinalTotalPrice($product, $childProduct, $productQty, $childProductQty, false);
    }

    /**
     * Round the price to cents, then add or remove the tax, as the cart does
     */
    public function getRoundedPriceWithTax(Mage_Catalog_Model_Product $product, float|string|null $price, ?bool $includeTax = null): float
    {
        /** @var Mage_Tax_Helper_Data $taxHelper */
        $taxHelper = $this->_getHelperData('tax');
        return $taxHelper->getPrice(
            $product,
            $product->getStore()->roundPrice($price),
            $includeTax,
            roundPrice: false,
        );
    }

    /**
     * Return the minimal and the maximal price of the bundle $product. When $which is 'min' or 'max', return only
     * that price.
     *
     * @return ($which is 'min'|'max' ? float : array{float, float})
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getTotalPrices(Mage_Catalog_Model_Product $product, ?string $which = null, ?bool $includeTax = null, bool $takeTierPrice = true): float|array
    {
        $this->_isPricesCalculatedByIndex = ($product->getData('min_price') && $product->getData('max_price'));
        /** @var Mage_Tax_Helper_Data $taxHelper */
        $taxHelper = $this->_getHelperData('tax');

        if ($this->_isPricesCalculatedByIndex) {
            $minimalPrice = $this->getRoundedPriceWithTax($product, $product->getData('min_price'), $includeTax);
            $maximalPrice = $this->getRoundedPriceWithTax($product, $product->getData('max_price'), $includeTax);
        } else {
            $isPriceFixedType = ($product->getPriceType() == self::PRICE_TYPE_FIXED);
            /**
             * Check if product price is fixed
             */
            if ($isPriceFixedType) {
                $minimalPrice = $maximalPrice = $this->getRoundedPriceWithTax($product, $product->getFinalPrice(), $includeTax);
            } else { // PRICE_TYPE_DYNAMIC
                $minimalPrice = $maximalPrice = 0;
            }

            $minimalPrice += $this->_getMinimalBundleOptionsPrice($product, $includeTax, $takeTierPrice);
            $maximalPrice += $this->_getMaximalBundleOptionsPrice($product, $includeTax, $takeTierPrice);

            $customOptions = $product->getOptions();
            if ($isPriceFixedType && $customOptions) {
                foreach ($customOptions as $customOption) {
                    $minimalPrice += $taxHelper->getPrice(
                        $product,
                        $this->_getMinimalCustomOptionPrice($customOption),
                        $includeTax,
                    );
                    $maximalPrice += $taxHelper->getPrice(
                        $product,
                        $this->_getMaximalCustomOptionPrice($customOption),
                        $includeTax,
                    );
                }
            }
        }

        $minimalPrice = $product->getStore()->roundPrice($minimalPrice);
        $maximalPrice = $product->getStore()->roundPrice($maximalPrice);

        if ($which === 'max') {
            return $maximalPrice;
        }

        if ($which === 'min') {
            return $minimalPrice;
        }

        return [$minimalPrice, $maximalPrice];
    }

    /**
     * The lowest configuration price as the catalog stores it, with no tax conversion. It has the same base as the
     * price index.
     */
    public function getCatalogMinimalPrice(Mage_Catalog_Model_Product $product): float
    {
        $indexPrice = (float) $product->getData('min_price');
        if ($indexPrice > 0) {
            return $product->getStore()->roundPrice($indexPrice);
        }

        $isFixed = $product->getPriceType() == self::PRICE_TYPE_FIXED;
        $price = $isFixed ? (float) $product->getFinalPrice() : 0.0;
        $hasRequiredOptions = $this->_hasRequiredOptions($product);
        $optionalPrices = [];
        foreach ($this->getOptions($product) as $option) {
            $selectionPrices = [];
            foreach ($option->getSelections() ?: [] as $selection) {
                if ($selection->isSalable()) {
                    $selectionPrices[] = (float) $selection->getSelectionQty()
                        * $this->getSelectionFinalTotalPrice($product, $selection, 1, null, false, false);
                }
            }
            if ($selectionPrices === []) {
                continue;
            }
            if ($option->getRequired()) {
                $price += min($selectionPrices);
            } elseif (!$hasRequiredOptions) {
                $optionalPrices[] = min($selectionPrices);
            }
        }
        if ($optionalPrices !== []) {
            $price += min($optionalPrices);
        }
        if ($isFixed) {
            foreach ($product->getOptions() ?: [] as $customOption) {
                $price += $this->_getMinimalCustomOptionPrice($customOption);
            }
        }
        return $product->getStore()->roundPrice($price);
    }

    /**
     * Get minimal possible price for bundle option
     *
     * @throws Mage_Core_Model_Store_Exception
     */
    protected function _getMinimalBundleOptionsPrice(Mage_Catalog_Model_Product $product, ?bool $includeTax, bool $takeTierPrice): float
    {
        $options = $this->getOptions($product);
        $minimalPrice = 0;
        $minimalPriceWithTax = 0;
        $hasRequiredOptions = $this->_hasRequiredOptions($product);
        $selectionMinimalPrices = [];
        $selectionMinimalPricesWithTax = [];

        if ($options === []) {
            return 0.0;
        }

        foreach ($options as $option) {
            /** @var Mage_Bundle_Model_Option $option */
            $selectionPrices = $this->_getSelectionPrices($product, $option, $takeTierPrice, $includeTax);
            $selectionPricesWithTax = $this->_getSelectionPrices($product, $option, $takeTierPrice, true);

            if (count($selectionPrices)) {
                $selectionMinPrice = min($selectionPrices);
                $selectMinPriceWithTax = min($selectionPricesWithTax);
                if ($option->getRequired()) {
                    $minimalPrice += $selectionMinPrice;
                    $minimalPriceWithTax += $selectMinPriceWithTax;
                } elseif (!$hasRequiredOptions) {
                    $selectionMinimalPrices[] = $selectionMinPrice;
                    $selectionMinimalPricesWithTax[] = $selectMinPriceWithTax;
                }
            }
        }
        // condition is TRUE when all product options are NOT required
        if (!$hasRequiredOptions) {
            $minimalPrice = $selectionMinimalPrices === [] ? 0 : min($selectionMinimalPrices);
            $minimalPriceWithTax = $selectionMinimalPricesWithTax === [] ? max(0, $minimalPrice) : min($selectionMinimalPricesWithTax);
        }

        /** @var Mage_Tax_Helper_Data $taxHelper */
        $taxHelper = $this->_getHelperData('tax');
        $taxConfig = $taxHelper->getConfig();

        //In the case of total base calculation we round the tax first and
        //deduct the tax from the price including tax
        if ($taxConfig->priceIncludesTax($product->getStore())
            && Mage_Tax_Model_Calculation::CALC_TOTAL_BASE == $taxConfig->getAlgorithm($product->getStore())
            && ($minimalPriceWithTax > $minimalPrice)
        ) {
            //We convert the value to string to maintain the precision
            $tax = (string) ($minimalPriceWithTax - $minimalPrice);
            $roundedTax = $this->_getApp()->getStore()->roundPrice($tax);
            $minimalPrice = $minimalPriceWithTax - $roundedTax;
        }
        return (float) $minimalPrice;
    }

    /**
     * Get maximal possible price for bundle option
     *
     * @throws Mage_Core_Model_Store_Exception
     */
    protected function _getMaximalBundleOptionsPrice(Mage_Catalog_Model_Product $product, ?bool $includeTax, bool $takeTierPrice): float
    {
        $maximalPrice = 0.0;
        $options = $this->getOptions($product);

        if ($options === []) {
            return $maximalPrice;
        }

        foreach ($options as $option) {
            $selectionPrices = $this->_getSelectionPrices($product, $option, $takeTierPrice, $includeTax);
            if (count($selectionPrices)) {
                $maximalPrice += ($option->isMultiSelection())
                    ? array_sum($selectionPrices)
                    : max($selectionPrices);
            }
        }
        return $maximalPrice;
    }

    /**
     * Get all prices for bundle option selection
     *
     * @return list<float>
     * @throws Mage_Core_Model_Store_Exception
     */
    protected function _getSelectionPrices(Mage_Catalog_Model_Product $product, Mage_Bundle_Model_Option $option, bool $takeTierPrice, ?bool $includeTax): array
    {
        $selectionPrices = [];
        /** @var Mage_Tax_Helper_Data $taxHelper */
        $taxHelper = $this->_getHelperData('tax');
        $taxCalcMethod = $taxHelper->getConfig()->getAlgorithm($product->getStore());
        $isPriceFixedType = ($product->getPriceType() == self::PRICE_TYPE_FIXED);

        $selections = $option->getSelections();
        if (!$selections) {
            return $selectionPrices;
        }

        foreach ($selections as $selection) {
            if (!$selection->isSalable()) {
                continue;
            }

            $item = $isPriceFixedType ? $product : $selection;

            $selectionUnitPrice = $this->getSelectionFinalTotalPrice(
                $product,
                $selection,
                1,
                null,
                false,
                $takeTierPrice,
            );
            $selectionQty = $selection->getSelectionQty();
            if ($isPriceFixedType || $taxCalcMethod == Mage_Tax_Model_Calculation::CALC_TOTAL_BASE) {
                $selectionPrice = $selectionQty * $taxHelper->getPrice(
                    $item,
                    $selectionUnitPrice,
                    $includeTax,
                    null,
                    null,
                    null,
                    null,
                    null,
                    false,
                );
                $selectionPrices[] = $selectionPrice;
            } elseif ($taxCalcMethod == Mage_Tax_Model_Calculation::CALC_ROW_BASE) {
                $selectionPrice = $taxHelper->getPrice($item, $selectionUnitPrice * $selectionQty, $includeTax);
                $selectionPrices[] = $selectionPrice;
            } else { //dynamic price and Mage_Tax_Model_Calculation::CALC_UNIT_BASE
                $selectionPrice = $taxHelper->getPrice($item, $selectionUnitPrice, $includeTax) * $selectionQty;
                $selectionPrices[] = $selectionPrice;
            }
        }
        return $selectionPrices;
    }

    /**
     * Calculate Minimal price of bundle (counting all required options)
     */
    public function getMinimalPrice(Mage_Catalog_Model_Product $product): float
    {
        return $this->getTotalPrices($product, 'min');
    }

    /**
     * Calculate maximal price of bundle
     */
    public function getMaximalPrice(Mage_Catalog_Model_Product $product): float
    {
        return $this->getTotalPrices($product, 'max');
    }

    /**
     * Get Options with attached Selections collection
     *
     * @return Mage_Bundle_Model_Option[]
     */
    public function getOptions(Mage_Catalog_Model_Product $product): array
    {
        /** @var Mage_Bundle_Model_Product_Type $productType */
        $productType = $product->getTypeInstance(true);
        $productType->setStoreFilter($product->getStoreId(), $product);

        $optionCollection = $productType->getOptionsCollection($product);

        $selectionCollection = $productType->getSelectionsCollection(
            $productType->getOptionsIds($product),
            $product,
        );

        return $optionCollection->appendSelections($selectionCollection, false, false);
    }

    /**
     * Calculate selection price for front view (with applied special of bundle)
     *
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getSelectionPreFinalPrice(Mage_Catalog_Model_Product $bundleProduct, Mage_Catalog_Model_Product $selectionProduct, ?float $qty = null): float
    {
        return $this->getSelectionFinalTotalPrice($bundleProduct, $selectionProduct, 0, $qty);
    }

    /**
     * Calculate final price of selection
     * with take into account tier price
     *
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getSelectionFinalTotalPrice(
        Mage_Catalog_Model_Product $bundleProduct,
        Mage_Catalog_Model_Product $selectionProduct,
        ?float $bundleQty,
        ?float $selectionQty,
        bool $multiplyQty = true,
        bool $takeTierPrice = true,
    ): float {
        $selectionQty ??= $selectionProduct->getSelectionQty();

        if ($bundleProduct->getPriceType() == self::PRICE_TYPE_DYNAMIC) {
            $price = $selectionProduct->getFinalPrice($takeTierPrice ? $selectionQty : 1);
        } else {
            if ($selectionProduct->getSelectionPriceType()) { // percent
                $product = clone $bundleProduct;
                $product->setFinalPrice($this->getPrice($product));
                Mage::dispatchEvent(
                    'catalog_product_get_final_price',
                    ['product' => $product, 'qty' => $bundleQty],
                );
                $price = $product->getData('final_price') * ($selectionProduct->getSelectionPriceValue() / 100);
            } else { // fixed
                $price = $selectionProduct->getSelectionPriceValue();
            }
        }

        $price = $this->getLowestPrice($bundleProduct, (float) $price, $bundleQty);

        if ($multiplyQty) {
            $price *= $selectionQty;
        }

        return $price;
    }

    /**
     * Returns the lowest price after applying any applicable bundle discounts
     *
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getLowestPrice(Mage_Catalog_Model_Product $bundleProduct, float $price, ?float $bundleQty = 1): float
    {
        return min(
            $this->_getApp()->getStore()->roundPrice($price),
            $this->_applyGroupPrice($bundleProduct, $price),
            $this->_applyTierPrice($bundleProduct, $bundleQty, $price),
            $this->_applySpecialPrice($bundleProduct, $price),
        );
    }

    /**
     * Apply group price for bundle product
     *
     * @throws Mage_Core_Model_Store_Exception
     */
    #[\Override]
    protected function _applyGroupPrice(Mage_Catalog_Model_Product $product, float $finalPrice): float
    {
        $result = $finalPrice;
        $groupPrice = $product->getGroupPrice();

        if (is_numeric($groupPrice)) {
            $groupPrice = $finalPrice - ($finalPrice * ($groupPrice / 100));
            $groupPrice = $this->_getApp()->getStore()->roundPrice($groupPrice);
            $result = min($finalPrice, $groupPrice);
        }

        return $result;
    }

    /**
     * Get product group price
     *
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function getGroupPrice(Mage_Catalog_Model_Product $product): ?float
    {
        $groupPrices = $product->getData('group_price');

        if (is_null($groupPrices)) {
            $attribute = $product->getResource()->getAttribute('group_price');
            if ($attribute) {
                $attribute->getBackend()->afterLoad($product);
                $groupPrices = $product->getData('group_price');
            }
        }

        if (is_null($groupPrices) || !is_array($groupPrices)) {
            return null;
        }

        $customerGroup = $this->_getCustomerGroupId($product);

        $matchedPrice = 0;

        foreach ($groupPrices as $groupPrice) {
            if ($groupPrice['cust_group'] == $customerGroup && $groupPrice['website_price'] > $matchedPrice) {
                $matchedPrice = $groupPrice['website_price'];
                break;
            }
        }

        return $matchedPrice;
    }

    /**
     * Apply tier price for bundle
     *
     * @throws Mage_Core_Model_Store_Exception
     */
    #[\Override]
    protected function _applyTierPrice(Mage_Catalog_Model_Product $product, ?float $qty, float $finalPrice): float
    {
        if (is_null($qty)) {
            return $finalPrice;
        }

        $tierPrice = $product->getTierPrice($qty);

        if (is_numeric($tierPrice)) {
            $tierPrice = $finalPrice - ($finalPrice * ($tierPrice / 100));
            $tierPrice = $this->_getApp()->getStore()->roundPrice($tierPrice);
            $finalPrice = min($finalPrice, $tierPrice);
        }

        return $finalPrice;
    }

    /**
     * Get product tier price by qty
     *
     * @return float|array<int, BundleTierPrice> the discount for $qty, or the tiers of the customer group by index when $qty is empty
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function getTierPrice(?float $qty, Mage_Catalog_Model_Product $product): float|array
    {
        $allGroups = Mage_Customer_Model_Group::CUST_GROUP_ALL;
        $prices = $product->getData('tier_price');

        if (is_null($prices)) {
            $attribute = $product->getResource()->getAttribute('tier_price');
            if ($attribute) {
                $attribute->getBackend()->afterLoad($product);
                $prices = $product->getData('tier_price');
            }
        }

        if (is_null($prices) || !is_array($prices)) {
            if (!is_null($qty)) {
                return 0.0;
            }
            return [[
                'price' => 0,
                'website_price' => 0,
                'price_qty' => 1,
                'cust_group' => $allGroups,
            ]];
        }

        $custGroup = $this->_getCustomerGroupId($product);
        if ($qty) {
            $prevQty = 1;
            $prevPrice = 0;
            $prevGroup = $allGroups;

            foreach ($prices as $price) {
                if ($price['cust_group'] != $custGroup && $price['cust_group'] != $allGroups) {
                    // tier not for current customer group nor is for all groups
                    continue;
                }
                if ($qty < $price['price_qty']) {
                    // tier is higher than product qty
                    continue;
                }
                if ($price['price_qty'] < $prevQty) {
                    // higher tier qty already found
                    continue;
                }
                if ($price['price_qty'] == $prevQty && $prevGroup != $allGroups && $price['cust_group'] == $allGroups) {
                    // found tier qty is same as current tier qty but current tier group is ALL_GROUPS
                    continue;
                }

                if ($price['website_price'] > $prevPrice) {
                    $prevPrice = $price['website_price'];
                    $prevQty = $price['price_qty'];
                    $prevGroup = $price['cust_group'];
                }
            }

            return (float) $prevPrice;
        }

        $qtyCache = [];
        foreach ($prices as $i => $price) {
            if ($price['cust_group'] != $custGroup && $price['cust_group'] != $allGroups) {
                unset($prices[$i]);
            } elseif (isset($qtyCache[$price['price_qty']])) {
                $j = $qtyCache[$price['price_qty']];
                if ($prices[$j]['website_price'] < $price['website_price']) {
                    unset($prices[$j]);
                    $qtyCache[$price['price_qty']] = $i;
                } else {
                    unset($prices[$i]);
                }
            } else {
                $qtyCache[$price['price_qty']] = $i;
            }
        }

        return $prices ?: [];
    }

    /**
     * Calculate product price based on special price data and price rules
     *
     * @param float|null|false $rulePrice
     * @throws Mage_Core_Model_Store_Exception
     */
    #[\Override]
    public static function calculatePrice(
        ?float $basePrice,
        ?float $specialPrice,
        ?string $specialPriceFrom,
        ?string $specialPriceTo,
        float|bool|null $rulePrice = false,
        ?Mage_Core_Model_Store $wId = null,
        ?Mage_Customer_Model_Group $gId = null,
        string|int|null $productId = null,
    ): float {
        $resource = Mage::getResourceSingleton('bundle/bundle');
        $selectionResource = Mage::getResourceSingleton('bundle/selection');
        $productPriceTypeId = Mage::getSingleton('eav/entity_attribute')->getIdByCode(
            Mage_Catalog_Model_Product::ENTITY,
            'price_type',
        );

        if ($wId instanceof Mage_Core_Model_Store) {
            $store = $wId->getId();
            $wId = $wId->getWebsiteId();
        } else {
            $store = Mage::app()->getStore($wId)->getId();
            $wId = Mage::app()->getStore($wId)->getWebsiteId();
        }

        if ($gId === null) {
            $gId = Mage::helper('customer')->getCurrentGroupId();
        } elseif ($gId instanceof Mage_Customer_Model_Group) {
            $gId = $gId->getId();
        }

        if (!isset(self::$attributeCache[$productId]['price_type'])) {
            $attributes = $resource->getAttributeData([$productId], [$productPriceTypeId], $store);
            self::$attributeCache[$productId]['price_type'] = $attributes;
        } else {
            $attributes = self::$attributeCache[$productId]['price_type'];
        }

        $options = [0];
        $results = $resource->getSelectionsData($productId === null ? null : (int) $productId);

        if (!$attributes || !$attributes[0]['value']) { //dynamic
            foreach ($results as $result) {
                if (!$result['product_id']) {
                    continue;
                }

                if ($result['selection_can_change_qty'] && $result['type'] !== 'multi'
                    && $result['type'] !== 'checkbox'
                ) {
                    $qty = 1;
                } else {
                    $qty = $result['selection_qty'];
                }

                $result['final_price'] = $selectionResource->getPriceFromIndex(
                    $result['product_id'],
                    $qty,
                    $store,
                    $gId,
                );

                $selectionPrice = $result['final_price'] * $qty;

                if (isset($options[$result['option_id']])) {
                    $options[$result['option_id']] = min($options[$result['option_id']], $selectionPrice);
                } else {
                    $options[$result['option_id']] = $selectionPrice;
                }
            }
            $basePrice = array_sum($options);
        } else {
            foreach ($results as $result) {
                if (!$result['product_id']) {
                    continue;
                }
                if ($result['selection_price_type']) {
                    $selectionPrice = $basePrice * $result['selection_price_value'] / 100;
                } else {
                    $selectionPrice = $result['selection_price_value'];
                }

                if ($result['selection_can_change_qty'] && $result['type'] !== 'multi'
                    && $result['type'] !== 'checkbox'
                ) {
                    $qty = 1;
                } else {
                    $qty = $result['selection_qty'];
                }

                $selectionPrice *= $qty;

                if (isset($options[$result['option_id']])) {
                    $options[$result['option_id']] = min($options[$result['option_id']], $selectionPrice);
                } else {
                    $options[$result['option_id']] = $selectionPrice;
                }
            }

            $basePrice += array_sum($options);
        }

        $finalPrice = self::calculateSpecialPrice(
            $basePrice,
            $specialPrice,
            $specialPriceFrom,
            $specialPriceTo,
            $store,
        );

        /**
         * adding customer defined options price
         */
        $customOptions = Mage::getResourceSingleton('catalog/product_option_collection')->reset();
        $customOptions->addFieldToFilter('is_require', '1')
            ->addProductToFilter($productId)
            ->addPriceToResult($store)
            ->addValuesToResult();

        foreach ($customOptions as $customOption) {
            $values = $customOption->getValues();
            if ($values) {
                $prices = [];
                foreach ($values as $value) {
                    $prices[] = $value->getPrice();
                }
                if (count($prices)) {
                    $finalPrice += min($prices);
                }
            } else {
                $finalPrice += $customOption->getPrice();
            }
        }

        if ($rulePrice === false) {
            $rulePrice = Mage::getResourceModel('catalogrule/rule')
                ->getRulePrice(Mage::app()->getLocale()->utcToStore($store, 'now'), $wId, $gId, $productId);
        }

        if ($rulePrice !== null && $rulePrice !== false) {
            $finalPrice = min($finalPrice, $rulePrice);
        }

        $finalPrice = max($finalPrice, 0);

        return $finalPrice;
    }

    /**
     * Calculate and apply special price
     *
     * @throws Mage_Core_Model_Store_Exception
     */
    #[\Override]
    public static function calculateSpecialPrice(
        float $finalPrice,
        ?float $specialPrice,
        ?string $specialPriceFrom,
        ?string $specialPriceTo,
        Mage_Core_Model_Store|int|null $store = null,
    ): float {
        if (!is_null($specialPrice) && $specialPrice != false) {
            if (Mage::app()->getLocale()->isStoreDateInInterval($store, $specialPriceFrom, $specialPriceTo)) {
                $specialPrice = Mage::app()->getStore()->roundPrice($finalPrice * $specialPrice / 100);
                $finalPrice = min($finalPrice, $specialPrice);
            }
        }

        return $finalPrice;
    }

    /**
     * Check is group price value fixed or percent of original price
     *
     * @return false
     */
    #[\Override]
    public function isGroupPriceFixed(): bool
    {
        return false;
    }

    #[\Override]
    public function isSpecialPriceFixed(): bool
    {
        return false;
    }

    protected function _getHelperData(string $name): false|Mage_Core_Helper_Abstract
    {
        return Mage::helper($name);
    }

    /**
     * Get Maho App instance
     */
    protected function _getApp(): \Mage_Core_Model_App
    {
        return Mage::app();
    }

    /**
     * Check if product has required options
     */
    protected function _hasRequiredOptions(Mage_Catalog_Model_Product $product): bool
    {
        $options = $this->getOptions($product);
        if ($options !== []) {
            foreach ($options as $option) {
                if ($option->getRequired()) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Get minimum possible price of custom options
     */
    protected function _getMinimalCustomOptionPrice(Mage_Catalog_Model_Product_Option $option): float
    {
        $prices = $this->_getCustomOptionValuesPrices($option);
        $minimalOptionPrice = ($prices !== []) ? min($prices) : (float) $option->getPrice(true);
        return ($option->getIsRequire()) ? $minimalOptionPrice : 0;
    }

    /**
     * Get maximum possible price of custom options
     */
    protected function _getMaximalCustomOptionPrice(Mage_Catalog_Model_Product_Option $option): float
    {
        $prices = $this->_getCustomOptionValuesPrices($option);
        if ($prices !== []) {
            $maximalPrice = ($option->isMultipleType()) ? array_sum($prices) : max($prices);
        } else {
            $maximalPrice = (float) ($option->getPrice(true));
        }
        return $maximalPrice;
    }

    /**
     * @return list<float|int>
     */
    protected function _getCustomOptionValuesPrices(Mage_Catalog_Model_Product_Option $option): array
    {
        $values = $option->getValues();
        $prices = [];
        if ($values !== []) {
            foreach ($values as $value) {
                $prices[] = $value->getPrice(true);
            }
        }
        return $prices;
    }
}
