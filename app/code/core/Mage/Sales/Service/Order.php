<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

use Maho\ApiPlatform\Trait\DateRangeFilterTrait;
use Maho\ApiPlatform\Trait\FilterValueTrait;

/**
 * Places orders from carts, finds orders, and cancels, holds, invoices, ships and refunds them.
 */
class Mage_Sales_Service_Order
{
    use DateRangeFilterTrait;
    use FilterValueTrait;

    /**
     * Place order from quote
     *
     * @param \Mage_Sales_Model_Quote $quote Quote to convert to order
     * @param string|null $guestEmail Guest email (for guest checkout)
     * @param string|null $orderNote Order notes
     * @param float|null $cashTendered Cash tendered (for POS)
     * @param int|null $employeeId Employee ID (for POS)
     * @return array [order, changeAmount]
     */
    public function place(
        \Mage_Sales_Model_Quote $quote,
        ?string $guestEmail = null,
        ?string $orderNote = null,
        ?float $cashTendered = null,
        ?int $employeeId = null,
    ): array {
        // Validate quote
        if (!$quote->getId() || !$quote->getIsActive()) {
            throw new \Mage_Core_Exception('Cart is not active or does not exist');
        }

        // Validate quote has items
        if ($quote->getItemsCount() == 0) {
            throw new \Mage_Core_Exception('Cart is empty');
        }

        // A cart assigned to a customer before its guest flag was cleared still carries it
        $quote->setCustomerIsGuest(!$quote->getCustomerId());
        // The cart keeps the email the account had when the customer was set on it
        $accountEmail = $quote->getCustomerId() ? $quote->getCustomer()->getEmail() : null;
        if ($accountEmail) {
            $quote->setCustomerEmail($accountEmail);
        }

        // Validate addresses
        if (!$quote->isVirtual()) {
            $shippingAddress = $quote->getShippingAddress();
            if (!$shippingAddress->getShippingMethod()) {
                throw new \Mage_Core_Exception('Shipping method is not set');
            }
        }

        $billingAddress = $quote->getBillingAddress();
        if (!$billingAddress->getFirstname()) {
            throw new \Mage_Core_Exception('Billing address is not set');
        }

        // Validate payment method
        $payment = $quote->getPayment();
        if (!$payment->getMethod()) {
            throw new \Mage_Core_Exception('Payment method is not set');
        }

        // Set guest email if provided
        if ($guestEmail && $quote->getCustomerIsGuest()) {
            $quote->setCustomerEmail($guestEmail);
        }
<<<<<<< HEAD
=======
        if ($orderNote) {
            $quote->setCustomerNote($orderNote)->setCustomerNoteNotify(false);
        }

        Mage::dispatchEvent('sales_api_place_order_before', [
            'quote' => $quote,
            'payment_method' => $quote->getPayment()->getMethod() ?: null,
            'shipping_method' => $quote->isVirtual() ? null : ($quote->getShippingAddress()->getShippingMethod() ?: null),
        ]);
        $order = $this->submit($quote, $actor, $agreementIds, sendConfirmation: $sendConfirmation);

        return [
            'order' => $order,
            'accessToken' => $order->getData('guest_access_token') ?: null,
        ];
    }

    /**
     * Keep the proof that the customer of $order accepted $agreementIds. A failure is logged and does not stop the
     * order, which is already saved.
     *
     * @param list<int|string> $agreementIds
     */
    protected function recordAgreementAcceptances(Order $order, \Mage_Sales_Model_Quote $quote, array $agreementIds): void
    {
        try {
            $template = Mage::getModel('checkout/agreement_acceptance')
                ->setCustomerId($order->getCustomerId() ?: null)
                ->setEmail($order->getCustomerEmail())
                ->setOrderId((int) $order->getId())
                ->setStoreId((int) $order->getStoreId())
                ->setContext(Mage_Checkout_Model_Agreement_Acceptance::CONTEXT_CHECKOUT)
                ->setRemoteIp($order->getRemoteIp() ?: $quote->getRemoteIp())
                ->setUserAgent($quote->getRemoteUserAgent());
            Mage::getService('checkout/agreement')->recordAcceptances(
                array_map(intval(...), $agreementIds),
                Mage_Checkout_Model_Agreement::LOCATION_CHECKOUT,
                $template,
            );
        } catch (Throwable $e) {
            Mage::logException($e);
        }
    }

