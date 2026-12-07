<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogIndex
 */

declare(strict_types=1);

/**
 * Index data retriever factory
 *
 * @package    Mage_CatalogIndex
 *
 * @method Mage_CatalogIndex_Model_Resource_Retreiver _getResource()
 * @method Mage_CatalogIndex_Model_Resource_Retreiver getResource()
 */
class Mage_CatalogIndex_Model_Retreiver extends Mage_Core_Model_Abstract
{
    public const int CHILDREN_FOR_TIERS = 1;
    public const int CHILDREN_FOR_PRICES = 2;
    public const int CHILDREN_FOR_ATTRIBUTES = 3;

    /**
     * Customer group cache
     */
    protected ?Mage_Customer_Model_Resource_Group_Collection $_customerGroups = null;

    /**
     * Retriever model names cache
     *
     * @var array<string, string>
     */
    protected array $_retreivers = [];

    /**
     * Retriever factory init, load retriever settings
     */
    #[\Override]
    protected function _construct(): void
    {
        $config = Mage::getConfig()->getNode('global/catalog/product/type')->asArray();
        foreach ($config as $type => $data) {
            if (isset($data['index_data_retreiver'])) {
                $this->_retreivers[$type] = $data['index_data_retreiver'];
            }
        }

        $this->_init('catalogindex/retreiver');
    }

    /**
     * Returns data retriever model by specified product type
     *
     * @throws Mage_Core_Exception
     */
    public function getRetreiver(string $type): Mage_CatalogIndex_Model_Data_Abstract
    {
        if (isset($this->_retreivers[$type])) {
            $retreiver = Mage::getSingleton($this->_retreivers[$type]);
            if ($retreiver instanceof Mage_CatalogIndex_Model_Data_Abstract) {
                return $retreiver;
            }
        }
        Mage::throwException("Data retreiver for '{$type}' is not defined");
    }

    /**
     * Return customer group collection
     */
    public function getCustomerGroups(): Mage_Customer_Model_Resource_Group_Collection
    {
        $this->_customerGroups ??= Mage::getModel('customer/group')->getCollection();
        return $this->_customerGroups;
    }

    /**
     * Return product ids sorted by type
     *
     * @param list<int> $products the product IDs
     * @return array<string, list<int>> the product IDs by product type
     */
    public function assignProductTypes(array $products): array
    {
        $flat = $this->_getResource()->getProductTypes($products);
        $result = [];
        foreach ($flat as $one) {
            $result[(string) $one['type']][] = (int) $one['id'];
        }
        return $result;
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
