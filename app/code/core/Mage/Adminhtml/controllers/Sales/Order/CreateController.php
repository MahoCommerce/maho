<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @phpstan-import-type ItemInput from Mage_Adminhtml_Model_Sales_Order_Create
 * @phpstan-import-type FormFields from Mage_Adminhtml_Model_Sales_Order_Create
 */
class Mage_Adminhtml_Sales_Order_CreateController extends Mage_Adminhtml_Controller_Action
{
    /**
     * The actions that build and submit the quote of a new order, a reorder or an order edit.
     * The edit page calls some of them on this controller.
     */
    protected const array QUOTE_ACTIONS = [
        'index', 'save', 'loadblock', 'processdata', 'addconfigured',
        'configureproducttoadd', 'configurequoteitems',
    ];

    /**
     * Additional initialization
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->setUsedModuleName('Mage_Sales');

        // During order creation in the backend admin has ability to add any products to order
        Mage::helper('catalog/product')->setSkipSaleableCheck(true);
    }

    #[\Override]
    protected function _getSession(): Mage_Adminhtml_Model_Session_Quote
    {
        return Mage::getSingleton('adminhtml/session_quote');
    }

    protected function _getQuote(): Mage_Sales_Model_Quote
    {
        return $this->_getSession()->getQuote();
    }

    protected function _getOrderCreateModel(): Mage_Adminhtml_Model_Sales_Order_Create
    {
        return Mage::getSingleton('adminhtml/sales_order_create');
    }

    /**
     * Retrieve gift message save model
     */
    protected function _getGiftmessageSaveModel(): Mage_Adminhtml_Model_Giftmessage_Save
    {
        return Mage::getSingleton('adminhtml/giftmessage_save');
    }

    /**
     * Initialize order creation session data
     */
    protected function _initSession(): static
    {
        /**
         * Identify customer
         */
        if ($customerId = $this->getRequest()->getParam('customer_id')) {
            $this->_getSession()->setCustomerId((int) $customerId);
        }

        /**
         * Identify guest
         */
        if ($this->getRequest()->getParam('customer_is_guest')) {
            $this->_getSession()->setCustomerGroupId(Mage_Customer_Model_Group::NOT_LOGGED_IN_ID);
            $this->_getSession()->setCustomerIsGuest();
        }

        /**
         * Identify store
         */
        if ($storeId = $this->getRequest()->getParam('store_id')) {
            $this->_getSession()->setStoreId((int) $storeId);
        }

        /**
         * Identify currency
         */
        if ($currencyId = $this->getRequest()->getParam('currency_id')) {
            $this->_getSession()->setCurrencyId((string) $currencyId);
            $this->_getOrderCreateModel()->setRecollect(true);
        }

        //Notify other modules about the session quote
        Mage::dispatchEvent(
            'create_order_session_quote_initialized',
            ['session_quote' => $this->_getSession()],
        );

        return $this;
    }

    /**
     * Processing request data
     */
    protected function _processData(): static
    {
        return $this->_processActionData();
    }

