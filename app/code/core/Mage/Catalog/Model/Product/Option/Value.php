<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * @method Mage_Catalog_Model_Resource_Product_Option_Value_Collection getCollection()
 * @method Mage_Catalog_Model_Resource_Product_Option_Value _getResource()
 * @method Mage_Catalog_Model_Resource_Product_Option_Value getResource()
 */
class Mage_Catalog_Model_Product_Option_Value extends Mage_Core_Model_Abstract
{
    protected array $_values = [];

    protected ?Mage_Catalog_Model_Product $_product = null;

    protected ?\Mage_Catalog_Model_Product_Option $_option = null;

    #[\Override]
    protected function _construct()
    {
        $this->_init('catalog/product_option_value');
    }

    /**
     * @param array $value
     * @return $this
     */
    public function addValue($value)
    {
        $this->_values[] = $value;
        return $this;
    }

    /**
     * @return array
     */
    public function getValues()
    {
        return $this->_values;
    }

    /**
     * @param array $values
     * @return $this
     */
    public function setValues($values)
    {
        $this->_values = $values;
        return $this;
    }

    /**
     * @return $this
     */
    public function unsetValues()
    {
        $this->_values = [];
        return $this;
    }

    /**
     * @return $this
     */
    public function setOption(Mage_Catalog_Model_Product_Option $option)
    {
        $this->_option = $option;
        return $this;
    }

    /**
     * @return $this
     */
    public function unsetOption()
    {
        $this->_option = null;
        return $this;
    }

    /**
     * @return Mage_Catalog_Model_Product_Option
     */
    public function getOption()
    {
        return $this->_option;
    }

    /**
     * @param Mage_Catalog_Model_Product $product
     * @return $this
     */
    public function setProduct($product)
    {
        $this->_product = $product;
        return $this;
    }

    /**
     * @return Mage_Catalog_Model_Product
     */
    public function getProduct()
    {
        $this->_product ??= $this->getOption()->getProduct();
        return $this->_product;
    }

    /**
     * @return $this
     * @throws Exception
     */
    public function saveValues()
    {
        $this->checkValueIds($this->getValues());
        foreach ($this->getValues() as $value) {
            $this->setData($value)
                ->setData('option_id', $this->getOption()->getId())
                ->setData('store_id', $this->getOption()->getStoreId());

            if ($this->getData('option_type_id') == '-1') {//change to 0
                $this->unsetData('option_type_id');
            } else {
                $this->setId($this->getData('option_type_id'));
            }

            if ($this->getData('is_delete') == '1') {
                if ($this->getId()) {
                    $this->deleteValues($this->getId());
                    $this->delete();
                }
            } else {
                $this->save();
            }
        }//eof foreach()
        return $this;
    }

    /**
     * Refuse the rows of $values whose option_type_id is a value of another option. saveValues() updates or deletes
     * the value that option_type_id names, so the check runs on all the rows before the first save. An
     * option_type_id that names no value goes to the save, as before.
     *
     * @param array<mixed> $values the rows of setValues()
     * @throws Mage_Core_Exception
     */
    protected function checkValueIds(array $values): void
    {
        $valueIds = [];
        foreach ($values as $value) {
            $valueId = is_array($value) ? ($value['option_type_id'] ?? null) : null;
            if (in_array($valueId, [null, false, '', 0, '0', -1, '-1'], true)) {
                continue;
            }
            if (!is_scalar($valueId)) {
                throw new Mage_Core_Exception(Mage::helper('catalog')->__('Invalid custom option(s).'));
            }
            $valueIds[] = $valueId;
        }
        if ($valueIds === []) {
            return;
        }

        $optionId = (int) $this->getOption()->getId();
        foreach ($this->getResource()->getOptionIdsByValueIds($valueIds) as $valueId => $ownerId) {
            if ($ownerId !== $optionId) {
                throw new Mage_Core_Exception(
                    Mage::helper('catalog')->__('The custom option value with ID "%s" belongs to another option.', $valueId),
                );
            }
        }
    }

    /**
     * Return price. If $flag is true and price is percent
     *  return converted percent to price
     *
     * @param bool $flag
     * @return float|int
     */
    public function getPrice($flag = false)
    {
        $price = Mage::helper('catalog')->deriveOptionPrice($this, $this->getPriceStoreId() ?? $this->getStoreId());
        if ($flag && $this->getPriceType() == 'percent') {
            $basePrice = $this->getOption()->getProduct()->getFinalPrice();
            return $basePrice * ($price / 100);
        }
        return $price;
    }

    /**
     * @return Mage_Catalog_Model_Resource_Product_Option_Value_Collection
     */
    public function getValuesCollection(Mage_Catalog_Model_Product_Option $option)
    {
        return Mage::getResourceModel('catalog/product_option_value_collection')
            ->addFieldToFilter('option_id', $option->getId())
            ->getValues($option->getStoreId());
    }

    /**
     * @param array $optionIds
     * @param int $optionId
     * @param int $storeId
     * @return Mage_Catalog_Model_Resource_Product_Option_Value_Collection
     */
    public function getValuesByOption($optionIds, $optionId, $storeId)
    {
        return Mage::getResourceModel('catalog/product_option_value_collection')
            ->addFieldToFilter('option_id', $optionId)
            ->getValuesByOption($optionIds, $storeId);
    }

    /**
     * @param int|string $optionId
     * @return $this
     */
    public function deleteValue($optionId)
    {
        $this->getResource()->deleteValue($optionId);
        return $this;
    }

    /**
     * @param int $optionTypeId
     * @return $this
     */
    public function deleteValues($optionTypeId)
    {
        $this->getResource()->deleteValues($optionTypeId);
        return $this;
    }

    /**
     * Prepare array of option values for duplicate
     *
     * @return array
     */
    public function prepareValueForDuplicate()
    {
        $this->setOptionId(null);
        $this->setOptionTypeId(null);

        return $this->__toArray();
    }

    /**
     * Duplicate product options value
     *
     * @param int $oldOptionId
     * @param int $newOptionId
     * @return $this
     */
    public function duplicate($oldOptionId, $newOptionId)
    {
        $this->getResource()->duplicate($this, $oldOptionId, $newOptionId);
        return $this;
    }

    public function getOptionId(): ?int
    {
        $value = $this->getData('option_id');
        return $value === null ? null : (int) $value;
    }

    public function setOptionId(?int $value): static
    {
        return $this->setData('option_id', $value);
    }

    public function getOptionTypeId(): ?int
    {
        $value = $this->getData('option_type_id');
        return $value === null ? null : (int) $value;
    }

    public function setOptionTypeId(?int $value): static
    {
        return $this->setData('option_type_id', $value);
    }

    public function getPriceType(): ?string
    {
        $value = $this->getData('price_type');
        return $value === null ? null : (string) $value;
    }

    public function getSku(): ?string
    {
        $value = $this->getData('sku');
        return $value === null ? null : (string) $value;
    }

    public function setSku(?string $value): static
    {
        return $this->setData('sku', $value);
    }

    public function getSortOrder(): ?int
    {
        $value = $this->getData('sort_order');
        return $value === null ? null : (int) $value;
    }

    public function setSortOrder(?int $value): static
    {
        return $this->setData('sort_order', $value);
    }

    public function getStorePrice(): ?float
    {
        $value = $this->getData('store_price');
        return $value === null ? null : (float) $value;
    }

    public function getStoreTitle(): ?string
    {
        $value = $this->getData('store_title');
        return $value === null ? null : (string) $value;
    }

    public function getTitle(): ?string
    {
        $value = $this->getData('title');
        return $value === null ? null : (string) $value;
    }

}