    /**
     * Check that $quote can become an order. A Customer must reach the minimum order amount, and must accept each
     * required agreement in $agreementIds. A Customer order of a cart with no customer needs a store that allows
     * guest checkout, a valid email and the fields of the Checkout Registration form. Staff places a guest order in
     * any store.
     *
     * @param list<int|string>|null $agreementIds null when the flow of the caller has no agreements step
     * @throws Mage_Core_Exception when the cart is not active or is empty, or its customer cannot use its store
     * @throws Mage_Core_Exception_Forbidden when the store does not allow the guest order of a Customer
     * @throws Mage_Core_Exception_Input one error for each other rule that $quote breaks
     */
    public function validateQuote(\Mage_Sales_Model_Quote $quote, Actor $actor, ?array $agreementIds = null): void
    {
        $helper = Mage::helper('sales');
        // The admin order create keeps its cart inactive, so that the storefront does not show it
        if ($quote->getIsActive() === false && !$quote->getIsSuperMode()) {
            throw new Mage_Core_Exception($helper->__('Cart is not active or does not exist'));
        }
        if ($quote->getCustomerId() && $quote->getCustomer()->getId()) {
            $this->getCartService()->assertCustomerInStore($quote->getCustomer(), (int) $quote->getStoreId());
        }
        if (!$quote->getAllVisibleItems()) {
            throw new Mage_Core_Exception($helper->__('Cart is empty'));
        }
        if ($actor === Actor::Customer) {
            $this->assertGuestCheckoutAllowed($quote);
        }

        $errors = new Mage_Core_Exception_Input();
        foreach ($quote->getAllItems() as $item) {
            $messages = $item->getHasError() ? $item->getMessage(false) : [];
            foreach (is_array($messages) ? $messages : [] as $message) {
                $errors->addError('items', (string) $message);
            }
        }
        if ($quote->getHasError() && $errors->getErrors() === []) {
            foreach ($quote->getErrors() as $message) {
                $errors->addError('items', $message->getText());
            }
        }

        if ($actor === Actor::Customer) {
            if (!$quote->getCustomerId() && !$quote->getCustomerIsNew()) {
                // A caller that checks before submit(), such as PayPal, has the email and the name on the billing address only
                $this->prepareCustomerData($quote);
                $this->addCustomerDataErrors($quote, $errors);
            }
            $minimumAmountError = $this->getMinimumAmountError($quote);
            if ($minimumAmountError !== null) {
                $errors->addError('subtotal', $minimumAmountError);
            }
            if ($agreementIds !== null && array_diff(Mage::helper('checkout')->getRequiredAgreementIds(), $agreementIds) !== []) {
                $errors->addError('agreement_ids', Mage::helper('checkout')->__('Please agree to all the terms and conditions before placing the order.'));
            }
        }

        $cart = $this->getCartService();
        $addresses = ['billing_address' => $quote->getBillingAddress()];
        if (!$quote->isVirtual()) {
            $addresses['shipping_address'] = $quote->getShippingAddress();
        }
        foreach ($addresses as $field => $address) {
            try {
                $cart->validateAddress($address, $actor);
            } catch (Mage_Core_Exception_Input $e) {
                foreach ($e->getErrors() as $error) {
                    $errors->addError($field, $field === 'billing_address'
                        ? $helper->__('Please check billing address information. %s', $error['message'])
                        : $helper->__('Please check shipping address information. %s', $error['message']));
                }
            }
        }

        if (!$quote->isVirtual()) {
            $shippingMethod = (string) $quote->getShippingAddress()->getShippingMethod();
            try {
                if ($shippingMethod === '') {
                    Mage::throwException($helper->__('Please specify a shipping method.'));
                }
                $cart->assertShippingMethodAvailable($quote, $shippingMethod);
            } catch (Mage_Core_Exception $e) {
                $errors->addError('shipping_method', $e->getMessage());
            }
        }

        if (!$quote->getPayment()->getMethod()) {
            $errors->addError('payment_method', $helper->__('Please select a valid payment method.'));
        } elseif (!$this->isPaymentMethodAvailable($quote, $actor)) {
            $errors->addError('payment_method', $helper->__('The requested Payment Method is not available.'));
        }

        $errors->throwIfErrors();
    }

    /**
     * Tell if the payment method of $quote is still available for it. The cart can change after the selection of
     * the method, so the selection is not enough. The method must allow the channel of $actor, see
     * Mage_Checkout_Service_Cart::getPaymentChecks(): the admin for Staff, the checkout for Customer. The Minimum
     * and Maximum Order Total of the method apply to both. The country and the currency do not: a buyer can pay a
     * PayPal order before the check. A cart with a total of zero collects no payment, and a module such as the gift
     * card then leaves only the method "free" available, so only the channel applies to it.
     */
    private function isPaymentMethodAvailable(\Mage_Sales_Model_Quote $quote, Actor $actor): bool
    {
        $method = $quote->getPayment()->getMethodInstance();
        $method->setStore($quote->getStoreId());
        $checks = $this->getCartService()->getPaymentChecks($actor);
        $channel = $checks & (Mage_Payment_Model_Method_Abstract::CHECK_USE_INTERNAL | Mage_Payment_Model_Method_Abstract::CHECK_USE_CHECKOUT);
        if (!$method->isApplicableToQuote($quote, $channel)) {
            return false;
        }
        if ((float) $quote->getBaseGrandTotal() <= 0.0) {
            return true;
        }

        return $method->isAvailable($quote)
            && $method->isApplicableToQuote($quote, Mage_Payment_Model_Method_Abstract::CHECK_ORDER_TOTAL_MIN_MAX | Mage_Payment_Model_Method_Abstract::CHECK_ZERO_TOTAL);
    }

    /**
     * Tell if the items of $order can go to a cart again: the store of the order allows reorders, the order is not on
     * hold or in payment review, and each of its products exists. A Customer also needs one catalog line, because the
     * storefront cart takes no custom line.
     */
    public function canReorder(Order $order, Actor $actor): bool
    {
        if (!Mage::helper('sales/reorder')->isAllowed($order->getStore())) {
            return false;
        }

        return $actor === Actor::Staff ? $order->canReorderIgnoreSalable() : $order->canReorder();
    }

    /**
     * Return the message of the minimum order amount when the subtotal of $quote is below it, or null.
     */
    public function getMinimumAmountError(\Mage_Sales_Model_Quote $quote): ?string
    {
        if ($quote->validateMinimumAmount()) {
            return null;
        }

        return Mage::getStoreConfig('sales/minimum_order/error_message', $quote->getStoreId())
            ?: Mage::helper('checkout')->__('Subtotal must exceed minimum order amount');
    }