    /**
     * Process request data with additional logic for saving quote and creating order
     */
    protected function _processActionData(?string $action = null): static
    {
        $eventData = [
            'order_create_model' => $this->_getOrderCreateModel(),
            'request_model'      => $this->getRequest(),
            'session'            => $this->_getSession(),
        ];

        Mage::dispatchEvent('adminhtml_sales_order_create_process_data_before', $eventData);

        // Before importPostData(), which copies the billing address while the quote has the box ticked
        if ($this->getRequest()->getPost('shipping_as_billing') === '0') {
            $this->_getOrderCreateModel()->setShippingAsBilling(false);
        }

        /**
         * Saving order data
         */
        if ($data = $this->getRequest()->getPost('order')) {
            if (array_key_exists('comment', $data)
                && array_key_exists('reserved_order_id', $data['comment'])
            ) {
                unset($data['comment']['reserved_order_id']);
            }

            $this->_getOrderCreateModel()->importPostData($data);
        }

        /**
         * Initialize catalog rule data
         */
        $this->_getOrderCreateModel()->initRuleData();

        /**
         * init first billing address, need for virtual products
         */
        $this->_getOrderCreateModel()->getBillingAddress();

        /**
         * Flag for using billing address for shipping
         */
        if (!$this->_getOrderCreateModel()->getQuote()->isVirtual()) {
            $shippingAsBilling = $this->getRequest()->getPost('shipping_as_billing');
            // The submitted form leaves out an unticked box. A reload without the box keeps the choice of the quote.
            if ($shippingAsBilling === null && $action !== 'save') {
                $shippingAsBilling = $this->_getOrderCreateModel()->getShippingAddress()->getSameAsBilling();
            }
            $this->_getOrderCreateModel()->setShippingAsBilling((bool) $shippingAsBilling);
        }

        /**
         * Change shipping address flag
         */
        if (!$this->_getOrderCreateModel()->getQuote()->isVirtual() && $this->getRequest()->getPost('reset_shipping')) {
            $this->_getOrderCreateModel()->resetShippingMethod();
        }

        /**
         * Collecting shipping rates
         */
        if (!$this->_getOrderCreateModel()->getQuote()->isVirtual()
            && $this->getRequest()->getPost('collect_shipping_rates')
        ) {
            $this->_getOrderCreateModel()->collectShippingRates();
        }

        /**
         * Apply mass changes from sidebar
         */
        if ($data = $this->getRequest()->getPost('sidebar')) {
            $this->_getOrderCreateModel()->applySidebarData($data);
        }

        /**
         * Adding product to quote from shopping cart, wishlist etc.
         */
        if ($productId = (int) $this->getRequest()->getPost('add_product')) {
            $this->_getOrderCreateModel()->addProduct($productId, $this->getRequest()->getPost());
        }

        $customItem = $this->getRequest()->getPost('custom_item');
        if (is_array($customItem)) {
            // An empty choice is "Please Select", not the tax class "None".
            if ((string) ($customItem['tax_class_id'] ?? '') === '') {
                Mage::throwException(Mage::helper('sales')->__('Select a tax class for the custom item.'));
            }
            // getNumber() turns any text into a number, so "abc" would add a free line
            $price = (string) ($customItem['price'] ?? '');
            if (!is_numeric(str_replace([' ', "'", ',', '.'], '', $price))) {
                Mage::throwException(Mage::helper('sales')->__('Enter a valid price for the custom item.'));
            }
            $locale = Mage::app()->getLocale();
            $this->_getOrderCreateModel()->addCustomItem(
                (string) ($customItem['name'] ?? ''),
                (float) $locale->getNumber($price),
                (int) ($customItem['tax_class_id'] ?? 0),
                !empty($customItem['requires_shipping']),
                (float) $locale->getNumber((string) ($customItem['weight'] ?? '')),
            );
        }

        /**
         * Adding products to quote from special grid
         */
        if ($this->getRequest()->has('item') && !$this->getRequest()->getPost('update_items') && $action != 'save') {
            $items = $this->getRequest()->getPost('item');
            $items = $this->_processFiles($items);
            $this->_getOrderCreateModel()->addProducts($items);
        }

        /**
         * Update quote items
         */
        if ($this->getRequest()->getPost('update_items')) {
            $items = $this->getRequest()->getPost('item', []);
            $items = $this->_processFiles($items);
            $this->_getOrderCreateModel()->updateQuoteItems($items);
        }

        /**
         * Remove quote item
         */
        $removeItemId = (int) $this->getRequest()->getPost('remove_item');
        $removeFrom = (string) $this->getRequest()->getPost('from');
        if ($removeItemId && $removeFrom) {
            $this->_getOrderCreateModel()->removeItem($removeItemId, $removeFrom);
        }

        /**
         * Move quote item
         */
        $moveItemId = (int) $this->getRequest()->getPost('move_item');
        $moveTo = (string) $this->getRequest()->getPost('to');
        if ($moveItemId && $moveTo) {
            $this->_getOrderCreateModel()->moveQuoteItem($moveItemId, $moveTo);
        }

        if ($paymentData = $this->getPostedPaymentData()) {
            $this->_getOrderCreateModel()->getQuote()->getPayment()->addData($paymentData);
        }

        $eventData = [
            'order_create_model' => $this->_getOrderCreateModel(),
            'request'            => $this->getRequest()->getPost(),
        ];

        Mage::dispatchEvent('adminhtml_sales_order_create_process_data', $eventData);

        $this->_getOrderCreateModel()
            ->saveQuote();

        if ($paymentData = $this->getPostedPaymentData()) {
            $this->_getOrderCreateModel()->getQuote()->getPayment()->addData($paymentData);
        }

        /**
         * Saving of giftmessages
         */
        $giftmessages = $this->getRequest()->getPost('giftmessage');
        if ($giftmessages) {
            $this->_getGiftmessageSaveModel()->setGiftmessages($giftmessages)
                ->saveAllInQuote();
        }

        /**
         * Importing gift message allow items on update quote items
         */
        if ($this->getRequest()->getPost('update_items')) {
            $items = (array) $this->getRequest()->getPost('item', []);
            $this->_getGiftmessageSaveModel()->importAllowQuoteItemsFromItems($items);
        }

        $data = $this->getRequest()->getPost('order');
        $couponCode = '';
        if (isset($data) && isset($data['coupon']['code'])) {
            $couponCode = trim($data['coupon']['code']);
        }
        if (!empty($couponCode)) {
            if ($this->_getQuote()->getCouponCode() !== $couponCode) {
                $this->_getSession()->addError(
                    $this->__('"%s" coupon code is not valid.', $couponCode),
                );
            } else {
                $this->_getSession()->addSuccess($this->__('The coupon code has been accepted.'));
            }
        }

        return $this;
    }

