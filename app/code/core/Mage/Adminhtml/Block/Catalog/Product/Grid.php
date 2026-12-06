<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2021-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

use Mage_Adminhtml_Block_Widget_Grid_Massaction_Abstract as MassAction;

/**
 * Adminhtml customer grid block
 *
 * @package    Mage_Adminhtml
 *
 * @method Mage_Catalog_Model_Resource_Product_Collection getCollection()
 */
class Mage_Adminhtml_Block_Catalog_Product_Grid extends Mage_Adminhtml_Block_Widget_Grid
{
    public function __construct()
    {
        parent::__construct();
        $this->setId('productGrid');
        $this->setDefaultSort('entity_id');
        $this->setSaveParametersInSession(true);
        $this->setUseAjax();
        $this->setVarNameFilter('product_filter');
    }

    protected function _getStore(): Mage_Core_Model_Store
    {
        $storeId = (int) $this->getRequest()->getParam('store', 0);
        return Mage::app()->getStore($storeId);
    }

    #[\Override]
    protected function _prepareCollection(): static
    {
        $store = $this->_getStore();
        $collection = Mage::getModel('catalog/product')->getCollection()
            ->addAttributeToSelect('sku')
            ->addAttributeToSelect('name')
            ->addAttributeToSelect('attribute_set_id')
            ->addAttributeToSelect('type_id');

        if ($this->isModuleEnabled('Mage_CatalogInventory', 'catalog')) {
            $collection->joinField(
                'qty',
                'cataloginventory/stock_item',
                'qty',
                'product_id=entity_id',
                '{{table}}.stock_id=1',
                'left',
            );
        }
        if ($store->getId()) {
            //$collection->setStoreId($store->getId());
            $adminStore = Mage_Core_Model_App::ADMIN_STORE_ID;
            $collection->addStoreFilter($store);
            $collection->joinAttribute(
                'name',
                'catalog_product/name',
                'entity_id',
                null,
                'left',
                $adminStore,
            );
            $collection->joinAttribute(
                'custom_name',
                'catalog_product/name',
                'entity_id',
                null,
                'left',
                $store->getId(),
            );
            $collection->joinAttribute(
                'status',
                'catalog_product/status',
                'entity_id',
                null,
                'left',
                $store->getId(),
            );
            $collection->joinAttribute(
                'visibility',
                'catalog_product/visibility',
                'entity_id',
                null,
                'left',
                $store->getId(),
            );
            $collection->joinAttribute(
                'price',
                'catalog_product/price',
                'entity_id',
                null,
                'left',
                $store->getId(),
            );
        } else {
            $collection->addAttributeToSelect('price');
            $collection->joinAttribute('status', 'catalog_product/status', 'entity_id', null, 'left');
            $collection->joinAttribute('visibility', 'catalog_product/visibility', 'entity_id', null, 'left');
        }

        $this->setCollection($collection);

        parent::_prepareCollection();
        $this->getCollection()->addWebsiteNamesToResult();
        return $this;
    }

    #[\Override]
    protected function _addColumnFilterToCollection(Mage_Adminhtml_Block_Widget_Grid_Column $column): static
    {
        if ($this->getCollection()) {
            if ($column->getId() === 'websites') {
                $this->getCollection()->joinField(
                    'websites',
                    'catalog/product_website',
                    'website_id',
                    'product_id=entity_id',
                    null,
                    'left',
                );
            }
        }
        return parent::_addColumnFilterToCollection($column);
    }

