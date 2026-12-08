<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Weee
 */

/**
 * @extends Mage_Catalog_Model_Product_Attribute_Backend_Price<Mage_Catalog_Model_Product>
 */
class Mage_Weee_Model_Attribute_Backend_Weee_Tax extends Mage_Catalog_Model_Product_Attribute_Backend_Price
{
    public static function getBackendModelName(): string
    {
        return 'weee/attribute_backend_weee_tax';
    }

    /**
     * Retrieve resource model
     */
    protected function _getResource(): Mage_Weee_Model_Resource_Attribute_Backend_Weee_Tax
    {
        $resource = Mage::getResourceSingleton(self::getBackendModelName());
        if (!$resource instanceof Mage_Weee_Model_Resource_Attribute_Backend_Weee_Tax) {
            throw new Mage_Core_Exception('Invalid Weee tax resource model');
        }
        return $resource;
    }

    /**
     * Validate data
     *
     * @param   Mage_Catalog_Model_Product $object
     * @return  $this
     */
    #[\Override]
    public function validate(Maho\DataObject $object): static
    {
        $taxes = $object->getData($this->getAttribute()->getName());
        if (empty($taxes)) {
            return $this;
        }
        $dup = [];

        foreach ($taxes as $tax) {
            if (!empty($tax['delete'])) {
                continue;
            }

            $state = $tax['state'] ?? '*';
            $key1 = implode('-', [$tax['website_id'], $tax['country'], $state]);

            if (!empty($dup[$key1])) {
                Mage::throwException(
                    Mage::helper('catalog')->__('Duplicate website, country and state tax found.'),
                );
            }
            $dup[$key1] = 1;
        }
        return $this;
    }

    /**
     * Assign WEEE taxes to product data
     *
     * @param   Mage_Catalog_Model_Product $object
     * @return  $this
     */
    #[\Override]
    public function afterLoad(Maho\DataObject $object): static
    {
        $data = $this->_getResource()->loadProductData($object, $this->getAttribute());

        // Lazy: the pair is loop-invariant, and a product with no global row needs no lookup
        $rate = false;
        foreach (array_keys($data) as $i) {
            if ($data[$i]['website_id'] == 0) {
                if ($rate === false) {
                    $rate = Mage::helper('directory')->getRateOrWarn(
                        Mage::app()->getStore()->getBaseCurrencyCode(),
                        Mage::app()->getBaseCurrencyCode(),
                        'weee tax values',
                    );
                }
                if ($rate !== null) {
                    $data[$i]['website_value'] = $data[$i]['value'] / $rate;
                } else {
                    unset($data[$i]);
                }
            } else {
                $data[$i]['website_value'] = $data[$i]['value'];
            }
        }
        $object->setData($this->getAttribute()->getName(), $data);
        return $this;
    }

    /**
     * @param Mage_Catalog_Model_Product $object
     * @return $this
     */
    #[\Override]
    public function afterSave(Maho\DataObject $object): static
    {
        $orig = $object->getOrigData($this->getAttribute()->getName());
        $current = $object->getData($this->getAttribute()->getName());
        if ($orig == $current) {
            return $this;
        }

        $this->_getResource()->deleteProductData($object, $this->getAttribute());
        $taxes = $object->getData($this->getAttribute()->getName());

        if (!is_array($taxes)) {
            return $this;
        }

        foreach ($taxes as $tax) {
            if (empty($tax['price']) || empty($tax['country']) || !empty($tax['delete'])) {
                continue;
            }

            if (isset($tax['state']) && $tax['state']) {
                $state = $tax['state'];
            } else {
                $state = '*';
            }

            $data = [];
            $data['website_id']   = $tax['website_id'];
            $data['country']      = $tax['country'];
            $data['state']        = $state;
            $data['value']        = $tax['price'];
            $data['attribute_id'] = $this->getAttribute()->getId();

            $this->_getResource()->insertProductData($object, $data);
        }

        return $this;
    }

    /**
     * @param Mage_Catalog_Model_Product $object
     */
    #[\Override]
    public function afterDelete(Maho\DataObject $object): static
    {
        $this->_getResource()->deleteProductData($object, $this->getAttribute());
        return $this;
    }

    #[\Override]
    public function getTable(): string
    {
        return $this->_getResource()->getTable('weee/tax');
    }
}