    /**
     * Process buyRequest file options of items
     *
     * @param array<int, ItemInput> $items
     * @return array<int, ItemInput>
     */
    protected function _processFiles(array $items): array
    {
        /** @var Mage_Catalog_Helper_Product $productHelper */
        $productHelper = Mage::helper('catalog/product');
        foreach ($items as $id => $item) {
            $buyRequest = new \Maho\DataObject($item);
            $params = ['files_prefix' => 'item_' . $id . '_'];
            $buyRequest = $productHelper->addParamsToBuyRequest($buyRequest, $params);
            if ($buyRequest->hasData()) {
                $items[$id] = $buyRequest->toArray();
            }
        }
        return $items;
    }

    /**
     * Index page
     */
    #[Maho\Config\Route('/admin/sales_order_create/index')]
    public function indexAction(): void
    {
        $this->_title($this->__('Sales'))->_title($this->__('Orders'))->_title($this->__('New Order'));
        $this->_initSession();
        $this->loadLayout();

        $this->_setActiveMenu('sales/order')
            ->renderLayout();
    }

    #[Maho\Config\Route('/admin/sales_order_create/reorder')]
    public function reorderAction(): void
    {
        $this->_getSession()->clear();
        $orderId = $this->getRequest()->getParam('order_id');
        $order = Mage::getModel('sales/order')->load($orderId);
        if (!Mage::getService('sales/order')->canReorder($order, Mage_Checkout_Model_Actor::Staff)) {
            $this->_forward('noRoute');
            return;
        }

        if ($order->getId()) {
            $order->setReordered(true);
            $this->_getSession()->setUseOldShippingMethod(true);
            $this->_getOrderCreateModel()->initFromOrder($order);

            $this->_redirect('*/*');
        } else {
            $this->_redirect('*/sales_order/');
        }
    }

    protected function _reloadQuote(): static
    {
        $id = $this->_getQuote()->getId();
        $this->_getQuote()->load($id);
        return $this;
    }

