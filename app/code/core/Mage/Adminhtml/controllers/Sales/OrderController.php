<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2016-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Sales_OrderController extends Mage_Adminhtml_Controller_Action
{
    /**
     * Array of actions which can be processed without secret key validation
     *
     * @var array
     */
    #[\Override]
    protected $_publicActions = ['view', 'index'];

    /**
     * Additional initialization
     */
    #[\Override]
    protected function _construct()
    {
        $this->setUsedModuleName('Mage_Sales');
    }

    /**
     * Init layout, menu and breadcrumb
     *
     * @return $this
     */
    protected function _initAction()
    {
        $this->loadLayout()
            ->_setActiveMenu('sales/order')
            ->_addBreadcrumb($this->__('Sales'), $this->__('Sales'))
            ->_addBreadcrumb($this->__('Orders'), $this->__('Orders'));
        return $this;
    }

    /**
     * Initialize order model instance
     *
     * @return Mage_Sales_Model_Order | false
     */
    protected function _initOrder()
    {
        $id = $this->getRequest()->getParam('order_id');
        $order = Mage::getModel('sales/order')->load($id);

        if (!$order->getId()) {
            $this->_getSession()->addError($this->__('This order no longer exists.'));
            $this->_redirect('*/*/');
            $this->setFlag('', self::FLAG_NO_DISPATCH, true);
            return false;
        }
        Mage::register('sales_order', $order);
        Mage::register('current_order', $order);
        return $order;
    }

    /**
     * Orders grid
     */
    #[Maho\Config\Route('/admin/sales_order/index')]
    public function indexAction(): void
    {
        $this->_title($this->__('Sales'))->_title($this->__('Orders'));

        $this->_initAction()
            ->renderLayout();
    }

    /**
     * Order grid
     */
    #[Maho\Config\Route('/admin/sales_order/grid')]
    public function gridAction(): void
    {
        $this->loadLayout(false);
        $this->renderLayout();
    }

    /**
     * View order detale
     */
    #[Maho\Config\Route('/admin/sales_order/view')]
    public function viewAction(): void
    {
        $this->_title($this->__('Sales'))->_title($this->__('Orders'));

        $order = $this->_initOrder();
        if ($order) {
            $isActionsNotPermitted = $order->getActionFlag(
                Mage_Sales_Model_Order::ACTION_FLAG_PRODUCTS_PERMISSION_DENIED,
            );
            if ($isActionsNotPermitted) {
                $this->_getSession()->addError($this->__('You don\'t have permissions to manage this order because of one or more products are not permitted for your website.'));
            }

            $this->_initAction();

            $this->_title(sprintf('#%s', $order->getRealOrderId()));

            $this->renderLayout();
        }
    }

    /**
     * Notify user
     */
    #[Maho\Config\Route('/admin/sales_order/email')]
    public function emailAction(): void
    {
        if ($order = $this->_initOrder()) {
            try {
                // FIX. Enable re-sending again - http://magento.stackexchange.com/a/37690/78
                $order->setEmailSent(false);
                $order->sendNewOrderEmail();
                $historyItem = Mage::getResourceModel('sales/order_status_history_collection')
                    ->getUnnotifiedForInstance($order, Mage_Sales_Model_Order::HISTORY_ENTITY_NAME);
                if ($historyItem) {
                    $historyItem->setIsCustomerNotified(1);
                    $historyItem->save();
                }
                $this->_getSession()->addSuccess($this->__('The order email has been sent.'));
            } catch (Mage_Core_Exception $e) {
                $this->_getSession()->addError($e->getMessage());
            } catch (Exception $e) {
                $this->_getSession()->addError($this->__('Failed to send the order email.'));
                Mage::logException($e);
            }
        }
        $this->_redirect('*/sales_order/view', ['order_id' => $order->getId()]);
    }
    /**
     * Cancel order
     */
    #[Maho\Config\Route('/admin/sales_order/cancel')]
    public function cancelAction(): void
    {
        if ($order = $this->_initOrder()) {
            try {
                $order->cancel()
                    ->save();
                $this->_getSession()->addSuccess(
                    $this->__('The order has been cancelled.'),
                );
            } catch (Mage_Core_Exception $e) {
                $this->_getSession()->addError($e->getMessage());
            } catch (Exception $e) {
                $this->_getSession()->addError($this->__('The order has not been cancelled.'));
                Mage::logException($e);
            }
            $this->_redirect('*/sales_order/view', ['order_id' => $order->getId()]);
        }
    }

    /**
     * Hold order
     */
    #[Maho\Config\Route('/admin/sales_order/hold')]
    public function holdAction(): void
    {
        if ($order = $this->_initOrder()) {
            try {
                $order->hold()
                    ->save();
                $this->_getSession()->addSuccess(
                    $this->__('The order has been put on hold.'),
                );
            } catch (Mage_Core_Exception $e) {
                $this->_getSession()->addError($e->getMessage());
            } catch (Exception) {
                $this->_getSession()->addError($this->__('The order was not put on hold.'));
            }
            $this->_redirect('*/sales_order/view', ['order_id' => $order->getId()]);
        }
    }

    /**
     * Unhold order
     */
    #[Maho\Config\Route('/admin/sales_order/unhold')]
    public function unholdAction(): void
    {
        if ($order = $this->_initOrder()) {
            try {
                $order->unhold()
                    ->save();
                $this->_getSession()->addSuccess(
                    $this->__('The order has been released from holding status.'),
                );
            } catch (Mage_Core_Exception $e) {
                $this->_getSession()->addError($e->getMessage());
            } catch (Exception) {
                $this->_getSession()->addError($this->__('The order was not unheld.'));
            }
            $this->_redirect('*/sales_order/view', ['order_id' => $order->getId()]);
        }
    }

    /**
     * Manage payment state
     *
     * Either denies or approves a payment that is in "review" state
     */
    #[Maho\Config\Route('/admin/sales_order/reviewPayment')]
    public function reviewPaymentAction(): void
    {
        if (!$order = $this->_initOrder()) {
            return;
        }
        try {
            $action = $this->getRequest()->getParam('action', '');
            switch ($action) {
                case 'accept':
                    $order->getPayment()->accept();
                    $message = $this->__('The payment has been accepted.');
                    break;
                case 'deny':
                    $order->getPayment()->deny();
                    $message = $this->__('The payment has been denied.');
                    break;
                case 'update':
                    $order->getPayment()
                        ->registerPaymentReviewAction(Mage_Sales_Model_Order_Payment::REVIEW_ACTION_UPDATE, true);
                    $message = $this->__('Payment update has been made.');
                    break;
                default:
                    throw new Exception(sprintf('Action "%s" is not supported.', $action));
            }
            $order->save();
            $this->_getSession()->addSuccess($message);
        } catch (Mage_Core_Exception $e) {
            $this->_getSession()->addError($e->getMessage());
        } catch (Exception $e) {
            $this->_getSession()->addError($this->__('Failed to update the payment.'));
            Mage::logException($e);
        }
        $this->_redirect('*/sales_order/view', ['order_id' => $order->getId()]);
    }

    /**
     * Add order comment action
     */
    #[Maho\Config\Route('/admin/sales_order/addComment')]
    public function addCommentAction(): void
    {
        if ($order = $this->_initOrder()) {
            try {
                $response = false;
                $data = $this->getRequest()->getPost('history');
                $notify = $data['is_customer_notified'] ?? false;
                $visible = $data['is_visible_on_front'] ?? false;

                $order->addStatusHistoryComment($data['comment'], $data['status'])
                    ->setIsVisibleOnFront($visible)
                    ->setIsCustomerNotified($notify);

                $comment = trim(strip_tags($data['comment']));

                $order->save();
                $order->sendOrderUpdateEmail($notify, $comment);

                $this->loadLayout('empty');
                $this->renderLayout();
            } catch (Mage_Core_Exception $e) {
                $response = [
                    'error'     => true,
                    'message'   => $e->getMessage(),
                ];
            } catch (Exception) {
                $response = [
                    'error'     => true,
                    'message'   => $this->__('Cannot add order history.'),
                ];
            }
            if (is_array($response)) {
                $response = Mage::helper('core')->jsonEncode($response);
                $this->getResponse()->setBody($response);
            }
        }
    }

    /**
     * Generate invoices grid for ajax request
     */
    #[Maho\Config\Route('/admin/sales_order/invoices')]
    public function invoicesAction(): void
    {
        $this->_initOrder();
        $this->getResponse()->setBody(
            $this->getLayout()->createBlock('adminhtml/sales_order_view_tab_invoices')->toHtml(),
        );
    }

    /**
     * Generate shipments grid for ajax request
     */
    #[Maho\Config\Route('/admin/sales_order/shipments')]
    public function shipmentsAction(): void
    {
        $this->_initOrder();
        $this->getResponse()->setBody(
            $this->getLayout()->createBlock('adminhtml/sales_order_view_tab_shipments')->toHtml(),
        );
    }

    /**
     * Generate creditmemos grid for ajax request
     */
    #[Maho\Config\Route('/admin/sales_order/creditmemos')]
    public function creditmemosAction(): void
    {
        $this->_initOrder();
        $this->getResponse()->setBody(
            $this->getLayout()->createBlock('adminhtml/sales_order_view_tab_creditmemos')->toHtml(),
        );
    }

    /**
     * Generate order history for ajax request
     */
    #[Maho\Config\Route('/admin/sales_order/commentsHistory')]
    public function commentsHistoryAction(): void
    {
        $this->_initOrder();
        $html = $this->getLayout()->createBlock('adminhtml/sales_order_view_tab_history')->toHtml();
        $this->getResponse()->setBody($html);
    }

    /**
     * Cancel selected orders
     */
    #[Maho\Config\Route('/admin/sales_order/massCancel')]
    public function massCancelAction(): void
    {
        $orderIds = $this->getRequest()->getPost('order_ids', []);
        $countCancelOrder = 0;
        $countNonCancelOrder = 0;
        foreach ($orderIds as $orderId) {
            $order = Mage::getModel('sales/order')->load($orderId);
            if ($order->canCancel()) {
                $order->cancel()
                    ->save();
                $countCancelOrder++;
            } else {
                $countNonCancelOrder++;
            }
        }
        if ($countNonCancelOrder) {
            if ($countCancelOrder) {
                $this->_getSession()->addError($this->__('%s order(s) cannot be canceled', $countNonCancelOrder));
            } else {
                $this->_getSession()->addError($this->__('The order(s) cannot be canceled'));
            }
        }
        if ($countCancelOrder) {
            $this->_getSession()->addSuccess($this->__('%s order(s) have been canceled.', $countCancelOrder));
        }
        $this->_redirect('*/*/');
    }

    /**
     * Hold selected orders
     */
    #[Maho\Config\Route('/admin/sales_order/massHold')]
    public function massHoldAction(): void
    {
        $orderIds = $this->getRequest()->getPost('order_ids', []);
        $countHoldOrder = 0;

        foreach ($orderIds as $orderId) {
            $order = Mage::getModel('sales/order')->load($orderId);
            if ($order->canHold()) {
                $order->hold()
                    ->save();
                $countHoldOrder++;
            }
        }

        $countNonHoldOrder = count($orderIds) - $countHoldOrder;

        if ($countNonHoldOrder) {
            if ($countHoldOrder) {
                $this->_getSession()->addError($this->__('%s order(s) were not put on hold.', $countNonHoldOrder));
            } else {
                $this->_getSession()->addError($this->__('No order(s) were put on hold.'));
            }
        }
        if ($countHoldOrder) {
            $this->_getSession()->addSuccess($this->__('%s order(s) have been put on hold.', $countHoldOrder));
        }

        $this->_redirect('*/*/');
    }

    /**
     * Unhold selected orders
     */
    #[Maho\Config\Route('/admin/sales_order/massUnhold')]
    public function massUnholdAction(): void
    {
        $orderIds = $this->getRequest()->getPost('order_ids', []);
        $countUnholdOrder = 0;
        $countNonUnholdOrder = 0;

        foreach ($orderIds as $orderId) {
            $order = Mage::getModel('sales/order')->load($orderId);
            if ($order->canUnhold()) {
                $order->unhold()
                    ->save();
                $countUnholdOrder++;
            } else {
                $countNonUnholdOrder++;
            }
        }
        if ($countNonUnholdOrder) {
            if ($countUnholdOrder) {
                $this->_getSession()->addError($this->__('%s order(s) were not released from holding status.', $countNonUnholdOrder));
            } else {
                $this->_getSession()->addError($this->__('No order(s) were released from holding status.'));
            }
        }
        if ($countUnholdOrder) {
            $this->_getSession()->addSuccess($this->__('%s order(s) have been released from holding status.', $countUnholdOrder));
        }
        $this->_redirect('*/*/');
    }

    /**
     * Change status for selected orders
     */
    #[Maho\Config\Route('/admin/sales_order/massStatus')]
    public function massStatusAction(): void {}

    /**
     * Print invoices for selected orders
     *
     * @return Mage_Adminhtml_Sales_OrderController|void
     */
    #[Maho\Config\Route('/admin/sales_order/pdfinvoices')]
    public function pdfinvoicesAction()
    {
        $orderIds = $this->getRequest()->getPost('order_ids');
        if (!empty($orderIds)) {
            $allInvoices = [];
            foreach ($orderIds as $orderId) {
                $invoices = Mage::getResourceModel('sales/order_invoice_collection')
                    ->setOrderFilter($orderId)
                    ->load();
                if ($invoices->getSize() > 0) {
                    foreach ($invoices as $invoice) {
                        $allInvoices[] = $invoice;
                    }
                }
            }

            if (!empty($allInvoices)) {
                $pdf = Mage::getModel('sales/order_pdf_invoice')->getPdf($allInvoices);
                return $this->_prepareDownloadResponse(
                    'invoice' . Mage::app()->getLocale()->utcToStore()->format('Y-m-d_H-i-s') . '.pdf',
                    $pdf,
                    'application/pdf',
                );
            }
            $this->_getSession()->addError($this->__('There are no printable documents related to selected orders.'));
            $this->_redirect('*/*/');
        }
        $this->_redirect('*/*/');
    }

    /**
     * Print shipments for selected orders
     *
     * @return Mage_Adminhtml_Sales_OrderController|void
     */
    #[Maho\Config\Route('/admin/sales_order/pdfshipments')]
    public function pdfshipmentsAction()
    {
        $orderIds = $this->getRequest()->getPost('order_ids');
        if (!empty($orderIds)) {
            $allShipments = [];
            foreach ($orderIds as $orderId) {
                $shipments = Mage::getResourceModel('sales/order_shipment_collection')
                    ->setOrderFilter($orderId)
                    ->load();
                if ($shipments->getSize()) {
                    foreach ($shipments as $shipment) {
                        $allShipments[] = $shipment;
                    }
                }
            }

            if (!empty($allShipments)) {
                $pdf = Mage::getModel('sales/order_pdf_shipment')->getPdf($allShipments);
                return $this->_prepareDownloadResponse(
                    'packingslip' . Mage::app()->getLocale()->utcToStore()->format('Y-m-d_H-i-s') . '.pdf',
                    $pdf,
                    'application/pdf',
                );
            }
            $this->_getSession()->addError($this->__('There are no printable documents related to selected orders.'));
            $this->_redirect('*/*/');
        }
        $this->_redirect('*/*/');
    }

    /**
     * Print creditmemos for selected orders
     *
     * @return Mage_Adminhtml_Sales_OrderController|void
     */
    #[Maho\Config\Route('/admin/sales_order/pdfcreditmemos')]
    public function pdfcreditmemosAction()
    {
        $orderIds = $this->getRequest()->getPost('order_ids');
        if (!empty($orderIds)) {
            $allCreditmemos = [];
            foreach ($orderIds as $orderId) {
                $creditmemos = Mage::getResourceModel('sales/order_creditmemo_collection')
                    ->setOrderFilter($orderId)
                    ->load();
                if ($creditmemos->getSize()) {
                    foreach ($creditmemos as $creditmemo) {
                        $allCreditmemos[] = $creditmemo;
                    }
                }
            }

            if (!empty($allCreditmemos)) {
                $pdf = Mage::getModel('sales/order_pdf_creditmemo')->getPdf($allCreditmemos);
                return $this->_prepareDownloadResponse(
                    'creditmemo' . Mage::app()->getLocale()->utcToStore()->format('Y-m-d_H-i-s') . '.pdf',
                    $pdf,
                    'application/pdf',
                );
            }
            $this->_getSession()->addError($this->__('There are no printable documents related to selected orders.'));
            $this->_redirect('*/*/');
        }
        $this->_redirect('*/*/');
    }

    /**
     * Print all documents for selected orders
     *
     * @return Mage_Adminhtml_Sales_OrderController|void
     */
    #[Maho\Config\Route('/admin/sales_order/pdfdocs')]
    public function pdfdocsAction()
    {
        $orderIds = $this->getRequest()->getPost('order_ids');
        if (!empty($orderIds)) {
            $documents = array_fill_keys(array_filter(['invoice', 'shipment', 'creditmemo'], $this->_canViewDocuments(...)), []);
            foreach ($orderIds as $orderId) {
                foreach (array_keys($documents) as $type) {
                    $collection = Mage::getResourceModel("sales/order_{$type}_collection")
                        ->setOrderFilter($orderId)
                        ->load();
                    foreach ($collection as $document) {
                        $documents[$type][] = $document;
                    }
                }
            }

            // Generate PDF for the first available document type
            $pdfContent = '';
            foreach ($documents as $type => $items) {
                if ($items !== []) {
                    $pdfContent = Mage::getModel("sales/order_pdf_{$type}")->getPdf($items);
                    break;
                }
            }

            if (!empty($pdfContent)) {
                return $this->_prepareDownloadResponse(
                    'docs' . Mage::app()->getLocale()->utcToStore()->format('Y-m-d_H-i-s') . '.pdf',
                    $pdfContent,
                    'application/pdf',
                );
            }
            $this->_getSession()->addError($this->__('There are no printable documents related to selected orders.'));
            $this->_redirect('*/*/');
        }
        $this->_redirect('*/*/');
    }

    /**
     * Attempt to void the order payment
     */
    #[Maho\Config\Route('/admin/sales_order/voidPayment')]
    public function voidPaymentAction(): void
    {
        if (!$order = $this->_initOrder()) {
            return;
        }
        try {
            $order->getPayment()->void(
                new \Maho\DataObject(), // workaround for backwards compatibility
            );
            $order->save();
            $this->_getSession()->addSuccess($this->__('The payment has been voided.'));
        } catch (Mage_Core_Exception $e) {
            $this->_getSession()->addError($e->getMessage());
        } catch (Exception $e) {
            $this->_getSession()->addError($this->__('Failed to void the payment.'));
            Mage::logException($e);
        }
        $this->_redirect('*/*/view', ['order_id' => $order->getId()]);
    }

    #[\Override]
    protected function _isAllowed(): bool
    {
        $session = Mage::getSingleton('admin/session');
        $action = strtolower($this->getRequest()->getActionName());

        // These actions show content of the order, which the order view shows only with the View permission
        $viewActions = [
            'pdfinvoices', 'pdfshipments', 'pdfcreditmemos', 'pdfdocs', 'commentshistory', 'addcomment',
            'invoices', 'shipments', 'creditmemos', 'transactions',
        ];
        if (in_array($action, $viewActions, true) && !$session->isAllowed('sales/order/actions/view')) {
            return false;
        }

        $documentType = ['pdfinvoices' => 'invoice', 'pdfshipments' => 'shipment', 'pdfcreditmemos' => 'creditmemo'][$action] ?? null;
        if ($documentType !== null) {
            return $this->_canViewDocuments($documentType);
        }

        $aclResource = match ($action) {
            // pdfdocs prints only the documents that _canViewDocuments() allows
            'pdfdocs', 'commentshistory' => 'sales/order/actions/view',
            // The tab grids need the permission that shows their tab in the order view
            'invoices' => 'sales/invoice',
            'shipments' => 'sales/shipment',
            'creditmemos' => 'sales/creditmemo',
            'transactions' => 'sales/transactions',
            'hold', 'masshold' => 'sales/order/actions/hold',
            'unhold', 'massunhold' => 'sales/order/actions/unhold',
            'email' => 'sales/order/actions/email',
            'cancel', 'masscancel' => 'sales/order/actions/cancel',
            'view' => 'sales/order/actions/view',
            'addcomment' => 'sales/order/actions/comment',
            'reviewpayment' => 'sales/order/actions/review_payment',
            // The order view shows the Void button only to a role with the Invoice permission
            'voidpayment' => 'sales/order/actions/invoice',
            'address', 'addresssave', 'guestorderemailchange' => 'sales/order/actions/edit',
            default => 'sales/order',
        };
        return $session->isAllowed($aclResource);
    }

    /**
     * Return true when the admin can see the documents of $type (invoice, shipment or creditmemo):
     * with the order action that creates them, or with their grid.
     */
    protected function _canViewDocuments(string $type): bool
    {
        $session = Mage::getSingleton('admin/session');
        $orderAction = $type === 'shipment' ? 'ship' : $type;
        return $session->isAllowed('sales/order/actions/' . $orderAction) || $session->isAllowed('sales/' . $type);
    }

    /**
     * Export order grid to CSV format
     */
    #[Maho\Config\Route('/admin/sales_order/exportCsv')]
    public function exportCsvAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/sales_order_grid');
        $this->_prepareDownloadResponse(...$grid->getCsvFile('orders.csv', -1));
    }

    /**
     * Export order grid to Excel XML format
     */
    #[Maho\Config\Route('/admin/sales_order/exportExcel')]
    public function exportExcelAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/sales_order_grid');
        $this->_prepareDownloadResponse(...$grid->getExcelFile('orders.xml', -1));
    }

    /**
     * Order transactions grid ajax action
     */
    #[Maho\Config\Route('/admin/sales_order/transactions')]
    public function transactionsAction(): void
    {
        $this->_initOrder();
        $this->loadLayout(false);
        $this->renderLayout();
    }

    /**
     * Edit order address form
     */
    #[Maho\Config\Route('/admin/sales_order/address')]
    public function addressAction(): void
    {
        $addressId = $this->getRequest()->getParam('address_id');
        $address = Mage::getModel('sales/order_address')
            ->getCollection()
            ->addFilter('entity_id', $addressId)
            ->getItemById($addressId);
        if ($address) {
            Mage::register('order_address', $address);
            $this->loadLayout();
            // Do not display VAT validation button on edit order address form
            $addressFormContainer = $this->getLayout()->getBlock('sales_order_address.form.container');
            if ($addressFormContainer) {
                $addressFormContainer->getChild('form')->setDisplayVatValidationButton(false);
            }

            $this->renderLayout();
        } else {
            $this->_redirect('*/*/');
        }
    }

    /**
     * Save order address
     */
    #[Maho\Config\Route('/admin/sales_order/addressSave')]
    public function addressSaveAction(): void
    {
        $addressId  = $this->getRequest()->getParam('address_id');
        $address    = Mage::getModel('sales/order_address')->load($addressId);
        $data       = $this->getRequest()->getPost();
        if ($data && $address->getId()) {
            // The form sends no region_id for a country without regions, so clear the old one
            $address->addData($data + ['region_id' => null]);
            try {
                $address->implodeStreetAddress();
                $errors = $address->getFormatErrors();
                if ($errors) {
                    foreach ($errors as $error) {
                        $this->_getSession()->addError($error);
                    }
                    $this->_redirect('*/*/address', ['address_id' => $address->getId()]);
                    return;
                }
                $address->save();
                $this->_getSession()->addSuccess(Mage::helper('sales')->__('The order address has been updated.'));
                $this->_redirect('*/*/view', ['order_id' => $address->getParentId()]);
                return;
            } catch (Mage_Core_Exception $e) {
                $this->_getSession()->addError($e->getMessage());
            } catch (Exception $e) {
                $this->_getSession()->addException(
                    $e,
                    Mage::helper('sales')->__('An error occurred while updating the order address. The address has not been changed.'),
                );
            }
            $this->_redirect('*/*/address', ['address_id' => $address->getId()]);
        } else {
            $this->_redirect('*/*/');
        }
    }

    /**
     * Change email address for guest orders
     */
    #[Maho\Config\Route('/admin/sales_order/guestOrderEmailChange')]
    public function guestOrderEmailChangeAction(): void
    {
        $orderId = $this->getRequest()->getParam('order_id');
        $newEmail = trim($this->getRequest()->getParam('email'));

        try {
            $order = Mage::getModel('sales/order')->load($orderId);
            if (!$order->getId()) {
                throw new Mage_Core_Exception($this->__('This order no longer exists.'));
            }
            if (!$order->getCustomerIsGuest()) {
                throw new Mage_Core_Exception($this->__('Email can only be changed for guest orders.'));
            }

            // Check if email hasn't changed
            if ($newEmail === $order->getCustomerEmail()) {
                $this->_redirect('*/*/view', ['order_id' => $orderId]);
                return;
            }

            // Validate email
            $coreHelper = Mage::helper('core');
            if (!$coreHelper->isValidNotBlank($newEmail) || !$coreHelper->isValidEmail($newEmail)) {
                throw new Mage_Core_Exception($this->__('Please enter a valid email address. For example johndoe@domain.com.'));
            }

            // Update the email
            $oldEmail = $order->getCustomerEmail();
            $order->setCustomerEmail($newEmail);
            $order->addStatusHistoryComment(
                $this->__(
                    'Customer email address changed from %s to %s by %s.',
                    $oldEmail,
                    $newEmail,
                    Mage::getSingleton('admin/session')->getUser()->getUsername(),
                ),
            );
            $order->save();

            $this->_getSession()->addSuccess($this->__('The email address has been updated successfully.'));
        } catch (Mage_Core_Exception $e) {
            $this->_getSession()->addError($e->getMessage());
        } catch (Exception $e) {
            Mage::logException($e);
            $this->_getSession()->addError($this->__('An error occurred while updating the email address.'));
        }

        $this->_redirect('*/*/view', ['order_id' => $orderId]);
    }
}
