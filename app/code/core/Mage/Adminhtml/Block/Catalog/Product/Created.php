<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Catalog_Product_Created extends Mage_Adminhtml_Block_Widget
{
    protected ?Mage_Catalog_Model_Product $_configurableProduct = null;
    protected ?Mage_Catalog_Model_Product $_product = null;

    public function __construct()
    {
        parent::__construct();
        $this->setTemplate('catalog/product/created.phtml');
    }

    #[\Override]
    protected function _prepareLayout(): static
    {
        $this->setChild(
            'close_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label'   => Mage::helper('catalog')->__('Close Window'),
                    'onclick' => 'addProduct(true)',
                ]),
        );
        return $this;
    }

    public function getCloseButtonHtml(): string
    {
        return $this->getChildHtml('close_button');
    }

    public function getProductId(): int
    {
        return (int) $this->getRequest()->getParam('id');
    }

    /**
     * Identifies edit mode of popup
     */
    public function isEdit(): bool
    {
        return (bool) $this->getRequest()->getParam('edit');
    }

    /**
     * Retrieve serialized json with configurable attributes values of simple
     */
    public function getAttributesJson(): string
    {
        $result = [];
        foreach ($this->getAttributes() as $attribute) {
            $value = $this->getProduct()->getAttributeText($attribute->getAttributeCode());

            $result[] = [
                'label'         => $value,
                'value_index'   => $this->getProduct()->getData($attribute->getAttributeCode()),
                'attribute_id'  => $attribute->getId(),
            ];
        }

        return Mage::helper('core')->jsonEncode($result);
    }

    /**
     * @return array<int, Mage_Eav_Model_Entity_Attribute_Abstract> the attributes, by attribute ID or as a list
     */
    public function getAttributes(): array
    {
        if ($this->getConfigurableProduct()->getId()) {
            /** @var Mage_Catalog_Model_Product_Type_Configurable $productType */
            $productType = $this->getConfigurableProduct()->getTypeInstance(true);
            return $productType->getUsedProductAttributes($this->getConfigurableProduct());
        }

        $attributes = [];

        $attributesIds = $this->getRequest()->getParam('required');
        if ($attributesIds) {
            $attributesIds = explode(',', $attributesIds);
            foreach ($attributesIds as $attributeId) {
                $attribute = $this->getProduct()->getTypeInstance(true)->getAttributeById($attributeId, $this->getProduct());
                if (!$attribute) {
                    continue;
                }
                $attributes[] = $attribute;
            }
        }

        return $attributes;
    }

    /**
     * Retrieve configurable product for created/edited simple
     *
     * @return Mage_Catalog_Model_Product
     */
    public function getConfigurableProduct(): ?\Mage_Catalog_Model_Product
    {
        $this->_configurableProduct ??= Mage::getModel('catalog/product')
            ->setStore(0)
            ->load($this->getRequest()->getParam('product'));
        return $this->_configurableProduct;
    }

    /**
     * Retrieve product
     *
     * @return Mage_Catalog_Model_Product
     */
    public function getProduct(): ?\Mage_Catalog_Model_Product
    {
        $this->_product ??= Mage::getModel('catalog/product')
            ->setStore(0)
            ->load($this->getRequest()->getParam('id'));
        return $this->_product;
    }
}
