<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Block_Sales_Order_View_Tab_Shipments extends Mage_Adminhtml_Block_Widget_Grid implements Mage_Adminhtml_Block_Widget_Tab_Interface
{
    public function __construct()
    {
        parent::__construct();
        $this->setId('order_shipments');
        $this->setUseAjax();
    }

    /**
     * Retrieve collection class
     */
    protected function _getCollectionClass(): string
    {
        return 'sales/order_shipment_grid_collection';
    }

    /**
     * @throws \RuntimeException
     */
    #[\Override]
    protected function _prepareCollection(): static
    {
        $collection = Mage::getResourceModel($this->_getCollectionClass());
        if (!$collection instanceof Mage_Sales_Model_Resource_Order_Collection_Abstract) {
            throw new \RuntimeException("Collection {$this->_getCollectionClass()} is not an order collection.");
        }
        $collection->addFieldToSelect('entity_id')
            ->addFieldToSelect('created_at')
            ->addFieldToSelect('increment_id')
            ->addFieldToSelect('total_qty')
            ->addFieldToSelect('shipping_name')
            ->addFieldToSelect('shipment_status')
            ->setOrderFilter($this->getOrder())
        ;
        $this->setCollection($collection);
        return parent::_prepareCollection();
    }

    #[\Override]
    protected function _prepareColumns(): static
    {
        $this->addColumn('increment_id', [
            'header' => Mage::helper('sales')->__('Shipment #'),
            'index' => 'increment_id',
        ]);

        $this->addColumn('shipping_name', [
            'header' => Mage::helper('sales')->__('Ship to Name'),
            'index' => 'shipping_name',
        ]);

        $this->addColumn('created_at', [
            'header' => Mage::helper('sales')->__('Date Shipped'),
            'index' => 'created_at',
            'type' => 'datetime',
        ]);

        $this->addColumn('shipment_status', [
            'header'  => Mage::helper('sales')->__('Status'),
            'index'   => 'shipment_status',
            'type'    => 'options',
            'options' => Mage_Sales_Model_Order_Shipment::getStatuses(),
        ]);

        $this->addColumn('total_qty', [
            'header' => Mage::helper('sales')->__('Total Qty'),
            'index' => 'total_qty',
            'type'  => 'number',
        ]);

        return parent::_prepareColumns();
    }

    /**
     * Retrieve order model instance
     *
     * @return Mage_Sales_Model_Order
     */
    public function getOrder(): ?Mage_Sales_Model_Order
    {
        return Mage::registry('current_order');
    }

    #[\Override]
    public function getRowUrl(\Maho\DataObject $row): string
    {
        return $this->getUrl(
            '*/sales_order_shipment/view',
            [
                'shipment_id' => $row->getId(),
                'order_id'  => $row->getOrderId(),
            ],
        );
    }

    #[\Override]
    public function getGridUrl(): string
    {
        return $this->getUrl('*/*/shipments', ['_current' => true]);
    }

    #[\Override]
    public function getTabLabel(): string
    {
        return Mage::helper('sales')->__('Shipments');
    }

    #[\Override]
    public function getTabTitle(): string
    {
        return Mage::helper('sales')->__('Shipments');
    }

    #[\Override]
    public function canShowTab(): bool
    {
        if ($this->getOrder()->getIsVirtual()) {
            return false;
        }
        return Mage::getSingleton('admin/session')->isAllowed('sales/shipment');
    }

    #[\Override]
    public function isHidden(): bool
    {
        return false;
    }
}
