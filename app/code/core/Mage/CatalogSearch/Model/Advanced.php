<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogSearch
 */

declare(strict_types=1);

/**
 * Catalog advanced search model
 *
 * @package    Mage_CatalogSearch
 *
 * @method Mage_CatalogSearch_Model_Resource_Advanced getResource()
 * @method Mage_CatalogSearch_Model_Resource_Advanced_Collection getCollection()
 *
 * The value of one field of the advanced search form: a text, the selected option IDs, or a range with the
 * keys from, to and currency
 * @phpstan-type SearchValue string|array<int|string, string>
 * One line of the summary of an advanced search, with these keys.
 * - name: the label of the attribute
 * - value: the text of the value, or the labels of the selected options
 * @phpstan-type SearchCriteria array{name: ?string, value: string|false|array<int|string, string>}
 */
class Mage_CatalogSearch_Model_Advanced extends Mage_Core_Model_Abstract
{
    /**
     * User friendly search criteria list
     *
     * @var list<SearchCriteria>
     */
    protected array $_searchCriterias = [];

    /**
     * Current search engine
     *
     * @var object|Mage_CatalogSearch_Model_Resource_Fulltext_Engine
     */
    protected $_engine;

    /**
     * Found products collection
     *
     * @var Mage_CatalogSearch_Model_Resource_Advanced_Collection|null
     */
    protected $_productCollection;

    #[\Override]
    protected function _construct(): void
    {
        $this->_getEngine();
        $this->_init('catalogsearch/advanced');
    }

    /**
     * @return Mage_CatalogSearch_Model_Resource_Fulltext_Engine|object
     */
    protected function _getEngine()
    {
        if ($this->_engine == null) {
            $this->_engine = Mage::helper('catalogsearch')->getEngine();
        }

        return $this->_engine;
    }

    #[\Override]
    protected function _getResource()
    {
        $resourceName = $this->_engine->getResourceName();
        if ($resourceName) {
            $this->_resourceName = $resourceName;
        }
        return parent::_getResource();
    }

    /**
     * Retrieve array of attributes used in advanced search
     *
     * @return Mage_Catalog_Model_Resource_Product_Attribute_Collection
     */
    public function getAttributes()
    {
        /** @var Mage_Catalog_Model_Resource_Product_Attribute_Collection $attributes */
        $attributes = $this->getData('attributes');
        if (is_null($attributes)) {
            $product = Mage::getModel('catalog/product');
            $attributes = Mage::getResourceModel('catalog/product_attribute_collection')
                ->addHasOptionsFilter()
                ->addDisplayInAdvancedSearchFilter()
                ->addStoreLabel(Mage::app()->getStore()->getId())
                ->setOrder('main_table.attribute_id', 'asc')
                ->load();
            foreach ($attributes as $attribute) {
                $attribute->setEntity($product->getResource());
            }
            $this->setData('attributes', $attributes);
        }
        return $attributes;
    }

    /**
     * Add advanced search filters to product collection
     *
     * @param array<int|string, SearchValue> $values
     */
    public function addFilters(array $values): static
    {
        $attributes     = $this->getAttributes();
        $hasConditions  = false;
        $allConditions  = [];

        foreach ($attributes as $attribute) {
            /** @var Mage_Catalog_Model_Resource_Eav_Attribute $attribute */
            if (!isset($values[$attribute->getAttributeCode()])) {
                continue;
            }
            $value = $values[$attribute->getAttributeCode()];
            if (!is_array($value)) {
                $value = trim($value);
            }

            if ($attribute->getAttributeCode() === 'price') {
                if (!is_array($value)) {
                    $value = [];
                }
                $value['from'] = isset($value['from']) ? trim($value['from']) : '';
                $value['to'] = isset($value['to']) ? trim($value['to']) : '';
                if (is_numeric($value['from']) || is_numeric($value['to'])) {
                    if (!empty($value['currency'])) {
                        $currency = is_string($value['currency']) ? $value['currency'] : '';
                        $rate = $currency === '' ? null : Mage::helper('directory')->getRate(
                            Mage::app()->getStore()->getBaseCurrencyCode(),
                            $currency,
                        );
                        // Unchecked, the range would silently match every price
                        if ($rate === null) {
                            Mage::throwException(Mage::helper('catalogsearch')->__(
                                'Prices cannot be searched in %s: there is no exchange rate for it.',
                                Mage::helper('core')->escapeHtml($currency),
                            ));
                        }
                    } else {
                        $rate = 1;
                    }
                    if ($this->_getResource()
                        ->addRatedPriceFilter(
                            $this->getProductCollection(),
                            $attribute,
                            $value,
                            $rate,
                        )
                    ) {
                        $hasConditions = true;
                        $this->_addSearchCriteria($attribute, $value);
                    }
                }
            } elseif ($attribute->isIndexable()) {
                if (!is_string($value) || strlen($value) != 0) {
                    if ($this->_getResource()
                        ->addIndexableAttributeModifiedFilter(
                            $this->getProductCollection(),
                            $attribute,
                            $value,
                        )
                    ) {
                        $hasConditions = true;
                        $this->_addSearchCriteria($attribute, $value);
                    }
                }
            } else {
                $condition = $this->_getResource()->prepareCondition($attribute, $value, $this->getProductCollection());
                if ($condition === false) {
                    continue;
                }

                $this->_addSearchCriteria($attribute, $value);

                $table = $attribute->getBackend()->getTable();
                if ($attribute->getBackendType() == 'static') {
                    $attributeId = $attribute->getAttributeCode();
                } else {
                    $attributeId = $attribute->getId();
                }
                $allConditions[$table][$attributeId] = $condition;
            }
        }
        if ($allConditions) {
            $this->getProductCollection()->addFieldsToFilter($allConditions);
        } elseif (!$hasConditions) {
            Mage::throwException(Mage::helper('catalogsearch')->__('Please specify at least one search term.'));
        }

        return $this;
    }

