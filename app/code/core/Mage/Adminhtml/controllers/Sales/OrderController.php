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
     * @var string[]
     */
    #[\Override]
    protected mixed $_publicActions = ['view', 'index'];

    /**
     * Additional initialization
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->setUsedModuleName('Mage_Sales');
    }

    /**
     * Init layout, menu and breadcrumb
     *
     * @return $this
     */
    protected function _initAction(): static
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
    protected function _initOrder(): Mage_Sales_Model_Order|false
    {
        try {
            $order = Mage::getService('sales/order')->getById((int) $this->getRequest()->getParam('order_id'));
        } catch (Mage_Core_Exception_NoSuchEntity $e) {
            $this->_getSession()->addError($e->getMessage());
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
                Mage::getService('sales/order')->resendEmail($order);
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
        $this->_changeState('cancel', $this->__('The order has been cancelled.'), $this->__('The order has not been cancelled.'));
    }

    /**
     * Hold order
     */
    #[Maho\Config\Route('/admin/sales_order/hold')]
    public function holdAction(): void
    {
        $this->_changeState('hold', $this->__('The order has been put on hold.'), $this->__('The order was not put on hold.'));
    }

    /**
     * Unhold order
     */
    #[Maho\Config\Route('/admin/sales_order/unhold')]
    public function unholdAction(): void
    {
        $this->_changeState('unhold', $this->__('The order has been released from holding status.'), $this->__('The order was not unheld.'));
    }

    /**
     * Run the action $action (cancel, hold or unhold) of the order service on the order of the request.
     */
    protected function _changeState(string $action, string $success, string $failure): void
    {
        if ($order = $this->_initOrder()) {
            try {
                Mage::getService('sales/order')->{$action}($order);
                $this->_getSession()->addSuccess($success);
            } catch (Mage_Core_Exception $e) {
                $this->_getSession()->addError($e->getMessage());
            } catch (Exception $e) {
                $this->_getSession()->addError($failure);
                Mage::logException($e);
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
                $data = (array) $this->getRequest()->getPost('history');
                Mage::getService('sales/order')->addNote(
                    $order,
                    (string) ($data['comment'] ?? ''),
                    !empty($data['is_customer_notified']),
                    !empty($data['is_visible_on_front']),
                    ($data['status'] ?? '') !== '' ? (string) $data['status'] : null,
                );

                $this->loadLayout('empty');
                $this->renderLayout();
                return;
            } catch (Mage_Core_Exception $e) {
                $message = $e->getMessage();
            } catch (Exception $e) {
                Mage::logException($e);
                $message = $this->__('Cannot add order history.');
            }
            $this->getResponse()->setBodyJson(['error' => true, 'message' => $message]);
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
        [$done, $refused] = $this->_massChangeState('cancel');
        if ($refused) {
            $this->_getSession()->addError($done
                ? $this->__('%s order(s) cannot be canceled', $refused)
                : $this->__('The order(s) cannot be canceled'));
        }
        if ($done) {
            $this->_getSession()->addSuccess($this->__('%s order(s) have been canceled.', $done));
        }
        $this->_redirect('*/*/');
    }

    /**
     * Hold selected orders
     */
    #[Maho\Config\Route('/admin/sales_order/massHold')]
    public function massHoldAction(): void
    {
        [$done, $refused] = $this->_massChangeState('hold');
        if ($refused) {
            $this->_getSession()->addError($done
                ? $this->__('%s order(s) were not put on hold.', $refused)
                : $this->__('No order(s) were put on hold.'));
        }
        if ($done) {
            $this->_getSession()->addSuccess($this->__('%s order(s) have been put on hold.', $done));
        }
        $this->_redirect('*/*/');
    }

    /**
     * Unhold selected orders
     */
    #[Maho\Config\Route('/admin/sales_order/massUnhold')]
    public function massUnholdAction(): void
    {
        [$done, $refused] = $this->_massChangeState('unhold');
        if ($refused) {
            $this->_getSession()->addError($done
                ? $this->__('%s order(s) were not released from holding status.', $refused)
                : $this->__('No order(s) were released from holding status.'));
        }
        if ($done) {
            $this->_getSession()->addSuccess($this->__('%s order(s) have been released from holding status.', $done));
        }
        $this->_redirect('*/*/');
    }

    /**
     * Run the action $action (cancel, hold or unhold) of the order service on each selected order. An order that
     * fails for another reason than its state, such as an error of the payment gateway, adds its message.
     *
     * @return array{int, int} the count of the changed orders and the count of the orders that refused the action
     */
    protected function _massChangeState(string $action): array
    {
        $service = Mage::getService('sales/order');
        $done = 0;
        $orderIds = (array) $this->getRequest()->getPost('order_ids', []);
        foreach ($orderIds as $orderId) {
            try {
                $order = $service->getById((int) $orderId);
            } catch (Mage_Core_Exception_NoSuchEntity) {
                continue;
            }
            try {
                $service->{$action}($order);
                $done++;
            } catch (Mage_Core_Exception_Conflict) {
                // The state of the order refuses the action
            } catch (Mage_Core_Exception $e) {
                $this->_getSession()->addError($this->__('Order #%s: %s', $order->getIncrementId(), $e->getMessage()));
            }
        }
        return [$done, count($orderIds) - $done];
    }

    /**
     * Change status for selected orders
     */
    #[Maho\Config\Route('/admin/sales_order/massStatus')]
    public function massStatusAction(): void {}

    /**
     * Print invoices for selected orders
     *
     * @return Mage_Adminhtml_Sales_OrderController|null
     */
    #[Maho\Config\Route('/admin/sales_order/pdfinvoices')]
    public function pdfinvoicesAction(): Mage_Adminhtml_Sales_OrderController|static|null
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
        return null;
    }

    /**
     * Print shipments for selected orders
     *
     * @return Mage_Adminhtml_Sales_OrderController|null
     */
    #[Maho\Config\Route('/admin/sales_order/pdfshipments')]
    public function pdfshipmentsAction(): Mage_Adminhtml_Sales_OrderController|static|null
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
        return null;
    }

    /**
     * Print creditmemos for selected orders
     *
     * @return Mage_Adminhtml_Sales_OrderController|null
     */
    #[Maho\Config\Route('/admin/sales_order/pdfcreditmemos')]
    public function pdfcreditmemosAction(): Mage_Adminhtml_Sales_OrderController|static|null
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
        return null;
    }

    /**
     * Print all documents for selected orders
     *
     * @return Mage_Adminhtml_Sales_OrderController|null
     */
    #[Maho\Config\Route('/admin/sales_order/pdfdocs')]
    public function pdfdocsAction(): Mage_Adminhtml_Sales_OrderController|static|null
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
        return null;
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
                Mage::getService('sales/order')->saveAddress($address);
                $this->_getSession()->addSuccess(Mage::helper('sales')->__('The order address has been updated.'));
                $this->_redirect('*/*/view', ['order_id' => $address->getParentId()]);
                return;
            } catch (Mage_Core_Exception_Input $e) {
                foreach ($e->getErrors() as $error) {
                    $this->_getSession()->addError($error['message']);
                }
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

        try {
            $service = Mage::getService('sales/order');
            $changed = $service->changeGuestEmail(
                $service->getById((int) $orderId),
                (string) $this->getRequest()->getParam('email'),
                (string) Mage::getSingleton('admin/session')->getUser()->getUsername(),
            );
            if ($changed) {
                $this->_getSession()->addSuccess($this->__('The email address has been updated successfully.'));
            }
        } catch (Mage_Core_Exception $e) {
            $this->_getSession()->addError($e->getMessage());
        } catch (Exception $e) {
            Mage::logException($e);
            $this->_getSession()->addError($this->__('An error occurred while updating the email address.'));
        }

        $this->_redirect('*/*/view', ['order_id' => $orderId]);
    }
}
