<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

/**
 * Catalog product abstract group price backend attribute model
 *
 * @package    Mage_Catalog
 *
 * One group price or tier price of a product, by column name. It comes from the price table, from the admin product
 * form or from the price service.
 * - website_id, cust_group: the website and the customer group of the price
 * - price_qty: the quantity from which a tier price applies, only in a tier price row
 * - price_id: the ID of the row, only in a row of the table
 * - all_groups: 1 when the price applies to all customer groups
 * - is_percent: 1 when price is a percent of the product price
 * - delete: not empty when the admin form removes the price
 * - website_price: the price in the base currency of the website, which afterLoad() adds
 * @phpstan-type PriceRow array<string, string|int|float|null>
 *
 * @method Mage_Catalog_Model_Resource_Product_Attribute_Backend_Groupprice _getResource()
 * @method Mage_Catalog_Model_Resource_Eav_Attribute getAttribute()
 *
 * @extends Mage_Catalog_Model_Product_Attribute_Backend_Price<Mage_Catalog_Model_Product>
 */
abstract class Mage_Catalog_Model_Product_Attribute_Backend_Groupprice_Abstract extends Mage_Catalog_Model_Product_Attribute_Backend_Price
{
    /** @var list<int>|null the IDs of the customer groups, read once for each validate() */
    protected ?array $_customerGroupIds = null;

    /**
     * Error message when duplicates
     *
     * @abstract
     * @return string
     */
    abstract protected function _getDuplicateErrorMessage();

    /**
     * Retrieve websites currency rates and base currency codes
     *
     * Answered fresh every call; the resource model's rate cache already memoises the lookups.
     *
     * @param int|null $websiteId
     * @return array<int, array{code: string, rate: float|null}>
     */
    protected function _getWebsiteCurrencyRates($websiteId = null)
    {
        $rates = [];
        $baseCurrency = Mage::app()->getBaseCurrencyCode();

        if (is_numeric($websiteId)) {
            $website = Mage::app()->getWebsite($websiteId);
            $websites = [$website];
        } else {
            $websites = Mage::app()->getWebsites();
        }

        foreach ($websites as $website) {
            /** @var Mage_Core_Model_Website $website */
            if ($website->getBaseCurrencyCode() != $baseCurrency) {
                $rate = Mage::helper('directory')->getRateOrWarn(
                    $baseCurrency,
                    $website->getBaseCurrencyCode(),
                    sprintf('group prices in website %s', $website->getCode()),
                );
                // Null rather than 1.0: the website falls back to the global price, not parity
                $rates[$website->getId()] = [
                    'code' => $website->getBaseCurrencyCode(),
                    'rate' => $rate,
                ];
            } else {
                $rates[$website->getId()] = [
                    'code' => $baseCurrency,
                    'rate' => 1.0,
                ];
            }
        }

        return $rates;
    }

    /**
     * Get additional unique fields
     *
     * @param PriceRow $objectArray
     * @return array<string, float> the fields other than website and customer group that make a price unique, by name
     */
    protected function _getAdditionalUniqueFields(array $objectArray): array
    {
        return [];
    }

    /**
     * Whether group price value fixed or percent of original price
     *
     * @param Mage_Catalog_Model_Product_Type_Price $priceObject
     * @return bool
     */
    protected function _isPriceFixed($priceObject)
    {
        return $priceObject->isGroupPriceFixed();
    }