    /**
     * Loading page block
     */
    #[Maho\Config\Route('/admin/sales_order_create/loadBlock')]
    public function loadBlockAction(): void
    {
        $request = $this->getRequest();
        try {
            $this->_initSession()
                ->_processData();
        } catch (Mage_Core_Exception $e) {
            $this->_reloadQuote();
            $this->_getSession()->addError($e->getMessage());
        } catch (Exception $e) {
            $this->_reloadQuote();
            $this->_getSession()->addException($e, $e->getMessage());
        }

        $asJson = $request->getParam('json');
        $block = $request->getParam('block');

        $update = $this->getLayout()->getUpdate();
        if ($asJson) {
            $update->addHandle('adminhtml_sales_order_create_load_block_json');
        } else {
            $update->addHandle('adminhtml_sales_order_create_load_block_plain');
        }

        if ($block) {
            $blocks = explode(',', $block);
            if ($asJson && !in_array('message', $blocks)) {
                $blocks[] = 'message';
            }

            foreach ($blocks as $block) {
                $update->addHandle('adminhtml_sales_order_create_load_block_' . $block);
            }
        }

        $this->loadLayoutUpdates()->generateLayoutXml()->generateLayoutBlocks();
        $result = $this->getLayout()->getBlock('content')->toHtml();

        if ($asJson) {
            $this->getResponse()->setBodyJson($result);
        } else {
            $this->getResponse()->setBody($result);
        }
    }

    /**
     * Adds configured product to quote
     */
    #[Maho\Config\Route('/admin/sales_order_create/addConfigured')]
    public function addConfiguredAction(): void
    {
        try {
            $this->_initSession()
                ->_processData();
            $this->getResponse()->setBodyJson([ 'ok' => true ]);
        } catch (Mage_Core_Exception $e) {
            $this->_reloadQuote();
            $this->getResponse()->setBodyJson([ 'error' => true, 'message' => $e->getMessage() ]);
        } catch (Exception $e) {
            $this->_reloadQuote();
            Mage::logException($e);
            $this->getResponse()->setBodyJson([ 'error' => true, 'message' => $this->__('Internal Error') ]);
        }
    }

    /**
     * Start order create action
     */
    #[Maho\Config\Route('/admin/sales_order_create/start')]
    public function startAction(): void
    {
        $this->_getSession()->clear();
        $this->_redirect('*/*', ['customer_id' => $this->getRequest()->getParam('customer_id')]);
    }

    /**
     * Cancel order create
     */
    #[Maho\Config\Route('/admin/sales_order_create/cancel')]
    public function cancelAction(): void
    {
        if ($orderId = $this->_getSession()->getReordered()) {
            $this->_getSession()->clear();
            $this->_redirect('*/sales_order/view', [
                'order_id' => $orderId,
            ]);
        } else {
            $this->_getSession()->clear();
            $this->_redirect('*/*');
        }
    }