    /**
     * Add data about search criteria to object state
     *
     * @param SearchValue $value
     */
    protected function _addSearchCriteria(Mage_Eav_Model_Entity_Attribute $attribute, string|array $value): static
    {
        $name = $attribute->getStoreLabel();

        if (is_array($value)) {
            if (isset($value['from']) && isset($value['to'])) {
                if (!empty($value['from']) || !empty($value['to'])) {
                    if (isset($value['currency'])) {
                        $currencyModel = Mage::getModel('directory/currency')->load($value['currency']);
                        $from = $currencyModel->format((float) $value['from'], [], false);
                        $to = $currencyModel->format((float) $value['to'], [], false);
                    } else {
                        $currencyModel = null;
                    }

                    if ((string) $value['from'] !== '' && (string) $value['to'] !== '') {
                        $value = sprintf(
                            '%s - %s',
                            ($currencyModel ? $from : $value['from']),
                            ($currencyModel ? $to : $value['to']),
                        );
                    } elseif ((string) $value['from'] !== '') {
                        // and more
                        $value = Mage::helper('catalogsearch')->__('%s and greater', ($currencyModel ? $from : $value['from']));
                    } elseif ((string) $value['to'] !== '') {
                        // to
                        $value = Mage::helper('catalogsearch')->__('up to %s', ($currencyModel ? $to : $value['to']));
                    }
                } else {
                    return $this;
                }
            }
        }

        if (($attribute->getFrontendInput() == 'select' || $attribute->getFrontendInput() == 'multiselect')
            && is_array($value)
        ) {
            foreach ($value as $key => $val) {
                $value[$key] = $attribute->getSource()->getOptionText($val);

                if (is_array($value[$key])) {
                    $value[$key] = implode(', ', $value[$key]);
                }
            }
            $value = implode(', ', $value);
        } elseif ($attribute->getFrontendInput() == 'select' || $attribute->getFrontendInput() == 'multiselect') {
            $value = $attribute->getSource()->getOptionText($value);
            if (is_array($value)) {
                $value = implode(', ', $value);
            }
        } elseif ($attribute->getFrontendInput() == 'boolean') {
            $value = $value == 1
                ? Mage::helper('catalogsearch')->__('Yes')
                : Mage::helper('catalogsearch')->__('No');
        }

        $this->_searchCriterias[] = ['name' => $name, 'value' => $value];
        return $this;
    }

    /**
     * Returns prepared search criteria in text
     *
     * @return list<SearchCriteria>
     */
    public function getSearchCriterias(): array
    {
        return $this->_searchCriterias;
    }

    /**
     * Retrieve advanced search product collection
     *
     * @return Mage_CatalogSearch_Model_Resource_Advanced_Collection
     */
    public function getProductCollection()
    {
        if (is_null($this->_productCollection)) {
            /** @var Mage_CatalogSearch_Model_Resource_Advanced_Collection $collection */
            $collection = $this->_engine->getAdvancedResultCollection();
            $this->prepareProductCollection($collection);
            $this->_productCollection = $collection;
        }

        return $this->_productCollection;
    }

    /**
     * Prepare product collection
     *
     * @param Mage_CatalogSearch_Model_Resource_Advanced_Collection $collection
     * @return $this
     * @throws Mage_Core_Model_Store_Exception
     */
    public function prepareProductCollection($collection): static
    {
        $collection->addAttributeToSelect(Mage::getSingleton('catalog/config')->getProductAttributes())
            ->setStore(Mage::app()->getStore())
            ->addPriceData()
            ->addTaxPercents()
            ->addStoreFilter()
            ->setVisibility(Mage_Catalog_Model_Product_Visibility::getVisibleInSearchIds())
            ->addAttributeToFilter('status', [
                'in' => Mage::getSingleton('catalog/product_status')->getVisibleStatusIds(),
            ]);

        return $this;
    }

    public function getAttributeSetId(): ?int
    {
        $value = $this->getData('attribute_set_id');
        return $value === null ? null : (int) $value;
    }

    public function setAttributeSetId(?int $value): static
    {
        return $this->setData('attribute_set_id', $value);
    }

    public function getEntityTypeId(): ?int
    {
        $value = $this->getData('entity_type_id');
        return $value === null ? null : (int) $value;
    }

    public function setEntityTypeId(?int $value): static
    {
        return $this->setData('entity_type_id', $value);
    }

    public function getHasOptions(): ?bool
    {
        $value = $this->getData('has_options');
        return $value === null ? null : (bool) $value;
    }

    public function setHasOptions(?bool $value = true): static
    {
        return $this->setData('has_options', $value);
    }

    public function getRequiredOptions(): ?bool
    {
        $value = $this->getData('required_options');
        return $value === null ? null : (bool) $value;
    }

    public function setRequiredOptions(?bool $value = true): static
    {
        return $this->setData('required_options', $value);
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

    public function getTypeId(): ?string
    {
        $value = $this->getData('type_id');
        return $value === null ? null : (string) $value;
    }

    public function setTypeId(?string $value): static
    {
        return $this->setData('type_id', $value);
    }

    public function getUpdatedAt(): ?string
    {
        $value = $this->getData('updated_at');
        return $value === null ? null : (string) $value;
    }

}