    /**
     * Validate group price data
     *
     * @param Mage_Catalog_Model_Product $object
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function validate($object): bool
    {
        $attribute = $this->getAttribute();
        $priceRows = $object->getData($attribute->getName());
        if (empty($priceRows)) {
            return true;
        }

        $this->_customerGroupIds = null;
        $errors = new Mage_Core_Exception_Input();
        foreach ($priceRows as $priceRow) {
            if (empty($priceRow['delete'])) {
                $this->_validatePriceRow($priceRow, $errors);
            }
        }
        $errors->throwIfErrors();

        // validate per website
        $duplicates = [];
        foreach ($priceRows as $priceRow) {
            if (!empty($priceRow['delete'])) {
                continue;
            }
            $compare = implode('-', array_merge(
                [$priceRow['website_id'], $priceRow['cust_group']],
                $this->_getAdditionalUniqueFields($priceRow),
            ));
            if (isset($duplicates[$compare])) {
                Mage::throwException($this->_getDuplicateErrorMessage());
            }
            $duplicates[$compare] = true;
        }

        // if attribute scope is website and edit in store view scope
        // add global group prices for duplicates find
        if (!$attribute->isScopeGlobal() && $object->getStoreId()) {
            $origGroupPrices = $object->getOrigData($attribute->getName());
            foreach ($origGroupPrices as $price) {
                if ($price['website_id'] == 0) {
                    $compare = implode('-', array_merge(
                        [$price['website_id'], $price['cust_group']],
                        $this->_getAdditionalUniqueFields($price),
                    ));
                    $duplicates[$compare] = true;
                }
            }
        }

        // validate currency
        $baseCurrency = Mage::app()->getBaseCurrencyCode();
        $rates = $this->_getWebsiteCurrencyRates();
        foreach ($priceRows as $priceRow) {
            if (!empty($priceRow['delete'])) {
                continue;
            }
            if ($priceRow['website_id'] == 0) {
                continue;
            }

            $globalCompare = implode('-', array_merge(
                [0, $priceRow['cust_group']],
                $this->_getAdditionalUniqueFields($priceRow),
            ));
            $websiteCurrency = $rates[$priceRow['website_id']]['code'];

            if ($baseCurrency == $websiteCurrency && isset($duplicates[$globalCompare])) {
                Mage::throwException($this->_getDuplicateErrorMessage());
            }
        }

        return true;
    }

    /**
     * Add an error to $errors for each value of $priceRow that the store cannot use: a negative price,
     * a website or a customer group that does not exist.
     *
     * @param PriceRow $priceRow
     */
    protected function _validatePriceRow(array $priceRow, Mage_Core_Exception_Input $errors): void
    {
        $code = $this->getAttribute()->getAttributeCode();
        $helper = Mage::helper('catalog');
        if ((float) ($priceRow['price'] ?? 0) < 0) {
            $errors->addError($code, $helper->__('Price must not be negative'));
        }
        $websiteId = (int) ($priceRow['website_id'] ?? 0);
        if ($websiteId !== 0 && !array_key_exists($websiteId, Mage::app()->getWebsites())) {
            $errors->addError($code, $helper->__('Website %s does not exist.', $websiteId));
        }
        $groupId = (int) ($priceRow['cust_group'] ?? 0);
        $this->_customerGroupIds ??= array_map(intval(...), Mage::getResourceModel('customer/group_collection')->getAllIds());
        if ($groupId !== Mage_Customer_Model_Group::CUST_GROUP_ALL && !in_array($groupId, $this->_customerGroupIds, true)) {
            $errors->addError($code, $helper->__('Customer group %s does not exist.', $groupId));
        }
    }

    /**
     * Prepare group prices data for website
     *
     * @param array<array-key, PriceRow> $priceData
     * @return array<array-key, PriceRow>
     */
    public function preparePriceData(array $priceData, ?string $productTypeId, int $websiteId): array
    {
        $rates  = $this->_getWebsiteCurrencyRates($websiteId);
        $data   = [];
        $price  = Mage::getSingleton('catalog/product_type')->priceFactory($productTypeId);
        foreach ($priceData as $v) {
            $key = implode('-', array_merge([$v['cust_group']], $this->_getAdditionalUniqueFields($v)));
            if ($v['website_id'] == $websiteId) {
                $data[$key] = $v;
                $data[$key]['website_price'] = $v['price'];
            } elseif ($v['website_id'] == 0 && !isset($data[$key])) {
                // No rate: skip rather than copy the global price at parity
                if ($this->_isPriceFixed($price) && $rates[$websiteId]['rate'] === null) {
                    continue;
                }
                $data[$key] = $v;
                $data[$key]['website_id'] = $websiteId;
                if ($this->_isPriceFixed($price)) {
                    $data[$key]['price'] = $v['price'] * $rates[$websiteId]['rate'];
                    $data[$key]['website_price'] = $v['price'] * $rates[$websiteId]['rate'];
                }
            }
        }

        return $data;
    }

