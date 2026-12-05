<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 * One group price or tier price of the product, as the price attribute of the product holds it.
 * - website_id: the website of the price, 0 for all websites
 * - cust_group: the customer group ID
 * - price_qty: the quantity from which a tier price applies, only in a tier price
 * @phpstan-type PriceRow array{website_id: DbValue, cust_group: DbValue, price: DbValue, price_qty?: DbValue, ...<string, DbValue|bool>}
 */
abstract class Mage_Adminhtml_Block_Catalog_Product_Edit_Tab_Price_Group_Abstract extends Mage_Adminhtml_Block_Widget implements \Maho\Data\Form\Element\Renderer\RendererInterface
{
    /**
     * Form element instance
     *
     * @var \Maho\Data\Form\Element\AbstractElement
     */
    protected $_element;

    /**
     * The code of each customer group, by group ID
     *
     * @var array<int, ?string>|null
     */
    protected ?array $_customerGroups = null;

    /**
     * The name and base currency of each website that the price rows can use, by website ID
     *
     * @var array<int, array{name: ?string, currency: string}>|null
     */
    protected ?array $_websites = null;

    /**
     * Retrieve current product instance
     *
     * @return Mage_Catalog_Model_Product
     */
    public function getProduct()
    {
        return Mage::registry('product');
    }

    /**
     * Render HTML
     *
     * @return string
     */
    #[\Override]
    public function render(\Maho\Data\Form\Element\AbstractElement $element)
    {
        $this->setElement($element);
        return $this->toHtml();
    }

    /**
     * Set form element instance
     *
     * @return $this
     */
    public function setElement(\Maho\Data\Form\Element\AbstractElement $element)
    {
        $this->_element = $element;
        return $this;
    }

    /**
     * Retrieve form element instance
     *
     * @return \Maho\Data\Form\Element\AbstractElement
     */
    public function getElement()
    {
        return $this->_element;
    }

    /**
     * Prepare group price values
     *
     * @return array<array-key, array{website_id: DbValue, cust_group: DbValue, price: DbValue, price_qty?: DbValue, readonly: bool, ...<string, DbValue|bool>}> the price rows of the product, each with readonly true when the admin cannot change it
     */
    public function getValues(): array
    {
        $values = [];
        $data = $this->getElement()->getValue();

        if (is_array($data)) {
            $values = $this->_sortValues($data);
        }

        foreach ($values as &$value) {
            $value['readonly'] = ($value['website_id'] == 0)
                && $this->isShowWebsiteColumn()
                && !$this->isAllowChangeWebsite();
        }

        return $values;
    }

    /**
     * Sort values
     *
     * @param array<array-key, PriceRow> $data
     * @return array<array-key, PriceRow>
     */
    protected function _sortValues(array $data): array
    {
        return $data;
    }

    /**
     * Retrieve allowed customer groups
     *
     * @return array<int, ?string> the code of each customer group, by group ID
     */
    public function getCustomerGroups(): array
    {
        if ($this->_customerGroups === null) {
            if (!$this->isModuleEnabled('Mage_Customer', 'catalog')) {
                return [];
            }
            $collection = Mage::getModel('customer/group')->getCollection();
            $this->_customerGroups = $this->_getInitialCustomerGroups();

            foreach ($collection as $item) {
                /** @var Mage_Customer_Model_Group $item */
                $this->_customerGroups[$item->getId()] = $item->getCustomerGroupCode();
            }
        }

        return $this->_customerGroups;
    }

    /**
     * Return the code of the customer group $groupId, or null when the block does not show this group
     */
    public function getCustomerGroupCode(int $groupId): ?string
    {
        return $this->getCustomerGroups()[$groupId] ?? null;
    }

    /**
     * Retrieve list of initial customer groups
     *
     * @return array<int, string> the groups that the form offers before the customer groups, such as all groups, by group ID
     */
    protected function _getInitialCustomerGroups(): array
    {
        return [];
    }