    /**
     * Place the order of $quote in the store scope of the caller. A caller whose scope is not the store of $quote
     * and is not the admin scope calls this method through Mage_Checkout_Service_Cart::inQuoteStoreScope(). The
     * admin scope places a backend order, so that a payment method applies MOTO handling (issue #1337). The checks
     * of validateQuote() run first. Then, under a lock on the cart, the gift cards and the totals are checked again,
     * the addresses go to the address book as addToAddressBook() tells, the order is saved, and the cart is closed.
     * A guest order gets an access token. Then $afterSave runs with the order, the new order email follows
     * $sendConfirmation, and checkout_submit_all_after fires once.
     *
     * @param list<int|string>|null $agreementIds the agreements that a Customer accepted, or null when the flow of
     *                                            the caller has no agreements step
     * @param array<string, mixed> $orderData the fields that the order gets before its save, such as the relation
     *                                        of an order edit
     * @param bool|null $sendConfirmation null: Staff sends the email, and a Customer sends it when the payment
     *                                    method does not redirect to a third party and the order allows the email
     * @param (callable(Order): void)|null $afterSave the step of the caller between the save and the email, such as
     *                                                 an event of its own, whose observer can stop the email
     * @throws Mage_Core_Exception_Conflict another placement of $quote is in progress, or $quote has an order
     * @throws Mage_Core_Exception_Input see validateQuote()
     * @throws Mage_Core_Exception
     */
    public function submit(
        \Mage_Sales_Model_Quote $quote,
        Actor $actor,
        ?array $agreementIds = null,
        array $orderData = [],
        ?bool $sendConfirmation = null,
        ?Mage_Sales_Model_Convert_Quote $convertor = null,
        ?callable $afterSave = null,
    ): Order {
        $this->prepareCustomerData($quote);
        $this->validateQuote($quote, $actor, $agreementIds);

        return $this->withQuoteLock($quote, function () use ($quote, $actor, $agreementIds, $orderData, $sendConfirmation, $convertor, $afterSave): Order {
            $order = $this->saveOrderOf($quote, $actor, $orderData, $convertor);
            if ($actor === Actor::Customer && $agreementIds) {
                $this->recordAgreementAcceptances($order, $quote, $agreementIds);
            }
            if ($afterSave) {
                $afterSave($order);
            }

            $redirects = (bool) $quote->getPayment()->getOrderPlaceRedirectUrl();
            if ($sendConfirmation ?? ($actor === Actor::Staff || (!$redirects && $order->getCanSendNewEmailFlag()))) {
                $this->sendNewOrderEmail($order);
            }
            Mage::dispatchEvent('checkout_submit_all_after', ['order' => $order, 'quote' => $quote]);

            return $order;
        });
    }

    /**
     * Place the order of $quote as submit() does, but send no email and do not dispatch checkout_submit_all_after:
     * the caller does both. Only Mage_Sales_Model_Service_Quote calls this method, because the callers of its
     * submitOrder() dispatch the event themselves.
     *
     * @param array<string, mixed> $orderData
     * @throws Mage_Core_Exception_Conflict|Mage_Core_Exception_Input|Mage_Core_Exception as submit() does
     */
    public function submitWithoutNotice(
        \Mage_Sales_Model_Quote $quote,
        Actor $actor,
        array $orderData = [],
        ?Mage_Sales_Model_Convert_Quote $convertor = null,
    ): Order {
        $this->prepareCustomerData($quote);
        $this->validateQuote($quote, $actor);

        return $this->withQuoteLock($quote, fn(): Order => $this->saveOrderOf($quote, $actor, $orderData, $convertor));
    }

    /**
     * Save the order of $quote and close the cart, for a caller that holds the placement lock of $quote.
     *
     * @param array<string, mixed> $orderData
     */
    private function saveOrderOf(
        \Mage_Sales_Model_Quote $quote,
        Actor $actor,
        array $orderData,
        ?Mage_Sales_Model_Convert_Quote $convertor,
    ): Order {
        if (!$quote->getCustomerId() && !$quote->getCustomerIsNew()) {
            $orderData['guest_access_token'] = $this->generateAccessToken();
        } else {
            $this->addToAddressBook($quote);
        }
        $order = $this->convert($quote, $actor, $orderData, $convertor ?? Mage::getModel('sales/convert_quote'));
        $quote->save();

        return $order;
    }