    /**
     * Saving quote and create order
     */
    #[Maho\Config\Route('/admin/sales_order_create/save')]
    public function saveAction(): void
    {
        try {
            $orderData = $this->getRequest()->getPost('order');
            if (array_key_exists('reserved_order_id', $orderData['comment'])
                && Mage::helper('adminhtml/sales')->hasTags($orderData['comment']['reserved_order_id'])
            ) {
                Mage::throwException($this->__('Invalid order data.'));
            }

            $this->_processActionData('save');
            $paymentData = $this->getPostedPaymentData();
            if ($paymentData !== []) {
                $this->_getOrderCreateModel()->setPaymentData($paymentData);
                $this->_getOrderCreateModel()->getQuote()->getPayment()->addData($paymentData);
            }

            $order = $this->_getOrderCreateModel()
                ->setIsValidate(true)
                ->importPostData($this->getRequest()->getPost('order'))
                ->createOrder();

            $this->_getSession()->clear();
            Mage::getSingleton('adminhtml/session')->addSuccess($this->__('The order has been created.'));
            if (Mage::getSingleton('admin/session')->isAllowed('sales/order/actions/view')) {
                $this->_redirect('*/sales_order/view', ['order_id' => $order->getId()]);
            } else {
                $this->_redirect('*/sales_order/index');
            }
        } catch (Mage_Payment_Model_Info_Exception $e) {
            $this->_getOrderCreateModel()->saveQuote();
            $message = $e->getMessage();
            if (!empty($message)) {
                $this->_getSession()->addError($message);
            }
            $this->_redirect('*/*/');
        } catch (Mage_Core_Exception_Input $e) {
            foreach ($e->getErrors() as $error) {
                $this->_getSession()->addError($error['message']);
            }
            $this->_redirect('*/*/');
        } catch (Mage_Core_Exception $e) {
            $message = $e->getMessage();
            if (!empty($message)) {
                $this->_getSession()->addError($message);
            }
            $this->_redirect('*/*/');
        } catch (Exception $e) {
            $this->_getSession()->addException($e, $this->__('Order saving error: %s', $e->getMessage()));
            $this->_redirect('*/*/');
        }
    }

    #[\Override]
    protected function _isAllowed(): bool
    {
        $session = Mage::getSingleton('admin/session');
        $action = strtolower((string) $this->getRequest()->getActionName());
        if ($action === 'loadblock' && !$this->_isLoadBlockAllowed()) {
            return false;
        }

        if (in_array($action, self::QUOTE_ACTIONS, true) && !$this->_isRequestForEditedOrder()) {
            if ($this->_isOrderEditInProgress()) {
                return false;
            }

            // A reorder for another customer or store is a new order, so it needs the Create permission too
            if ($this->_getSession()->getReordered() && !$session->isAllowed('sales/order/actions/create')) {
                return false;
            }
        }

        return $session->isAllowed($this->_getAclResourse());
    }

    /**
     * Return true when the admin may load each block that the loadBlock request names.
     *
     * The customer grid lists every customer. Only a new order selects its customer, so the
     * grid needs the Create permission, also in an order edit or a reorder.
     */
    protected function _isLoadBlockAllowed(): bool
    {
        $block = $this->getRequest()->getParam('block');
        if ($block !== null && !is_scalar($block)) {
            return false;
        }

        $blocks = array_map(
            static fn(string $name): string => strtolower(trim($name)),
            explode(',', (string) $block),
        );
        if (in_array('customer_grid', $blocks, true)) {
            return Mage::getSingleton('admin/session')->isAllowed('sales/order/actions/create');
        }

        return true;
    }

    /**
     * Get acl resource
     */
    protected function _getAclResourse(): string
    {
        $action = strtolower((string) $this->getRequest()->getActionName());
        if (in_array($action, self::QUOTE_ACTIONS, true)) {
            $action = $this->_getSession()->getReordered() ? 'reorder' : ($this->_isOrderEditInProgress() ? 'edit' : 'index');
        }
        $aclResource = match ($action) {
            'index', 'start' => 'sales/order/actions/create',
            'reorder' => 'sales/order/actions/reorder',
            'edit' => 'sales/order/actions/edit',
            'cancel' => 'sales/order/actions/cancel',
            default => 'sales/order/actions',
        };
        return $aclResource;
    }

    /**
     * Return the posted payment form without the checks mask and without the keys that only the code may set, such as
     * the IDs that link the quote payment to its row and its quote.
     *
     * @return FormFields
     */
    private function getPostedPaymentData(): array
    {
        /** @var FormFields|string|null $data */
        $data = $this->getRequest()->getPost('payment');
        if (!is_array($data)) {
            return [];
        }

        return array_diff_key($data, array_flip(['checks', ...Mage_Checkout_Service_Cart::PAYMENT_RESERVED_KEYS]));
    }

