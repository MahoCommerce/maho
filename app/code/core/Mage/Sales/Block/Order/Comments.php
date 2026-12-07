<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

class Mage_Sales_Block_Order_Comments extends Mage_Core_Block_Template
{
    /**
     * Current entity (model instance) with getCommentsCollection() method
     */
    protected ?Mage_Sales_Model_Abstract $_entity = null;

    /**
     * Current comments collection
     */
    protected ?Mage_Sales_Model_Resource_Order_Comment_Collection_Abstract $_commentCollection = null;

    /**
     * Sets comments parent model instance
     *
     * @return $this
     */
    public function setEntity(Mage_Sales_Model_Abstract $entity): static
    {
        $this->_entity = $entity;
        $this->_commentCollection = null; // Changing model and resource model can lead to change of comment collection
        return $this;
    }

    /**
     * Gets comments parent model instance
     *
     * @return Mage_Sales_Model_Abstract
     */
    public function getEntity(): ?Mage_Sales_Model_Abstract
    {
        return $this->_entity;
    }

    /**
     * Initialize model comments and return comment collection
     */
    public function getComments(): Mage_Sales_Model_Resource_Order_Comment_Collection_Abstract
    {
        if (is_null($this->_commentCollection)) {
            $entity = $this->getEntity();
            if ($entity instanceof Mage_Sales_Model_Order_Invoice) {
                $collectionClass = 'sales/order_invoice_comment_collection';
            } elseif ($entity instanceof Mage_Sales_Model_Order_Creditmemo) {
                $collectionClass = 'sales/order_creditmemo_comment_collection';
            } elseif ($entity instanceof Mage_Sales_Model_Order_Shipment) {
                $collectionClass = 'sales/order_shipment_comment_collection';
            } else {
                Mage::throwException(Mage::helper('sales')->__('Invalid entity model'));
            }

            $commentCollection = Mage::getResourceModel($collectionClass);
            $this->_commentCollection = $commentCollection;
            $this->_commentCollection->setParentFilter($entity)
               ->setCreatedAtOrder()
               ->addVisibleOnFrontFilter();
        }

        return $this->_commentCollection;
    }

    /**
     * Returns whether there are comments to show on frontend
     */
    public function hasComments(): bool
    {
        return $this->getComments()->count() > 0;
    }
}
