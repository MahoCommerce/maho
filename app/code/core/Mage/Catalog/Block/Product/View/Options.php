<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

/**
 * @phpstan-type OptionRender array{block: string, template: string, renderer: Mage_Core_Block_Abstract|null}
 */
class Mage_Catalog_Block_Product_View_Options extends Mage_Core_Block_Template
{
    /**
     * @var Mage_Catalog_Model_Product
     */
    protected $_product;

    /** @var array<string, OptionRender> */
    protected array $_optionRenders = [];

    public function __construct()
    {
        parent::__construct();
        $this->addOptionRenderer(
            'default',
            'catalog/product_view_options_type_default',
            'catalog/product/view/options/type/default.phtml',
        );
    }

    /**
     * Retrieve product object
     *
     * @return Mage_Catalog_Model_Product
     */
    public function getProduct()
    {
        if (!$this->_product) {
            if (Mage::registry('current_product')) {
                $this->_product = Mage::registry('current_product');
            } else {
                $this->_product = Mage::getSingleton('catalog/product');
            }
        }
        return $this->_product;
    }

    /**
     * Set product object
     */
    #[\Override]
    public function setProduct(?Mage_Catalog_Model_Product $product = null): static
    {
        $this->_product = $product;
        return $this;
    }

    /**
     * Add option renderer to renderers array
     */
    public function addOptionRenderer(string $type, string $block, string $template): static
    {
        $this->_optionRenders[$type] = [
            'block' => $block,
            'template' => $template,
            'renderer' => null,
        ];
        return $this;
    }

    /**
     * Get option render by given type
     *
     * @return OptionRender
     */
    public function getOptionRender(string $type): array
    {
        return $this->_optionRenders[$type] ?? $this->_optionRenders['default'];
    }

    /**
     * @param string $type
     * @return string
     */
    public function getGroupOfOption($type)
    {
        $group = Mage::getSingleton('catalog/product_option')->getGroupByType($type);

        return $group == '' ? 'default' : $group;
    }

    /**
     * Get product options
     *
     * @return array<int, Mage_Catalog_Model_Product_Option>
     */
    public function getOptions(): array
    {
        return $this->getProduct()->getOptions();
    }

    /**
     * @return bool
     */
    public function hasOptions()
    {
        if ($this->getOptions()) {
            return true;
        }
        return false;
    }

    /**
     * Get price configuration
     *
     * @return array{price: float, oldPrice: float, priceValue: float|int, type: ?string, excludeTax: float, includeTax: float}
     */
    protected function _getPriceConfiguration(Mage_Catalog_Model_Product_Option_Value|Mage_Catalog_Model_Product_Option $option): array
    {
        $data = [];
        $data['price']      = Mage::helper('core')->currency($option->getPrice(true), false, false);
        $data['oldPrice']   = Mage::helper('core')->currency($option->getPrice(false), false, false);
        $data['priceValue'] = $option->getPrice(false);
        $data['type']       = $option->getPriceType();
        $data['excludeTax'] = Mage::helper('tax')->getPrice($option->getProduct(), $data['price'], false);
        $data['includeTax'] = Mage::helper('tax')->getPrice($option->getProduct(), $data['price'], true);
        return $data;
    }

    /**
     * Get json representation of
     *
     * @return string
     */
    public function getJsonConfig()
    {
        $config = [];

        foreach ($this->getOptions() as $option) {
            /** @var Mage_Catalog_Model_Product_Option $option */
            if ($option->getGroupByType() == Mage_Catalog_Model_Product_Option::OPTION_GROUP_SELECT) {
                $_tmpPriceValues = [];
                foreach ($option->getValues() as $value) {
                    $id = $value->getId();
                    $_tmpPriceValues[$id] = $this->_getPriceConfiguration($value);
                }
                $priceValue = $_tmpPriceValues;
            } else {
                $priceValue = $this->_getPriceConfiguration($option);
            }
            $config[$option->getId()] = $priceValue;
        }

        return Mage::helper('core')->jsonEncode($config);
    }

    /**
     * Get option html block
     *
     * @return string
     */
    public function getOptionHtml(Mage_Catalog_Model_Product_Option $option)
    {
        $renderer = $this->getOptionRender(
            $this->getGroupOfOption($option->getType()),
        );
        $renderer['renderer'] ??= $this->getLayout()->createBlock($renderer['block'])
            ->setTemplate($renderer['template']);
        return $renderer['renderer']
            ->setProduct($this->getProduct())
            ->setOption($option)
            ->toHtml();
    }
}