    /**
     * Ajax handler to response configuration fieldset of composite product in order
     */
    #[Maho\Config\Route('/admin/sales_order_create/configureProductToAdd')]
    public function configureProductToAddAction(): static
    {
        $sessionQuote = Mage::getSingleton('adminhtml/session_quote');
        $configureResult = new \Maho\DataObject([
            'ok'                  => true,
            'product_id'          => (int) $this->getRequest()->getParam('id'),
            'current_store_id'    => $sessionQuote->getStore()->getId(),
            'current_customer_id' => $sessionQuote->getCustomerId(),
        ]);

        // Render page
        Mage::helper('adminhtml/catalog_product_composite')->renderConfigureResult($this, $configureResult);
        return $this;
    }

    /**
     * Ajax handler to response configuration fieldset of composite product in quote items
     */
    #[Maho\Config\Route('/admin/sales_order_create/configureQuoteItems')]
    public function configureQuoteItemsAction(): static
    {
        try {
            $quoteItemId = (int) $this->getRequest()->getParam('id');
            if (!$quoteItemId) {
                Mage::throwException($this->__('Quote item id is not received.'));
            }

            $quoteItem = Mage::getModel('sales/quote_item')->load($quoteItemId);
            if (!$quoteItem->getId()) {
                Mage::throwException($this->__('Quote item is not loaded.'));
            }

            $optionCollection = Mage::getModel('sales/quote_item_option')
                ->getCollection()
                ->addItemFilter([$quoteItemId]);

            $quoteItem->setOptions($optionCollection->getOptionsByItem($quoteItem));

            $configureResult = new \Maho\DataObject([
                'ok'                  => true,
                'product_id'          => $quoteItem->getProductId(),
                'buy_request'         => $quoteItem->getBuyRequest(),
                'current_store_id'    => $quoteItem->getStoreId(),
                'current_customer_id' => Mage::getSingleton('adminhtml/session_quote')->getCustomerId(),
            ]);

            // Render page
            Mage::helper('adminhtml/catalog_product_composite')->renderConfigureResult($this, $configureResult);

        } catch (Mage_Core_Exception $e) {
            $this->getResponse()->setBodyJson([ 'error' => true, 'message' => $e->getMessage() ]);
        } catch (Exception $e) {
            Mage::logException($e);
            $this->getResponse()->setBodyJson([ 'error' => true, 'message' => $this->__('Internal Error') ]);
        }

        return $this;
    }

    /**
     * Process data and display index page
     */
    #[Maho\Config\Route('/admin/sales_order_create/processData')]
    public function processDataAction(): void
    {
        $this->_initSession();
        $this->_processData();
        $this->_forward('index');
    }

    /**
     * Return true when the session quote holds an order edit, not a new order or a reorder.
     */
    protected function _isOrderEditInProgress(): bool
    {
        $session = $this->_getSession();
        return (int) $session->getOrderId() !== 0 && (int) $session->getReordered() === 0;
    }

    /**
     * Return true when the request keeps the customer and the store of the order edit or the reorder.
     *
     * initFromOrder() copies the customer and the store of the order into the session, and the
     * form posts them. A request with another customer or store moves the order to it. importPostData() copies order[comment]
     * into the quote, so the check reads that array too.
     */
    protected function _isRequestForEditedOrder(): bool
    {
        $session = $this->_getSession();
        $request = $this->getRequest();
        $order = $request->getPost('order');
        $comment = is_array($order) && is_array($order['comment'] ?? null) ? $order['comment'] : [];
        foreach (['customer_id' => (int) $session->getCustomerId(), 'store_id' => (int) $session->getStoreId()] as $param => $current) {
            $requestValue = $request->getParam($param);
            if ($requestValue !== null && $requestValue !== '' && (!is_scalar($requestValue) || (int) $requestValue !== $current)) {
                return false;
            }
            // importPostData() copies the comment fields into the quote, so an empty value changes it too
            if (array_key_exists($param, $comment) && (!is_scalar($comment[$param]) || (int) $comment[$param] !== $current)) {
                return false;
            }
        }

        return true;
    }
}
