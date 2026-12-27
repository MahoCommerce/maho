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
     * Label of a filter item, as HTML
     */
    public function getItemLabelHtml(Mage_Catalog_Model_Layer_Filter_Item $item): string
    {
        return (string) $this->escapeHtml($item->getLabel());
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

    public function isExcluding(): bool
    {
        return $this->_filter?->isExcluding() ?? false;
    }

    public function getAttributeModel(): ?Mage_Eav_Model_Entity_Attribute
    {
        return $this->getData('attribute_model');
    }
}