    /**
     * @throws Mage_Core_Exception
     * @throws Mage_Core_Model_Store_Exception
     */
    #[\Override]
    protected function _prepareColumns()
    {
        $this->addColumn(
            'entity_id',
            [
                'header' => Mage::helper('catalog')->__('ID'),
                'index' => 'entity_id',
            ],
        );
        $this->addColumn(
            'name',
            [
                'header' => Mage::helper('catalog')->__('Name'),
                'width' => '300px',
                'index' => 'name',
            ],
        );

        $store = $this->_getStore();
        if ($store->getId()) {
            $this->addColumn(
                'custom_name',
                [
                    'header' => Mage::helper('catalog')->__('Name in %s', $this->escapeHtml($store->getName())),
                    'index' => 'custom_name',
                ],
            );
        }

        $this->addColumn(
            'type',
            [
                'header' => Mage::helper('catalog')->__('Type'),
                'width' => '150px',
                'index' => 'type_id',
                'type'  => 'options',
                'options' => Mage::getSingleton('catalog/product_type')->getOptionArray(),
            ],
        );

        $sets = Mage::getResourceModel('eav/entity_attribute_set_collection')
            ->setEntityTypeFilter(Mage::getModel('catalog/product')->getResource()->getTypeId())
            ->setOrder('attribute_set_name', 'asc')
            ->load()
            ->toOptionHash();

        $this->addColumn(
            'set_name',
            [
                'header' => Mage::helper('catalog')->__('Attrib. Set Name'),
                'width' => '150px',
                'index' => 'attribute_set_id',
                'type'  => 'options',
                'options' => $sets,
            ],
        );

        $this->addColumn(
            'sku',
            [
                'header' => Mage::helper('catalog')->__('SKU'),
                'width' => '150px',
                'index' => 'sku',
            ],
        );

        $store = $this->_getStore();
        $this->addColumn(
            'price',
            [
                'type'          => 'price',
                'currency_code' => $store->getBaseCurrency()->getCode(),
            ],
        );

        if ($this->isModuleEnabled('Mage_CatalogInventory', 'catalog')) {
            $this->addColumn(
                'qty',
                [
                    'header' => Mage::helper('catalog')->__('Qty'),
                    'width' => '100px',
                    'type'  => 'number',
                    'index' => 'qty',
                ],
            );
        }

        $this->addColumn(
            'visibility',
            [
                'header' => Mage::helper('catalog')->__('Visibility'),
                'width' => '60px',
                'align' => 'center',
                'index' => 'visibility',
                'type'  => 'options',
                'options' => Mage::getModel('catalog/product_visibility')->getOptionArray(),
                'renderer' => 'adminhtml/widget_grid_column_renderer_iconoptions',
                'filter' => 'adminhtml/widget_grid_column_filter_iconoptions',
                'icons' => [
                    Mage_Catalog_Model_Product_Visibility::VISIBILITY_NOT_VISIBLE => ['icons' => ['eye-off']],
                    Mage_Catalog_Model_Product_Visibility::VISIBILITY_IN_CATALOG  => ['icons' => ['layout-grid']],
                    Mage_Catalog_Model_Product_Visibility::VISIBILITY_IN_SEARCH   => ['icons' => ['search']],
                    Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH        => ['icons' => ['layout-grid', 'search']],
                ],
            ],
        );

        $this->addColumn(
            'status',
            [
                'header' => Mage::helper('catalog')->__('Status'),
                'width' => '60px',
                'align' => 'center',
                'index' => 'status',
                'type'  => 'options',
                'options' => Mage::getSingleton('catalog/product_status')->getOptionArray(),
                'renderer' => 'adminhtml/widget_grid_column_renderer_iconoptions',
                'filter' => 'adminhtml/widget_grid_column_filter_iconoptions',
                'icons' => [
                    Mage_Catalog_Model_Product_Status::STATUS_ENABLED  => ['icons' => ['circle'], 'variant' => 'filled', 'class' => 'grid-icon-value--on'],
                    Mage_Catalog_Model_Product_Status::STATUS_DISABLED => ['icons' => ['circle'], 'variant' => 'filled', 'class' => 'grid-icon-value--off'],
                ],
            ],
        );

        if (!Mage::app()->isSingleStoreMode()) {
            $this->addColumn(
                'websites',
                [
                    'header' => Mage::helper('catalog')->__('Websites'),
                    'width' => '100px',
                    'sortable'  => false,
                    'index'     => 'websites',
                    'type'      => 'options',
                    'options'   => Mage::getModel('core/website')->getCollection()->toOptionHash(),
                ],
            );
        }

        $this->addColumn(
            'action',
            [
                'type'      => 'action',
                'getter'     => 'getId',
                'actions'   => [
                    [
                        'caption' => Mage::helper('catalog')->__('Edit'),
                        'url'     => [
                            'base' => '*/*/edit',
                            'params' => ['store' => $this->getRequest()->getParam('store')],
                        ],
                        'field'   => 'id',
                    ],
                ],

                'index'     => 'stores',
            ],
        );

        if ($this->isModuleEnabled('Mage_Rss', 'catalog')
            && Mage::helper('rss')->isRssAdminCatalogNotifyStockEnabled()
        ) {
            $this->addRssList('rss/catalog/notifystock', Mage::helper('catalog')->__('Notify Low Stock RSS'));
        }

        return parent::_prepareColumns();
    }