    /**
     * Assign group prices to product data
     *
     * @param Mage_Catalog_Model_Product $object
     * @return $this
     */
    #[\Override]
    public function afterLoad($object): static
    {
        $storeId   = $object->getStoreId();
        $websiteId = null;
        if ($this->getAttribute()->isScopeGlobal()) {
            $websiteId = 0;
        } elseif ($storeId) {
            $websiteId = Mage::app()->getStore($storeId)->getWebsiteId();
        }

        $data = $this->_getResource()->loadPriceData((int) $object->getId(), $websiteId);
        foreach ($data as $k => $v) {
            $data[$k]['website_price'] = $v['price'];
            $data[$k]['is_percent']    = $v['is_percent'] ?? 0;
            if ($v['all_groups']) {
                $data[$k]['cust_group'] = Mage_Customer_Model_Group::CUST_GROUP_ALL;
            }
        }

        if (!$object->getData('_edit_mode') && $websiteId) {
            $data = $this->preparePriceData($data, $object->getTypeId(), $websiteId);
        }

        $object->setData($this->getAttribute()->getName(), $data);
        $object->setOrigData($this->getAttribute()->getName(), $data);

        $valueChangedKey = $this->getAttribute()->getName() . '_changed';
        $object->setOrigData($valueChangedKey, 0);
        $object->setData($valueChangedKey, 0);

        return $this;
    }

    /**
     * After Save Attribute manipulation
     *
     * @param Mage_Catalog_Model_Product $object
     * @return $this
     */
    #[\Override]
    public function afterSave($object): static
    {
        $websiteId  = Mage::app()->getStore($object->getStoreId())->getWebsiteId();
        $isGlobal   = $this->getAttribute()->isScopeGlobal() || $websiteId == 0;

        $priceRows = $object->getData($this->getAttribute()->getName());
        if (empty($priceRows)) {
            if ($isGlobal) {
                $this->_getResource()->deletePriceData($object->getId());
            } else {
                $this->_getResource()->deletePriceData($object->getId(), $websiteId);
            }
            return $this;
        }

        $old = [];
        $new = [];

        // prepare original data for compare
        $origGroupPrices = $object->getOrigData($this->getAttribute()->getName());
        if (!is_array($origGroupPrices)) {
            $origGroupPrices = [];
        }
        foreach ($origGroupPrices as $data) {
            if ($data['website_id'] > 0 || ($data['website_id'] == '0' && $isGlobal)) {
                $key = implode('-', array_merge(
                    [$data['website_id'], $data['cust_group']],
                    $this->_getAdditionalUniqueFields($data),
                ));
                $old[$key] = $data;
            }
        }

        // prepare data for save
        foreach ($priceRows as $data) {
            $hasEmptyData = array_any($this->_getAdditionalUniqueFields($data), fn($field) => empty($field));
            if ($hasEmptyData || !isset($data['cust_group']) || !empty($data['delete'])) {
                continue;
            }
            if ($this->getAttribute()->isScopeGlobal() && $data['website_id'] > 0) {
                continue;
            }
            if (!$isGlobal && (int) $data['website_id'] == 0) {
                continue;
            }

            $key = implode('-', array_merge(
                [$data['website_id'], $data['cust_group']],
                $this->_getAdditionalUniqueFields($data),
            ));

            $useForAllGroups = $data['cust_group'] == Mage_Customer_Model_Group::CUST_GROUP_ALL;
            $customerGroupId = $useForAllGroups ? 0 : $data['cust_group'];

            $new[$key] = array_merge([
                'website_id'        => $data['website_id'],
                'all_groups'        => $useForAllGroups ? 1 : 0,
                'customer_group_id' => $customerGroupId,
                'value'             => $data['price'],
                'is_percent'        => $data['is_percent'] ?? 0,
            ], $this->_getAdditionalUniqueFields($data));
        }

        $delete = array_diff_key($old, $new);
        $insert = array_diff_key($new, $old);
        $update = array_intersect_key($new, $old);

        $isChanged  = false;
        $productId  = $object->getId();

        if (!empty($delete)) {
            foreach ($delete as $data) {
                $this->_getResource()->deletePriceData($productId, null, $data['price_id']);
                $isChanged = true;
            }
        }

        if (!empty($insert)) {
            foreach ($insert as $data) {
                $price = new \Maho\DataObject($data);
                $price->setEntityId($productId);
                $this->_getResource()->savePriceData($price);

                $isChanged = true;
            }
        }

        if (!empty($update)) {
            foreach ($update as $k => $v) {
                if ($old[$k]['price'] != $v['value'] || $old[$k]['is_percent'] != $v['is_percent']) {
                    $price = new \Maho\DataObject([
                        'value_id'   => $old[$k]['price_id'],
                        'value'      => $v['value'],
                        'is_percent' => $v['is_percent'],
                    ]);
                    $this->_getResource()->savePriceData($price);

                    $isChanged = true;
                }
            }
        }

        if ($isChanged) {
            $valueChangedKey = $this->getAttribute()->getName() . '_changed';
            $object->setData($valueChangedKey, 1);
        }

        return $this;
    }
}
