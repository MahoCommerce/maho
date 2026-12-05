<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_System_Convert_Gui_Edit_Tab_Wizard extends Mage_Adminhtml_Block_Widget_Container
{
    protected ?Mage_Adminhtml_Model_System_Store $_storeModel = null;
    /** @var array<string, array<int|string, string>> the result of getAttributes(), by entity type */
    protected array $_attributes = [];
    protected ?string $_addMapButtonHtml = null;
    protected ?string $_removeMapButtonHtml = null;
    protected ?string $_shortDateFormat = null;

    /**
     * @var array<string, string>|null the name of each store view, by store code
     */
    protected ?array $_filterStores = null;

    /**
     * Mage_Adminhtml_Block_System_Convert_Gui_Edit_Tab_Wizard constructor.
     */
    public function __construct()
    {
        parent::__construct();
        $this->setTemplate('system/convert/profile/wizard.phtml');
    }

    /**
     * @return $this
     */
    #[\Override]
    protected function _prepareLayout()
    {
        if ($head = $this->getLayout()->getBlock('head')) {
            $head->setCanLoadCalendarJs(true);
        }
        return $this;
    }

    /**
     * @return array<int|string, string> the label of each attribute, by attribute code, with '' for no choice
     */
    public function getAttributes(string $entityType): array
    {
        if (!isset($this->_attributes[$entityType])) {
            $attributes = [];
            switch ($entityType) {
                case 'product':
                    $attributes = Mage::getSingleton('catalog/convert_parser_product')
                        ->getExternalAttributes();
                    break;

                case 'customer':
                    $attributes = Mage::getSingleton('customer/convert_parser_customer')
                        ->getExternalAttributes();
                    break;
            }

            $attributes = ['' => $this->__('Choose an attribute')] + $attributes;
            $this->_attributes[$entityType] = $attributes;
        }
        return $this->_attributes[$entityType];
    }

    /**
     * @param string $key
     * @param string $default
     * @param string|null $defaultNew
     * @return string
     */
    public function getValue($key, $default = '', $defaultNew = null)
    {
        if ($defaultNew !== null) {
            if ($this->getProfileId() == 0) {
                $default = $defaultNew;
            }
        }

        $value = $this->getData($key);
        return $this->escapeHtml($value !== null && (string) $value !== '' ? $value : $default);
    }

    /**
     * @param string $key
     * @param string|bool|int $value
     * @return string
     */
    public function getSelected($key, $value)
    {
        return $this->getData($key) == $value ? 'selected="selected"' : '';
    }

    public function getChecked(string $key): string
    {
        return $this->getData($key) ? 'checked="checked"' : '';
    }

    /**
     * @return array<int, string> the database field of each mapping row of the profile, by row
     */
    public function getMappings(string $entityType): array
    {
        $maps = $this->getData('gui_data/map/' . $entityType . '/db');
        return $maps ?: [];
    }

    /**
     * @return string
     */
    public function getAddMapButtonHtml()
    {
        if (!$this->_addMapButtonHtml) {
            $this->_addMapButtonHtml = $this->getLayout()->createBlock('adminhtml/widget_button')->setType('button')
                ->setClass('add')->setLabel($this->__('Add'))
                ->setOnclick('addFieldMapping()')->toHtml();
        }
        return $this->_addMapButtonHtml;
    }

    /**
     * @return string
     */
    public function getRemoveMapButtonHtml()
    {
        if (!$this->_removeMapButtonHtml) {
            $this->_removeMapButtonHtml = $this->getLayout()->createBlock('adminhtml/widget_button')->setType('button')
                ->setClass('delete')->setLabel($this->__('Remove'))
                ->setOnclick('removeFieldMapping(this)')->toHtml();
        }
        return $this->_removeMapButtonHtml;
    }

    /**
     * @return array<int|string, string> the label of each product type, by type code, with '' for any type
     */
    public function getProductTypeFilterOptions(): array
    {
        $options = Mage::getSingleton('catalog/product_type')->getOptionArray();
        $options = ['' => $this->__('Any Type')] + $options;
        return $options;
    }

    /**
     * @return array<int|string, string> the name of each attribute set, by attribute set ID, with '' for any set
     */
    public function getProductAttributeSetFilterOptions(): array
    {
        $options = Mage::getResourceModel('eav/entity_attribute_set_collection')
            ->setEntityTypeFilter(Mage::getModel('catalog/product')->getResource()->getTypeId())
            ->load()
            ->toOptionHash();

        $opt = ['' => $this->__('Any Attribute Set')];
        if ($options) {
            foreach ($options as $index => $value) {
                $opt[$index] = $value;
            }
        }
        return $opt;
    }

    /**
     * @return array<int|string, string> the label of each visibility, by visibility value, with '' for any visibility
     */
    public function getProductVisibilityFilterOptions(): array
    {
        $options = Mage::getSingleton('catalog/product_visibility')->getOptionArray();
        $options = ['' => $this->__('Any Visibility')] + $options;
        return $options;
    }

    /**
     * @return array<int|string, string> the label of each status, by status value, with '' for any status
     */
    public function getProductStatusFilterOptions(): array
    {
        $options = Mage::getSingleton('catalog/product_status')->getOptionArray();
        $options = ['' => $this->__('Any Status')] + $options;
        return $options;
    }

    /**
     * @return array<string, string> the name of each store view, by store code
     */
    public function getStoreFilterOptions(): array
    {
        if (!$this->_filterStores) {
            $this->_filterStores = [];
            foreach (Mage::getConfig()->getNode('stores')->children() as $storeNode) {
                $this->_filterStores[$storeNode->getName()] = (string) $storeNode->system->store->name;
            }
        }
        return $this->_filterStores;
    }

    /**
     * @return array<int|string, string> the code of each customer group, by group ID, with '' for any group
     */
    public function getCustomerGroupFilterOptions(): array
    {
        $options = Mage::getResourceModel('customer/group_collection')
            ->addFieldToFilter('customer_group_id', ['gt' => 0])
            ->load()
            ->toOptionHash();

        $options = ['' => $this->__('Any Group')] + $options;
        return $options;
    }

    /**
     * @return list<array{value: string, label: string, title?: ?string}>
     */
    public function getCountryFilterOptions(): array
    {
        $options = Mage::getResourceModel('directory/country_collection')
            ->load()->toOptionArray(false);
        array_unshift($options, ['value' => '', 'label' => Mage::helper('adminhtml')->__('All countries')]);
        return $options;
    }

    /**
     * Retrieve system store model
     *
     * @return Mage_Adminhtml_Model_System_Store
     */
    protected function _getStoreModel()
    {
        $this->_storeModel ??= Mage::getSingleton('adminhtml/system_store');
        return $this->_storeModel;
    }

    /**
     * @return array<Mage_Core_Model_Website>
     */
    public function getWebsiteCollection(): array
    {
        return $this->_getStoreModel()->getWebsiteCollection();
    }

    /**
     * @return array<Mage_Core_Model_Store_Group>
     */
    public function getGroupCollection(): array
    {
        return $this->_getStoreModel()->getGroupCollection();
    }

    /**
     * @return array<Mage_Core_Model_Store>
     */
    public function getStoreCollection(): array
    {
        return $this->_getStoreModel()->getStoreCollection();
    }

    /**
     * @return string
     */
    public function getShortDateFormat()
    {
        if (!$this->_shortDateFormat) {
            $this->_shortDateFormat = Mage::app()->getLocale()->getDateFormat(
                Mage_Core_Model_Locale::FORMAT_TYPE_SHORT,
            );
        }
        return $this->_shortDateFormat;
    }
}