    /**
     * Retrieve number of websites
     *
     * @return int
     */
    public function getWebsiteCount()
    {
        return count($this->getWebsites());
    }

    /**
     * Show website column and switcher for group price table
     *
     * @return bool
     */
    public function isMultiWebsites()
    {
        return !Mage::app()->isSingleStoreMode();
    }

    /**
     * Retrieve allowed for edit websites
     *
     * @return array<int, array{name: ?string, currency: string}> the name and the base currency of each website, by website ID
     */
    public function getWebsites(): array
    {
        if (!is_null($this->_websites)) {
            return $this->_websites;
        }

        $this->_websites = [
            0 => [
                'name' => Mage::helper('catalog')->__('All Websites'),
                'currency' => Mage::app()->getBaseCurrencyCode(),
            ],
        ];

        if (!$this->isScopeGlobal() && $this->getProduct()->getStoreId()) {
            /** @var Mage_Core_Model_Website $website */
            $website = Mage::app()->getStore($this->getProduct()->getStoreId())->getWebsite();

            $this->_websites[$website->getId()] = [
                'name' => $website->getName(),
                'currency' => $website->getBaseCurrencyCode(),
            ];
        } elseif (!$this->isScopeGlobal()) {
            $websites = Mage::app()->getWebsites(false);
            $productWebsiteIds  = $this->getProduct()->getWebsiteIds();
            foreach ($websites as $website) {
                if (!in_array($website->getId(), $productWebsiteIds)) {
                    continue;
                }
                $this->_websites[$website->getId()] = [
                    'name' => $website->getName(),
                    'currency' => $website->getBaseCurrencyCode(),
                ];
            }
        }

        return $this->_websites;
    }

    /**
     * Retrieve default value for customer group
     *
     * @return int
     */
    public function getDefaultCustomerGroup()
    {
        return Mage_Customer_Model_Group::CUST_GROUP_ALL;
    }

    /**
     * Retrieve default value for website
     *
     * @return int
     */
    public function getDefaultWebsite()
    {
        if ($this->isShowWebsiteColumn() && !$this->isAllowChangeWebsite()) {
            return Mage::app()->getStore($this->getProduct()->getStoreId())->getWebsiteId();
        }
        return 0;
    }

    /**
     * Retrieve 'add group price item' button HTML
     *
     * @return string
     */
    public function getAddButtonHtml()
    {
        $this->getChild('add_button')->setData('aria_labelledby', $this->getElement()->getHtmlId() . '-label');
        return $this->getChildHtml('add_button');
    }

    /**
     * Retrieve customized price column header
     *
     * @param string $default
     * @return string
     */
    public function getPriceColumnHeader($default)
    {
        if ($this->hasData('price_column_header')) {
            return $this->getData('price_column_header');
        }
        return $default;
    }

    /**
     * Retrieve customized price column header
     *
     * @param string $default
     * @return string
     */
    public function getPriceValidation($default)
    {
        if ($this->hasData('price_validation')) {
            return $this->getData('price_validation');
        }
        return $default;
    }

    /**
     * Retrieve Group Price entity attribute
     *
     * @return Mage_Catalog_Model_Resource_Eav_Attribute
     */
    public function getAttribute()
    {
        return $this->getElement()->getEntityAttribute();
    }

    /**
     * Check group price attribute scope is global
     *
     * @return bool
     */
    public function isScopeGlobal()
    {
        return $this->getAttribute()->isScopeGlobal();
    }

    /**
     * Show group prices grid website column
     *
     * @return bool
     */
    public function isShowWebsiteColumn()
    {
        if ($this->isScopeGlobal() || Mage::app()->isSingleStoreMode()) {
            return false;
        }
        return true;
    }

    /**
     * Check is allow change website value for combination
     *
     * @return bool
     */
    public function isAllowChangeWebsite()
    {
        if (!$this->isShowWebsiteColumn() || $this->getProduct()->getStoreId()) {
            return false;
        }
        return true;
    }
}
