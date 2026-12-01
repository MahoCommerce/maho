<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Sales_Order_EditController extends Mage_Adminhtml_Sales_Order_CreateController
{
    /**
     * ACL resource
     * @see Mage_Adminhtml_Controller_Action::_isAllowed()
     */
    public const ADMIN_RESOURCE = 'sales/order/actions/edit';

    /**
     * Start edit order initialization
     */
    #[\Override]
    #[Maho\Config\Route('/admin/sales_order_edit/start')]
    public function startAction(): void
    {
        $this->_getSession()->clear();
        $orderId = $this->getRequest()->getParam('order_id');
        $order = Mage::getModel('sales/order')->load($orderId);

        if (!$order->getId()) {
            $this->_redirect('*/sales_order/');
            return;
        }

        try {
            if (!$order->canEdit()) {
                Mage::throwException(Mage::helper('sales')->__('This order cannot be edited.'));
            }

            $this->_getSession()->setUseOldShippingMethod(true);
            $this->_getOrderCreateModel()->initFromOrder($order);
            $this->_redirect('*/*');
        } catch (Mage_Core_Exception $e) {
            Mage::getSingleton('adminhtml/session')->addError($e->getMessage());
            $this->_redirect('*/sales_order/view', ['order_id' => $orderId]);
        } catch (Exception $e) {
            Mage::getSingleton('adminhtml/session')->addException($e, $e->getMessage());
            $this->_redirect('*/sales_order/view', ['order_id' => $orderId]);
        }
    }

    /**
     * Index page
     */
    #[\Override]
    #[Maho\Config\Route('/admin/sales_order_edit/index')]
    public function indexAction(): void
    {
        $this->_title($this->__('Sales'))->_title($this->__('Orders'))->_title($this->__('Edit Order'));
        $this->loadLayout();

        $this->_initSession()
            ->_setActiveMenu('sales/order')
            ->renderLayout();
    }

    /**
     * Cancel the edit and open the order. The index of this controller needs an edit in progress.
     */
    #[\Override]
    #[Maho\Config\Route('/admin/sales_order_edit/cancel')]
    public function cancelAction(): void
    {
        $orderId = (int) $this->_getSession()->getOrderId();
        $this->_getSession()->clear();
        if ($orderId !== 0) {
            $this->_redirect('*/sales_order/view', ['order_id' => $orderId]);
            return;
        }
        $this->_redirect('*/sales_order/');
    }

    /**
     * Check the Edit permission for every action. The parent maps its actions to Create and Reorder.
     *
     * The quote actions of the parent are an edit only while an edit that startAction() began is in
     * progress, for the customer and the store of that edit. Without one, they create an order, which
     * this controller does not allow. A reorder belongs to the create controller.
     */
    #[\Override]
    protected function _isAllowed(): bool
    {
        $action = strtolower($this->getRequest()->getActionName());
        if ($action === 'reorder' || !Mage::getSingleton('admin/session')->isAllowed(self::ADMIN_RESOURCE)) {
            return false;
        }

        if ($action === 'loadblock' && !$this->_isLoadBlockAllowed()) {
            return false;
        }

        if (in_array($action, ['start', 'cancel'], true)) {
            return true;
        }

        return $this->_isOrderEditInProgress() && $this->_isRequestForEditedOrder();
    }
}
