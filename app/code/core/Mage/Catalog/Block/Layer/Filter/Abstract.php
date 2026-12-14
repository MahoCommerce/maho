<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * Catalog layer filter abstract
 *
 * @package    Mage_Catalog
 */
abstract class Mage_Catalog_Block_Layer_Filter_Abstract extends Mage_Core_Block_Template
{
    /**
     * Catalog Layer Filter model
     */
    protected ?Mage_Catalog_Model_Layer_Filter_Abstract $_filter = null;

    /**
     * Filter Model Name
     */
    protected ?string $_filterModelName = null;

    /**
     * Whether to display product count for layer navigation items
     */
    protected ?bool $_displayProductCount = null;

    /**
     * Initialize filter template
     */
    public function __construct()
    {
        parent::__construct();
        $this->setTemplate('catalog/layer/filter.phtml');
    }

    /**
     * Initialize filter model object
     */
    public function init(): Mage_Catalog_Block_Layer_Filter_Abstract
    {
        $this->_initFilter();
        return $this;
    }

    /**
     * Init filter model object
     *
     * @throws \RuntimeException
     */
    protected function _initFilter(): Mage_Catalog_Block_Layer_Filter_Abstract
    {
        if (!$this->_filterModelName) {
            Mage::throwException(Mage::helper('catalog')->__('Filter model name must be declared.'));
        }
        $filter = Mage::getModel($this->_filterModelName);
        if (!$filter instanceof Mage_Catalog_Model_Layer_Filter_Abstract) {
            throw new \RuntimeException("Model {$this->_filterModelName} is not a layer filter model.");
        }
        $filter->setLayer($this->getLayer());
        $this->_filter = $filter;
        $this->_prepareFilter();

        $this->_filter->apply($this->getRequest(), $this);
        return $this;
    }

    /**
     * Prepare filter process
     */
    protected function _prepareFilter(): Mage_Catalog_Block_Layer_Filter_Abstract
    {
        return $this;
    }

    /**
     * Retrieve name of the filter block
     */
    public function getName(): ?string
    {
        return $this->_filter->getName();
    }

    /**
     * Retrieve filter items
     *
     * @return list<Mage_Catalog_Model_Layer_Filter_Item>
     */
    public function getItems(): array
    {
        return $this->_filter->getItems();
    }

    /**
     * Retrieve filter items count
     */
    public function getItemsCount(): int
    {
        return $this->_filter->getItemsCount();
    }

    /**
     * Getter for $_displayProductCount
     */
    public function shouldDisplayProductCount(): bool
    {
        $this->_displayProductCount ??= Mage::helper('catalog')->shouldDisplayProductCountOnLayer();
        return $this->_displayProductCount;
    }

    /**
     * Retrieve block html
     */
    public function getHtml(): string
    {
        return parent::_toHtml();
    }

    public function getRequestVar(): string
    {
        return (string) $this->_filter->getRequestVar();
    }

    /**
     * The current URL, without the query string. A GET form puts the query
     * parameters in hidden fields, so the action must not carry them too.
     */
    public function getFormAction(): string
    {
        $url = Mage::getUrl('*/*/*', ['_current' => true, '_use_rewrite' => true]);
        return explode('?', $url, 2)[0];
    }

    /**
     * Query parameters that the filter form keeps, except this filter and the page.
     *
     * @return array<string, mixed>
     */
    public function getPreservedParams(): array
    {
        $params = $this->getRequest()->getQuery();
        unset($params[$this->getRequestVar()], $params['p']);

        return $params;
    }

    public function isMultipleSelect(): bool
    {
        return $this->_filter->isMultipleSelect();
    }

    public function isReverse(): bool
    {
        return $this->_filter instanceof Mage_Catalog_Model_Layer_Filter_Abstract && $this->_filter->isReverse();
    }

    public function getDisplayMode(): string
    {
        return $this->_filter->getDisplayMode();
    }

    public function getLayer(): Mage_Catalog_Model_Layer
    {
        $layer = $this->getData('layer');
        if (!$layer instanceof Mage_Catalog_Model_Layer) {
            $layer = Mage::getSingleton('catalog/layer');
        }

        return $layer;
    }

    /**
     * @return list<int|string>
     */
    public function getAppliedValues(): array
    {
        return $this->_filter->getAppliedValues();
    }

    public function getAttributeModel(): ?Mage_Eav_Model_Entity_Attribute
    {
        return $this->getData('attribute_model');
    }
}