    /**
     * @return $this
     */
    #[\Override]
    protected function _prepareMassaction(): static
    {
        $this->setMassactionIdField('entity_id');
        $this->getMassactionBlock()->setFormFieldName('product');

        $this->getMassactionBlock()->addItem(MassAction::DELETE, [
            'label' => Mage::helper('catalog')->__('Delete'),
            'url'  => $this->getUrl('*/*/massDelete'),
        ]);

        $statuses = Mage::getSingleton('catalog/product_status')->getOptionArray();

        array_unshift($statuses, ['label' => '', 'value' => '']);
        $this->getMassactionBlock()->addItem(MassAction::STATUS, [
            'label' => Mage::helper('catalog')->__('Change status'),
            'url'  => $this->getUrl('*/*/massStatus', ['_current' => true]),
            'additional' => [
                'visibility' => [
                    'name' => 'status',
                    'type' => 'select',
                    'class' => 'required-entry',
                    'label' => Mage::helper('catalog')->__('Status'),
                    'values' => $statuses,
                ],
            ],
        ]);

        if ($this->isAllowed('catalog/update_attributes')) {
            $this->getMassactionBlock()->addItem(MassAction::ATTRIBUTES, [
                'label' => Mage::helper('catalog')->__('Update Attributes'),
                'url'   => $this->getUrl('*/catalog_product_action_attribute/edit', ['_current' => true]),
            ]);
        }

        if ($this->isAllowed('catalog/attributes/sets')) {
            $this->getMassactionBlock()->addItem(MassAction::CHANGE_ATTRIBUTE_SET, [
                'confirm' => Mage::helper('catalog')->__('Changing the attribute set may result in data loss for attributes that do not exist in the new set. Are you sure?'),
                'label' => Mage::helper('catalog')->__('Change Attribute Set'),
                'url'   => $this->getUrl('*/catalog_product_action_set/save', ['_current' => true]),
                'additional' => [
                    'visibility' => [
                        'name' => 'attribute_set',
                        'type' => 'select',
                        'class' => 'required-entry',
                        'label' => Mage::helper('catalog')->__('Attribute Set'),
                        'values' => Mage::getResourceModel('eav/entity_attribute_set_collection')
                            ->setEntityTypeFilter(Mage::getModel('catalog/product')->getResource()->getTypeId())
                            ->setOrder('attribute_set_name', \Maho\Data\Collection::SORT_ORDER_ASC)
                            ->toOptionArray(),
                    ],
                ],
            ]);
        }

        Mage::dispatchEvent('adminhtml_catalog_product_grid_prepare_massaction', ['block' => $this]);
        return $this;
    }

    /**
     * @return string
     */
    #[\Override]
    public function getGridUrl()
    {
        return $this->getUrl('*/*/grid', ['_current' => true]);
    }

    #[\Override]
    public function getRowUrl(\Maho\DataObject $row): string
    {
        return $this->getUrl('*/*/edit', [
            'store' => $this->getRequest()->getParam('store'),
            'id' => $row->getId()]);
    }
}