    /**
     * Give a customer order the email of the account and no guest flag, give a guest order without an email the
     * email of the billing address, and give an order without a customer name the name of the account or of the
     * billing address.
     */
    private function prepareCustomerData(\Mage_Sales_Model_Quote $quote): void
    {
        if ($quote->getCustomerId()) {
            // A cart assigned to a customer before its guest flag was cleared still carries it
            $quote->setCustomerIsGuest(false);
            // The cart keeps the email the account had when the customer was set on it
            $accountEmail = $quote->getCustomer()->getEmail();
            if ($accountEmail) {
                $quote->setCustomerEmail($accountEmail);
            }
        } elseif (!$quote->getCustomerEmail() && $quote->getBillingAddress()->getEmail()) {
            $quote->setCustomerEmail($quote->getBillingAddress()->getEmail());
        }
>>>>>>> efbd565f (Fixed REST guests and customers reading products, categories and blog posts that the storefront does not show (#2153))

        // Prefer the account name, so an API order matches the storefront and the admin.
        if (!$quote->getCustomerFirstname()) {
            $nameSource = $quote->getCustomer()->getFirstname() ? $quote->getCustomer() : $billingAddress;
            foreach (\Mage::getConfig()->getFieldset('customer_account') as $code => $node) {
                if ($node->is('name') && $node->to_quote) {
                    $targetCode = (string) $node->to_quote;
                    $quote->setDataUsingMethod($targetCode === '*' ? $code : $targetCode, $nameSource->getDataUsingMethod($code));
                }
            }
        }

        // Set employee ID for POS orders
        if ($employeeId) {
            $quote->setData('employee_id', $employeeId);
        }

        // Serialize concurrent placement attempts on the same quote. Without
        // this, two simultaneous POSTs both pass the is_active check above and
        // submit the same cart twice, duplicate orders, double inventory
        // decrement. The lock gives us a per-quote critical section that
        // releases on disconnect, so a crashed worker can't deadlock the cart.
        $resource = \Mage::getSingleton('core/resource');
        $write = $resource->getConnection('core_write');
        $lockName = 'maho_quote_place_order:' . (int) $quote->getId();
        if (!$write->getLock($lockName, 5)) {
            throw new \Mage_Core_Exception_Conflict('Order placement is already in progress for this cart');
        }

        try {
            // Re-read is_active under the lock, another request may have
            // converted this quote while we were waiting.
            $stillActive = (int) $write->fetchOne(
                $write->select()
                    ->from($resource->getTableName('sales/quote'), ['is_active'])
                    ->where('entity_id = ?', (int) $quote->getId()),
            );
            if ($stillActive !== 1) {
                throw new \Mage_Core_Exception_Conflict('Cart is no longer active');
            }

            // Re-validate gift-card balances against the live DB under the lock,
            // immediately before consuming them, a card spent elsewhere since
            // apply time must not discount this order. Collect totals once more
            // so submitAll() converts the freshly revalidated amounts.
            \Mage::getService('checkout/cart')->revalidateGiftcards($quote);
            // Restated together: submitAll() copies the currency off the quote,
            // and the totals were just converted at the live one.
            $quote->collectTotals()->refreshCurrencyStamp();

            // Validate cash tendered covers the total BEFORE creating the order.
            // Checking after submitAll() would place the order and decrement
            // inventory, then throw, leaving an orphaned order that a retry can't
            // recover (the quote is already inactive).
            if ($cashTendered !== null
                && $payment->getMethod() === 'cashondelivery'
                && $cashTendered < (float) $quote->getGrandTotal()
            ) {
                throw new \Mage_Core_Exception('Insufficient cash tendered');
            }

            // Convert quote to order
            $service = \Mage::getModel('sales/service_quote', $quote);
            $service->submitAll();

            $order = $service->getOrder();

            if (!$order || !$order->getId()) {
                throw new \RuntimeException('Failed to create order');
            }

            // Generate access token for guest orders
            $accessToken = null;
            if (!$order->getCustomerId()) {
                $accessToken = $this->generateAccessToken();
                $order->setData('guest_access_token', $accessToken);
                $order->save();
            }

            // Persist the note both as the readable customer_note snapshot and
            // as a status-history entry, so the placement orderNote round-trips
            // through the order read surface.
            if ($orderNote) {
                $order->setCustomerNote($orderNote);
                $order->save();
                $order->addStatusHistoryComment($orderNote, false)
                    ->setIsCustomerNotified(false)
                    ->save();
            }

            // Calculate change and persist cash details on the ORDER payment.
            // $payment above is the quote's payment, which is discarded once the
            // quote is deactivated; receipts read $order->getPayment(). Sufficiency
            // was already validated before submitAll(), so change is never negative.
            $changeAmount = null;
            if ($cashTendered !== null && $payment->getMethod() === 'cashondelivery') {
                $changeAmount = $cashTendered - (float) $order->getGrandTotal();
                $orderPayment = $order->getPayment();
                $orderPayment->setAdditionalInformation('cash_tendered', $cashTendered);
                $orderPayment->setAdditionalInformation('change_amount', $changeAmount);
                $orderPayment->save();
            }

            // Deactivate quote
            $quote->setIsActive(false);
            $quote->save();

            return [
                'order' => $order,
                'accessToken' => $accessToken,
                'changeAmount' => $changeAmount,
            ];
        } finally {
            $write->releaseLock($lockName);
        }
    }

    /**
     * Get an order by its id.
     */
    public function getById(int $orderId): ?\Mage_Sales_Model_Order
    {
        $order = \Mage::getModel('sales/order')->load($orderId);

        return $order->getId() ? $order : null;
    }

    /**
     * Get an order by its increment id.
     */
    public function getByIncrementId(string $incrementId): ?\Mage_Sales_Model_Order
    {
        $order = \Mage::getModel('sales/order')->loadByIncrementId($incrementId);

        return $order->getId() ? $order : null;
    }

    /**
     * Get guest order by increment ID and access token
     *
     * @param string $incrementId Order increment ID
     * @param string $accessToken Guest access token
     */
    public function getForGuest(string $incrementId, string $accessToken): ?\Mage_Sales_Model_Order
    {
        $order = \Mage::getModel('sales/order')->loadByIncrementId($incrementId);

        if (!$order->getId()) {
            return null;
        }

        // Verify access token matches
        $storedToken = $order->getData('guest_access_token');
        if (!$storedToken || !hash_equals($storedToken, $accessToken)) {
            return null;
        }

        return $order;
    }

    /**
     * Get all orders with billing address joined (no N+1 queries).
     *
     * @param array<string, mixed> $filters status, state, storeId, customerId, email,
     *   emailLike, incrementId, search, createdFrom, createdTo, updatedSince (`since` is
     *   accepted as the legacy name for the last)
     * @param int[]|null $allowedStoreIds Token store allowlist; null means unrestricted
     * @return array{orders: array, total: int}
     */
    public function getList(
        int $page = 1,
        int $pageSize = 20,
        #[\SensitiveParameter]
        array $filters = [],
        ?array $allowedStoreIds = null,
    ): array {
        $collection = $this->buildOrderCollection($this->intFilter($filters, 'customerId'), $filters);

        if ($allowedStoreIds !== null) {
            $collection->getSelect()->where(
                'main_table.store_id IN (?)',
                $allowedStoreIds === [] ? [-1] : $allowedStoreIds,
            );
        }

        $email = $this->stringFilter($filters, 'email');
        $emailLike = $this->stringFilter($filters, 'emailLike');
        if ($email !== null) {
            $collection->addFieldToFilter('customer_email', $email);
        } elseif ($emailLike !== null && mb_strlen($emailLike) >= 3) {
            $collection->addFieldToFilter('customer_email', ['like' => '%' . $emailLike . '%']);
        }

        $incrementId = $this->stringFilter($filters, 'incrementId');
        if ($incrementId !== null) {
            $collection->addFieldToFilter('increment_id', $incrementId);
        }

        // Free-text search, like the admin order grid: every word must appear in the
        // order number, the email, the customer name, or the billing name (the only
        // name a guest order has). The billing address is joined by buildOrderCollection.
        $words = $this->searchWords($this->stringFilter($filters, 'search'));
        if ($words !== []) {
            $adapter = $collection->getConnection();
            foreach ($words as $word) {
                $like = '%' . $word . '%';
                $collection->getSelect()->where(implode(' OR ', array_map(
                    fn(string $column) => $adapter->prepareSqlCondition($column, ['like' => $like]),
                    ['main_table.increment_id', 'main_table.customer_email', 'main_table.customer_firstname',
                        'main_table.customer_lastname', 'billing_addr.firstname', 'billing_addr.lastname'],
                )), null, \Maho\Db\Select::TYPE_CONDITION);
            }
        }

        return $this->paginateAndPreload($collection, $page, $pageSize);
    }

    /**
     * Get customer orders with billing address joined (no N+1 queries).
     *
     * @param int $customerId Customer ID
     * @param int $page Page number
     * @param int $pageSize Page size
     * @param string|null $status Filter by status
     * @param string|null $since Filter by updated_at >= value (ISO datetime)
     * @return array{orders: array, total: int}
     */
    public function getListForCustomer(
        int $customerId,
        int $page = 1,
        int $pageSize = 20,
        ?string $status = null,
        ?string $since = null,
    ): array {
        $collection = $this->buildOrderCollection($customerId, ['status' => $status, 'since' => $since]);

        return $this->paginateAndPreload($collection, $page, $pageSize);
    }

    /**
     * Recent orders for the admin dashboard, newest first, optionally store-scoped.
     *
     * @return \Mage_Sales_Model_Order[]
     */
    public function getRecent(int $limit, ?int $storeId = null): array
    {
        $collection = $this->buildOrderCollection();
        if ($storeId !== null) {
            $collection->addFieldToFilter('store_id', $storeId);
        }

        return $this->paginateAndPreload($collection, 1, $limit)['orders'];
    }

    /**
     * Multi-field order search (increment id, customer email, first/last name),
     * newest first, optionally store-scoped.
     *
     * @return \Mage_Sales_Model_Order[]
     */
    public function search(string $query, ?int $storeId, int $limit): array
    {
        $collection = $this->buildOrderCollection();
        if ($storeId !== null) {
            $collection->addFieldToFilter('store_id', $storeId);
        }

        $escaped = addcslashes($query, '%_');
        $like = ['like' => "%{$escaped}%"];
        $collection->addFieldToFilter(
            ['increment_id', 'customer_email', 'customer_firstname', 'customer_lastname'],
            [$like, $like, $like, $like],
        );

        return $this->paginateAndPreload($collection, 1, $limit)['orders'];
    }

    /**
     * Build an order collection with billing address joined and common filters applied.
     *
     * @param int|null $customerId When set, restrict to this customer's orders
     * @param array<string, mixed> $filters
     */
    private function buildOrderCollection(
        ?int $customerId = null,
        array $filters = [],
    ): \Mage_Sales_Model_Resource_Order_Collection {
        $collection = \Mage::getModel('sales/order')->getCollection()
            ->setOrder('created_at', 'DESC');

        if ($customerId !== null) {
            $collection->addFieldToFilter('customer_id', $customerId);
        }

        $status = $this->stringFilter($filters, 'status');
        if ($status !== null) {
            $collection->addFieldToFilter('status', $status);
        }

        // Status is the merchant-visible label and can be renamed per install; state is
        // the fixed lifecycle stage behind it. Both are worth filtering on.
        $state = $this->stringFilter($filters, 'state');
        if ($state !== null) {
            $collection->addFieldToFilter('state', $state);
        }

        $storeId = $this->intFilter($filters, 'storeId');
        if ($storeId !== null) {
            $collection->addFieldToFilter('store_id', $storeId);
        }

        // `since` predates the createdFrom/createdTo/updatedSince set and means the same
        // as updatedSince; keep honouring it.
        $filters['updatedSince'] ??= $filters['since'] ?? null;
        $this->applyDateRangeFilters($collection, $filters);

        $resource = \Mage::getSingleton('core/resource');
        $collection->getSelect()->joinLeft(
            ['billing_addr' => $resource->getTableName('sales/order_address')],
            "billing_addr.parent_id = main_table.entity_id AND billing_addr.address_type = 'billing'",
            [
                'billing_addr_id' => 'billing_addr.entity_id',
                'billing_telephone' => 'billing_addr.telephone',
                'billing_firstname' => 'billing_addr.firstname',
                'billing_lastname' => 'billing_addr.lastname',
                'billing_company' => 'billing_addr.company',
                'billing_street' => 'billing_addr.street',
                'billing_city' => 'billing_addr.city',
                'billing_region' => 'billing_addr.region',
                'billing_postcode' => 'billing_addr.postcode',
                'billing_country_id' => 'billing_addr.country_id',
            ],
        );

        return $collection;
    }

    /**
     * Paginate an order collection and batch-preload visible items and
     * payments for the page. Without the payment preload, mapToDto's
     * $order->getPayment() lazy-loads a payment collection per order — one
     * extra query per row on every list response.
     *
     * @return array{orders: array, total: int}
     */
    private function paginateAndPreload(
        \Mage_Sales_Model_Resource_Order_Collection $collection,
        int $page,
        int $pageSize,
    ): array {
        $total = $collection->getSize();

        $collection->setPageSize($pageSize);
        $collection->setCurPage($page);

        $orders = [];
        $orderIds = [];
        foreach ($collection as $order) {
            $orders[] = $order;
            $orderIds[] = $order->getId();
        }

        if (!empty($orderIds)) {
            $itemCollection = \Mage::getModel('sales/order_item')->getCollection()
                ->addFieldToFilter('order_id', ['in' => $orderIds])
                ->addFieldToFilter('parent_item_id', ['null' => true]);

            $itemsByOrder = [];
            foreach ($itemCollection as $item) {
                $itemsByOrder[$item->getOrderId()][] = $item;
            }

            $paymentCollection = \Mage::getModel('sales/order_payment')->getCollection()
                ->addFieldToFilter('parent_id', ['in' => $orderIds]);

            // Keep the first payment per order, mirroring
            // Mage_Sales_Model_Order::getPayment()'s first-not-deleted pick.
            $paymentsByOrder = [];
            foreach ($paymentCollection as $payment) {
                $paymentsByOrder[$payment->getParentId()] ??= $payment;
            }

            foreach ($orders as $order) {
                $oid = $order->getId();
                if (isset($itemsByOrder[$oid])) {
                    $order->setData('_preloaded_items', $itemsByOrder[$oid]);
                }
                if (isset($paymentsByOrder[$oid])) {
                    $order->setData('_preloaded_payment', $paymentsByOrder[$oid]->setOrder($order));
                }
            }
        }

        return [
            'orders' => $orders,
            'total' => $total,
        ];
    }

    /**
     * Cancel order
     *
     * @param \Mage_Sales_Model_Order $order Order
     * @param string|null $reason Cancellation reason
     */
    public function cancel(\Mage_Sales_Model_Order $order, ?string $reason = null): \Mage_Sales_Model_Order
    {
        return $this->withOrderLock((int) $order->getId(), function () use ($order, $reason) {
            // Re-read under the lock so canCancel() sees live state: a concurrent
            // invoice/ship/cancel may have transitioned the order while we waited.
            $order->load((int) $order->getId());
            if (!$order->canCancel()) {
                throw new \Mage_Core_Exception_Conflict('Order cannot be cancelled');
            }

            try {
                $order->cancel();

                if ($reason) {
                    $order->addStatusHistoryComment('Order cancelled: ' . $reason, false)
                        ->setIsCustomerNotified(true);
                }

                $order->save();

                return $order;
            } catch (\Exception $e) {
                \Mage::logException($e);
                throw new \RuntimeException('Failed to cancel order');
            }
        });
    }

    /**
     * Put an order on hold. Serialized with the other state transitions through
     * the cross-request order lock so a hold can't race an invoice/ship/cancel.
     */
    public function hold(\Mage_Sales_Model_Order $order, ?string $reason = null): \Mage_Sales_Model_Order
    {
        return $this->withOrderLock((int) $order->getId(), function () use ($order, $reason) {
            $order->load((int) $order->getId());
            if (!$order->canHold()) {
                throw new \Mage_Core_Exception_Conflict('Order cannot be held');
            }

            try {
                $order->hold();
                if ($reason) {
                    $order->addStatusHistoryComment('Order held: ' . $reason, false);
                }
                $order->save();

                return $order;
            } catch (\Exception $e) {
                \Mage::logException($e);
                throw new \RuntimeException('Failed to hold order');
            }
        });
    }

    /**
     * Release an order from hold.
     */
    public function unhold(\Mage_Sales_Model_Order $order, ?string $reason = null): \Mage_Sales_Model_Order
    {
        return $this->withOrderLock((int) $order->getId(), function () use ($order, $reason) {
            $order->load((int) $order->getId());
            if (!$order->canUnhold()) {
                throw new \Mage_Core_Exception_Conflict('Order is not on hold');
            }

            try {
                $order->unhold();
                if ($reason) {
                    $order->addStatusHistoryComment('Order released from hold: ' . $reason, false);
                }
                $order->save();

                return $order;
            } catch (\Exception $e) {
                \Mage::logException($e);
                throw new \RuntimeException('Failed to unhold order');
            }
        });
    }

    /**
     * Add order note
     *
     * @param \Mage_Sales_Model_Order $order Order
     * @param string $note Note text
     * @param bool $notifyCustomer Notify customer
     * @param bool $visibleOnFront Visible on frontend
     * @param string|null $status New order status; the order refuses one not assigned to its current state
     */
    public function addNote(
        \Mage_Sales_Model_Order $order,
        string $note,
        bool $notifyCustomer = false,
        bool $visibleOnFront = false,
        ?string $status = null,
    ): \Mage_Sales_Model_Order {
        $order->addStatusHistoryComment($note, $status ?? false)
            ->setIsCustomerNotified($notifyCustomer)
            ->setIsVisibleOnFront((bool) $visibleOnFront);

        $order->save();

        return $order;
    }

    /**
     * Get order status history. A customer or guest reader gets only the entries that are
     * visible on the storefront; a backend reader gets every entry.
     *
     * @param \Mage_Sales_Model_Order $order Order
     * @return array Order notes
     */
    public function getNotes(\Mage_Sales_Model_Order $order, bool $visibleOnly = false): array
    {
        $notes = [];

        // Newest first, as the admin shows them. The collection loads in that order, but a
        // comment added in this request sits at its end, so sort again.
        $history = array_values($order->getStatusHistoryCollection()->getItems());
        usort($history, fn($a, $b) => [(string) $b->getCreatedAt(), (int) $b->getId()] <=> [(string) $a->getCreatedAt(), (int) $a->getId()]);

        foreach ($history as $status) {
            if ($visibleOnly && ($status->isDeleted() || !$status->getIsVisibleOnFront())) {
                continue;
            }

            $notes[] = [
                'note' => $status->getComment(),
                'status' => $status->getStatus(),
                'createdAt' => $status->getCreatedAt(),
                'isCustomerNotified' => (bool) $status->getIsCustomerNotified(),
                'isVisibleOnFront' => (bool) $status->getIsVisibleOnFront(),
            ];
        }

        return $notes;
    }

    /**
     * Get the shipments of an order, with their comments preloaded. A customer or guest reader gets
     * only the shipment comments that are visible on the storefront.
     *
     * @return list<\Mage_Sales_Model_Order_Shipment>
     */
    public function getShipments(\Mage_Sales_Model_Order $order, bool $visibleCommentsOnly = false): array
    {
        $models = [];
        foreach ($order->getShipmentsCollection() as $shipment) {
            $models[] = $shipment;
        }

        $commentsByShipment = [];
        if ($visibleCommentsOnly && $models !== []) {
            $comments = \Mage::getResourceModel('sales/order_shipment_comment_collection')
                ->addFieldToFilter('parent_id', ['in' => array_map(static fn($s): int => (int) $s->getId(), $models)])
                ->addVisibleOnFrontFilter();
            foreach ($comments as $comment) {
                $commentsByShipment[(int) $comment->getParentId()][] = $comment;
            }
        }

        // getShipmentsCollection() is cached on the order, so a preload left over from an earlier
        // call would otherwise leak the filtered set into a later backend read.
        foreach ($models as $shipment) {
            if ($visibleCommentsOnly) {
                $shipment->setData('_preloaded_comments', $commentsByShipment[(int) $shipment->getId()] ?? []);
            } else {
                $shipment->unsetData('_preloaded_comments');
            }
        }

        return $models;
    }

    /**
     * Invoice an order and email the invoice to the customer when $notifyCustomer is true.
     *
     * @param array<int, float> $qtys Order item id => qty to invoice. An empty map invoices every item.
     * @param string|null $captureCase One of the Mage_Sales_Model_Order_Invoice::CAPTURE_* and NOT_CAPTURE constants.
     * @throws \Mage_Core_Exception_Conflict When the order cannot be invoiced, or another request holds the order lock.
     * @throws \Mage_Core_Exception When a qty is not valid, or the invoice has no items.
     */
    public function invoice(
        \Mage_Sales_Model_Order $order,
        array $qtys = [],
        ?string $captureCase = null,
        ?string $comment = null,
        bool $notifyCustomer = false,
    ): \Mage_Sales_Model_Order_Invoice {
        $invoice = $this->withOrderLock((int) $order->getId(), function () use ($order, $qtys, $captureCase, $comment, $notifyCustomer) {
            // Re-read under the lock so canInvoice() reflects any invoice another
            // request created while we waited, otherwise both would register one.
            $order->clearRefundDocumentCollections();
            $order->load((int) $order->getId());
            if (!$order->canInvoice()) {
                throw new \Mage_Core_Exception_Conflict('Order cannot be invoiced (already fully invoiced or not in an invoiceable state)');
            }

            foreach ($qtys as $orderItemId => $qty) {
                $orderItem = $order->getItemById($orderItemId);
                // Dummy (bundle/configurable parent) items take their qty from the
                // order, so neither check applies to them.
                if (!$orderItem || $orderItem->isDummy()) {
                    continue;
                }
                if (!$orderItem->getIsQtyDecimal() && fmod($qty, 1.0) !== 0.0) {
                    throw new \Mage_Core_Exception("Order item {$orderItemId} does not accept a fractional qty");
                }
                if ($qty > (float) $orderItem->getQtyToInvoice()) {
                    throw new \Mage_Core_Exception("Qty to invoice for order item {$orderItemId} exceeds the qty available to invoice");
                }
            }

            $invoice = \Mage::getModel('sales/service_order', $order)->prepareInvoice($qtys);
            if (!$invoice->getTotalQty()) {
                throw new \Mage_Core_Exception('Cannot create invoice: no items to invoice');
            }

            if ($captureCase === \Mage_Sales_Model_Order_Invoice::CAPTURE_ONLINE && !$invoice->canCapture()) {
                throw new \Mage_Core_Exception('The order\'s payment method does not support online capture');
            }
            if ($captureCase !== null) {
                $invoice->setRequestedCaptureCase($captureCase);
            }

            if ($comment) {
                $invoice->addComment($comment, $notifyCustomer);
            }

            $invoice->register();
            $invoice->getOrder()->setIsInProcess();

            \Mage::getModel('core/resource_transaction')
                ->addObject($invoice)
                ->addObject($invoice->getOrder())
                ->save();

            return $invoice;
        });

        if ($notifyCustomer) {
            $invoice->sendEmail(true, $comment ?? '');
        }

        return $invoice;
    }

    /**
     * Capture an invoice.
     *
     * @throws \Mage_Core_Exception_Conflict When the invoice cannot be captured, or another request holds the order lock.
     */
    public function captureInvoice(\Mage_Sales_Model_Order_Invoice $invoice): \Mage_Sales_Model_Order_Invoice
    {
        return $this->changeInvoice($invoice, 'capture');
    }

    /**
     * Void an invoice.
     *
     * @throws \Mage_Core_Exception_Conflict When the invoice cannot be voided, or another request holds the order lock.
     */
    public function voidInvoice(\Mage_Sales_Model_Order_Invoice $invoice): \Mage_Sales_Model_Order_Invoice
    {
        return $this->changeInvoice($invoice, 'void');
    }

    /**
     * Cancel an invoice.
     *
     * @throws \Mage_Core_Exception_Conflict When the invoice cannot be canceled, or another request holds the order lock.
     */
    public function cancelInvoice(\Mage_Sales_Model_Order_Invoice $invoice): \Mage_Sales_Model_Order_Invoice
    {
        return $this->changeInvoice($invoice, 'cancel');
    }

    /**
     * @param 'capture'|'void'|'cancel' $action
     */
    private function changeInvoice(\Mage_Sales_Model_Order_Invoice $invoice, string $action): \Mage_Sales_Model_Order_Invoice
    {
        // Capture, void and cancel change the order totals, so they take the order lock too.
        return $this->withOrderLock((int) $invoice->getOrderId(), function () use ($invoice, $action) {
            // Re-read under the lock so the can*() checks reflect the live state.
            $invoice->load((int) $invoice->getId());

            $allowed = match ($action) {
                'capture' => $invoice->canCapture(),
                'void' => $invoice->canVoid(),
                'cancel' => $invoice->canCancel(),
            };
            if (!$allowed) {
                $past = match ($action) {
                    'capture' => 'captured',
                    'void' => 'voided',
                    'cancel' => 'canceled',
                };
                throw new \Mage_Core_Exception_Conflict("The invoice cannot be {$past} in its current state");
            }

            $invoice->{$action}();
            $invoice->getOrder()->setIsInProcess();

            \Mage::getModel('core/resource_transaction')
                ->addObject($invoice)
                ->addObject($invoice->getOrder())
                ->save();

            return $invoice;
        });
    }

    /**
     * Ship an order and email the shipment to the customer when $notifyCustomer is true.
     *
     * @param array<int, float> $qtys Order item id => qty to ship. An empty map ships every item.
     * @param list<\Mage_Sales_Model_Order_Shipment_Track> $tracks Tracking numbers to add to the shipment.
     * @throws \Mage_Core_Exception_Conflict When the order cannot be shipped, or another request holds the order lock.
     * @throws \Mage_Core_Exception When the shipment has no items.
     */
    public function ship(
        \Mage_Sales_Model_Order $order,
        array $qtys = [],
        array $tracks = [],
        ?string $comment = null,
        bool $notifyCustomer = false,
    ): \Mage_Sales_Model_Order_Shipment {
        $shipment = $this->withOrderLock((int) $order->getId(), function () use ($order, $qtys, $tracks, $comment, $notifyCustomer) {
            // Re-read under the lock so canShip() reflects any shipment another
            // request created while we waited, otherwise both would register one
            // and decrement inventory twice.
            $order->load((int) $order->getId());
            if (!$order->canShip()) {
                throw new \Mage_Core_Exception_Conflict('Order cannot be shipped (already fully shipped or not in a shippable state)');
            }

            $shipment = \Mage::getModel('sales/service_order', $order)->prepareShipment($qtys ?: null);
            if (!$shipment || !$shipment->getTotalQty()) {
                throw new \Mage_Core_Exception('Cannot create shipment: no items to ship');
            }

            foreach ($tracks as $track) {
                $shipment->addTrack($track);
            }

            if ($comment) {
                $shipment->addComment($comment, $notifyCustomer);
            }

            $shipment->register();

            // Without a change on the order itself its save() short-circuits, so the
            // qty_shipped that register() put on the items never persists.
            $shipment->getOrder()->setIsInProcess();

            \Mage::getModel('core/resource_transaction')
                ->addObject($shipment)
                ->addObject($shipment->getOrder())
                ->save();

            return $shipment;
        });

        if ($notifyCustomer) {
            $shipment->sendEmail(true, $comment ?? '');
        }

        return $shipment;
    }

    /**
     * Create a credit memo for an order.
     *
     * Both admin API paths refund through this method, so the money rules stay
     * in one place: the refund never exceeds the order's refundable balance, and
     * a memo that refunds nothing is not a refund.
     *
     * @param array<string, mixed> $data Credit memo data for prepareCreditmemo().
     * @param array<int, bool> $backToStockItemIds Order item ids to return to stock.
     * @throws \Mage_Core_Exception_Conflict When the state of the order does not allow a refund, or another request holds the order lock.
     * @throws \Mage_Core_Exception When the refund breaks a money rule.
     * @throws \Exception When the refund itself fails, for example at the payment gateway.
     */
    public function refund(
        \Mage_Sales_Model_Order $order,
        array $data,
        ?string $comment = null,
        bool $offlineRefund = true,
        array $backToStockItemIds = [],
    ): \Mage_Sales_Model_Order_Creditmemo {
        return $this->withOrderLock((int) $order->getId(), function () use ($order, $data, $comment, $offlineRefund, $backToStockItemIds) {
            $order->clearRefundDocumentCollections();
            // Re-read under the lock so canCreditmemo() sees the live
            // total_refunded, not a value another request changed while we waited.
            $order->load((int) $order->getId());
            if (!$order->canCreditmemo()) {
                throw new \Mage_Core_Exception_Conflict('Order cannot be refunded (already fully refunded or not in a refundable state)');
            }

            /** @var \Mage_Sales_Model_Service_Order $service */
            $service = \Mage::getModel('sales/service_order', $order);
            $creditmemo = $service->prepareCreditmemo($data);
            if (!$creditmemo) {
                \Mage::throwException('Cannot create credit memo: no items to refund');
            }

            // The payment refunds online only against the invoice of the capture. Without
            // one it refunds nothing at the gateway, yet the order would count the memo
            // as refunded online.
            if (!$offlineRefund && !$creditmemo->getInvoice()) {
                \Mage::throwException('Cannot refund online: the credit memo has no invoice. Refund it offline.');
            }

            // Cap the refund at what the order can still refund, so an inflated
            // adjustment cannot over-refund or mint excess store credit.
            $refundable = (float) $order->getBaseTotalPaid() - (float) $order->getBaseTotalRefunded();
            if ((float) $creditmemo->getBaseGrandTotal() > $refundable + 0.0001) {
                \Mage::throwException('Refund amount exceeds the order\'s refundable balance');
            }

            // Same rule as the admin form. A free order opts out through the flag.
            if ((float) $creditmemo->getBaseGrandTotal() <= 0 && !$creditmemo->getAllowZeroGrandTotal()) {
                \Mage::throwException('Credit memo total must be greater than zero');
            }

            foreach ($creditmemo->getAllItems() as $creditmemoItem) {
                if (isset($backToStockItemIds[(int) $creditmemoItem->getOrderItemId()])) {
                    $creditmemoItem->setBackToStock();
                }
            }

            if ($offlineRefund) {
                $creditmemo->setOfflineRequested(true);
            }
            $creditmemo->setPaymentRefundDisallowed($offlineRefund ? 1.0 : 0.0);

            // Add the comment before register/save so it is persisted with the
            // credit memo. A separate save after the commit would re-trigger the
            // post-save observers on an already-refunded memo.
            if ($comment) {
                $creditmemo->addComment($comment, false);
            }

            $creditmemo->register();

            \Mage::getModel('core/resource_transaction')
                ->addObject($creditmemo)
                ->addObject($order)
                ->save();

            return $creditmemo;
        });
    }

    /**
     * Run a state-changing operation while holding a per-order advisory lock.
     *
     * All order mutations (invoice, ship, cancel, refund) share one lock name so
     * two concurrent requests can't both pass their can*() guard and both mutate
     * the same order, duplicate invoices/shipments or double-cancel side effects.
     * The lock releases on disconnect, so a crashed worker can't wedge the order.
     */
    private function withOrderLock(int $orderId, callable $operation): mixed
    {
        $write = \Mage::getSingleton('core/resource')->getConnection('core_write');
        $lockName = 'maho_order_mutate:' . $orderId;
        if (!$write->getLock($lockName, 5)) {
            throw new \Mage_Core_Exception_Conflict('Another operation is already in progress for this order');
        }

        try {
            return $operation();
        } finally {
            $write->releaseLock($lockName);
        }
    }

    /**
     * Generate secure access token for guest orders
     *
     * @return string Cryptographically secure random token
     */
    private function generateAccessToken(): string
    {
        // Generate 32 bytes of random data and convert to hex (64 characters)
        return bin2hex(random_bytes(32));
    }
}
