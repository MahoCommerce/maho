<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2018-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Checkout
 */

declare(strict_types=1);

/**
 * @phpstan-type StepResult array{}|array{error: int, message: string|list<string>}
 * The fields of one step of the onepage checkout form, as the browser posts them. An array is a field with several
 * inputs, such as the lines of street.
 * @phpstan-type StepPost array<string, string|array<int|string, string>>
 */
class Mage_Checkout_Model_Type_Onepage
{
    /**
     * Checkout types: Checkout as Guest, Register, Logged In Customer
     */
    public const string METHOD_GUEST    = 'guest';
    public const string METHOD_REGISTER = 'register';
    public const string METHOD_CUSTOMER = 'customer';

    /**
     * Error message of "customer already exists"
     */
    private string $_customerEmailExistsMessage = '';

    protected ?Mage_Customer_Model_Session $_customerSession = null;

    protected ?Mage_Checkout_Model_Session $_checkoutSession = null;

    protected ?Mage_Sales_Model_Quote $_quote = null;

    protected ?Mage_Checkout_Helper_Data $_helper = null;

    /**
     * Class constructor
     * Set customer already exists message
     */
    public function __construct()
    {
        $this->_helper = Mage::helper('checkout');
        $this->_customerEmailExistsMessage = Mage::helper('checkout')->__('There is already a customer registered using this email address. Please login using this email address or enter a different email address to register your account.');
        $this->_checkoutSession = Mage::getSingleton('checkout/session');
        $this->_customerSession = Mage::getSingleton('customer/session');
    }

    /**
     * Get frontend checkout session object
     */
    public function getCheckout(): ?Mage_Checkout_Model_Session
    {
        return $this->_checkoutSession;
    }

    public function getQuote(): ?Mage_Sales_Model_Quote
    {
        return $this->_quote ?? $this->_checkoutSession->getQuote();
    }

    /**
     * Declare checkout quote instance
     */
    public function setQuote(Mage_Sales_Model_Quote $quote): static
    {
        $this->_quote = $quote;
        return $this;
    }

    public function getCustomerSession(): ?Mage_Customer_Model_Session
    {
        return $this->_customerSession;
    }

    /**
     * Initialize quote state to be valid for one page checkout
     */
    public function initCheckout(): static
    {
        $checkout = $this->getCheckout();
        $customerSession = $this->getCustomerSession();
        foreach (array_keys($checkout->getSteps() ?? []) as $step) {
            // Only billing is allowed initially, other steps unlock as checkout progresses
            if ($step !== 'billing') {
                $checkout->setStepData($step, 'allow', false);
            }
        }

        /*
        * want to load the correct customer information by assigning to address
        * instead of just loading from sales/quote_address
        */
        $customer = $customerSession->getCustomer();
        if ($customer) {
            $this->getQuote()->assignCustomer($customer);

            // Single saved address used for both: default the shipping radio to
            // "same as billing". Render-scoped flag, the quote is not re-saved here.
            $defaultBilling = $customer->getDefaultBilling();
            if ($defaultBilling && $defaultBilling == $customer->getDefaultShipping()) {
                $this->getQuote()->getShippingAddress()->setSameAsBilling();
            }
        }
        return $this;
    }

    /**
     * Get quote checkout method
     */
    public function getCheckoutMethod(): string
    {
        return Mage::helper('checkout')->getCheckoutMethod($this->getQuote());
    }

    /**
     * Specify checkout method
     *
     * @return StepResult
     */
    public function saveCheckoutMethod(?string $method): array
    {
        if (empty($method)) {
            return ['error' => -1, 'message' => Mage::helper('checkout')->__('Invalid data.')];
        }

        $this->getQuote()->setCheckoutMethod($method)->save();
        $this->getCheckout()->setStepData('billing', 'allow', true);
        return [];
    }

    /**
     * Get customer address by identifier
     */
    public function getAddress(int $addressId): Mage_Customer_Model_Address
    {
        $address = Mage::getModel('customer/address')->load((int) $addressId);
        $address->explodeStreetAddress();
        if ($address->getRegionId()) {
            $address->setRegion((string) $address->getRegionId());
        }
        return $address;
    }

    /**
     * Save billing address information to quote
     * This method is called by One Page Checkout JS (AJAX) while saving the billing information.
     *
     * @param StepPost $data
     * @return StepResult
     * @throws Mage_Core_Exception
     */
    public function saveBilling(?array $data, int $customerAddressId): array
    {
        if (empty($data)) {
            return ['error' => -1, 'message' => Mage::helper('checkout')->__('Invalid data.')];
        }

        $quote = $this->getQuote();
        $address = $quote->getBillingAddress();
        try {
            if ($customerAddressId) {
                $this->_getCartService()->useCustomerAddress($quote, Mage_Sales_Model_Quote_Address::TYPE_BILLING, $customerAddressId);
            } else {
                $this->_importAddressForm($address, $data);
                $address->setCustomerAddressId(null);
                // Additional form data, not fetched by extractData (as it fetches only attributes)
                $address->setSaveInAddressBook(!empty($data['save_in_address_book']));
                $this->_getCartService()->validateAddress($address);
            }
        } catch (Mage_Core_Exception_Input $e) {
            return ['error' => 1, 'message' => array_column($e->getErrors(), 'message')];
        } catch (Mage_Core_Exception $e) {
            return ['error' => 1, 'message' => $e->getMessage()];
        }

        // set email for newly created user
        if (!$address->getEmail() && $quote->getCustomerEmail()) {
            $address->setEmail($quote->getCustomerEmail());
        }

        if (($result = $this->_validateCustomerData($data)) !== true) {
            return $result;
        }

        if (!$quote->getCustomerId() && self::METHOD_REGISTER == $quote->getCheckoutMethod()) {
            if ($this->_customerEmailExists($address->getEmail(), Mage::app()->getWebsite()->getId())) {
                return ['error' => 1, 'message' => $this->_customerEmailExistsMessage];
            }
        }

        if (!$quote->isVirtual() && (int) ($data['use_for_shipping'] ?? 0) === 1) {
            $this->getCheckout()->setStepData('shipping', 'complete', true);
            $this->_setCartCouponCode();
            $this->_getCartService()->useBillingForShipping($quote);
        } else {
            if (!$quote->isVirtual()) {
                $quote->getShippingAddress()->setSameAsBilling(false);
            }
            $this->_getCartService()->collectAndSave($quote);
        }

        if (!$quote->isVirtual() && $this->getCheckout()->getStepData('shipping', 'complete') == true) {
            //Recollect Shipping rates for shipping methods
            $quote->getShippingAddress()->setCollectShippingRates();
        }

        $this->getCheckout()
            ->setStepData('billing', 'allow', true)
            ->setStepData('billing', 'complete', true)
            ->setStepData('shipping', 'allow', true);

        return [];
    }

    /**
     * Put the fields of the address form of $data into $address. A field of the form that $data does not hold is
     * emptied.
     *
     * @param StepPost $data
     */
    protected function _importAddressForm(Mage_Sales_Model_Quote_Address $address, array $data): void
    {
        /** @var Mage_Customer_Model_Form $addressForm */
        $addressForm = Mage::getModel('customer/form');
        $addressForm->setFormCode('customer_address_edit')
            ->setEntityType('customer_address')
            ->setEntity($address)
            ->setIsAjaxRequest(Mage::app()->getRequest()->isAjax());
        // emulate request object
        $addressForm->compactData($addressForm->extractData($addressForm->prepareRequest($data)));
        foreach ($addressForm->getAttributes() as $attribute) {
            if (!isset($data[$attribute->getAttributeCode()])) {
                $address->setData($attribute->getAttributeCode());
            }
        }
    }

    protected function _getCartService(): Mage_Checkout_Service_Cart
    {
        return Mage::getService('checkout/cart');
    }

    /**
     * Validate customer data and set some its data for further usage in quote
     * Will return either true or array with error messages
     *
     * @param StepPost $data
     * @return true|array{error: int, message: string}
     */
    protected function _validateCustomerData(array $data): true|array
    {
        $quote = $this->getQuote();
        // The billing form shows no customer fields to a logged-in customer, who could not fix an error
        if ($quote->getCustomerId()) {
            return true;
        }

        /** @var Mage_Customer_Model_Form $customerForm */
        $customerForm = Mage::getModel('customer/form');
        $customerForm->setFormCode('checkout_register')
            ->setIsAjaxRequest(Mage::app()->getRequest()->isAjax());

        /** @var Mage_Customer_Model_Customer $customer */
        $customer = Mage::getModel('customer/customer');
        $customerForm->setEntity($customer);
        $customerRequest = $customerForm->prepareRequest($data);
        $customerData = $customerForm->extractData($customerRequest);

        $customerForm->compactData($customerData);
        if ($quote->getCheckoutMethod() != self::METHOD_REGISTER) {
            // set NOT LOGGED IN group id explicitly,
            // otherwise copyFieldset('customer_account', 'to_quote') will fill it with default group id value
            $customer->setGroupId(Mage_Customer_Model_Group::NOT_LOGGED_IN_ID);
        }
        Mage::helper('core')->copyFieldset('customer_account', 'to_quote', $customer, $quote);
        try {
            Mage::getService('sales/order')->validateCustomerData($quote);
        } catch (Mage_Core_Exception_Input $e) {
            return [
                'error'     => -1,
                'message'   => implode(', ', array_column($e->getErrors(), 'message')),
            ];
        }

        if ($quote->getCheckoutMethod() == self::METHOD_REGISTER) {
            // set customer password
            $password = $customerRequest->getParam('customer_password');
            $confirmation = $customerRequest->getParam('confirm_password');
            $customer->setPassword(is_string($password) ? $password : '');
            $customer->setPasswordConfirmation(is_string($confirmation) ? $confirmation : null);
        } else {
            // spoof customer password for guest
            $password = $customer->generatePassword();
            $customer->setPassword($password);
            $customer->setPasswordConfirmation($password);
        }

        $result = $customer->validate();
        if ($result !== true && is_array($result)) {
            return [
                'error'   => -1,
                'message' => implode(', ', $result),
            ];
        }

        if ($quote->getCheckoutMethod() == self::METHOD_REGISTER) {
            // save customer encrypted password in quote
            $quote->setPasswordHash($customer->encryptPassword($customer->getPassword()));
        }

        // copy customer/guest email to address
        $quote->getBillingAddress()->setEmail($customer->getEmail());

        return true;
    }

    /**
     * Save checkout shipping address
     *
     * @param StepPost $data
     * @return StepResult
     */
    public function saveShipping(?array $data, int $customerAddressId): array
    {
        if (empty($data)) {
            return ['error' => -1, 'message' => Mage::helper('checkout')->__('Invalid data.')];
        }
        $quote = $this->getQuote();
        $address = $quote->getShippingAddress();
        $this->_setCartCouponCode();

        try {
            if ($customerAddressId) {
                $this->_getCartService()->useCustomerAddress($quote, Mage_Sales_Model_Quote_Address::TYPE_SHIPPING, $customerAddressId);
            } else {
                $this->_importAddressForm($address, $data);
                $address->setCustomerAddressId(null);
                // Additional form data, not fetched by extractData (as it fetches only attributes)
                $address->setSaveInAddressBook(!empty($data['save_in_address_book']));
                $address->setSameAsBilling(!empty($data['same_as_billing']));
                $address->setCollectShippingRates();
                $this->_getCartService()->validateAddress($address);
                $this->_getCartService()->collectAndSave($quote);
            }
        } catch (Mage_Core_Exception_Input $e) {
            return ['error' => 1, 'message' => array_column($e->getErrors(), 'message')];
        } catch (Mage_Core_Exception $e) {
            return ['error' => 1, 'message' => $e->getMessage()];
        }

        $this->getCheckout()
            ->setStepData('shipping', 'complete', true)
            ->setStepData('shipping_method', 'allow', true);

        return [];
    }

    /**
     * Specify quote shipping method
     *
     * @return StepResult
     */
    public function saveShippingMethod(?string $shippingMethod): array
    {
        if (empty($shippingMethod)) {
            return ['error' => -1, 'message' => Mage::helper('checkout')->__('Invalid shipping method.')];
        }
        try {
            $this->_getCartService()->selectShippingMethod($this->getQuote(), (string) $shippingMethod);
        } catch (Mage_Core_Exception $e) {
            return ['error' => -1, 'message' => $e->getMessage()];
        }

        $this->getCheckout()
            ->setStepData('shipping_method', 'complete', true)
            ->setStepData('payment', 'allow', true);

        return [];
    }

    /**
     * Specify quote payment method
     *
     * @param StepPost $data
     * @return StepResult
     * @throws Mage_Core_Exception when the method is not available for the cart, or refuses the data
     */
    public function savePayment(?array $data): array
    {
        if (empty($data)) {
            return ['error' => -1, 'message' => Mage::helper('checkout')->__('Invalid data.')];
        }
        $this->_getCartService()->selectPaymentMethod($this->getQuote(), (array) $data);
        $this->_completePaymentStep();

        return [];
    }

    /**
     * Specify the quote payment method without the data of its form, as the one-step checkout does when the customer
     * selects a method. Placing the order validates the payment data.
     *
     * @return array{}
     * @throws Mage_Core_Exception when the method is not available for the cart
     */
    public function savePaymentMethod(string $methodCode): array
    {
        $this->_getCartService()->selectPaymentMethodCode($this->getQuote(), $methodCode);
        $this->_completePaymentStep();

        return [];
    }

    protected function _completePaymentStep(): void
    {
        $this->getCheckout()
            ->setStepData('payment', 'complete', true)
            ->setStepData('review', 'allow', true);
    }

    /**
     * Mage_Sales_Service_Order::validateQuote() checks the quote when the order is placed. A subclass can add a check
     * of the one page checkout here.
     */
    public function validate(): void {}

    /**
     * Prepare quote for guest checkout order submit
     */
    protected function _prepareGuestQuote(): static
    {
        $quote = $this->getQuote();
        $quote->setCustomerId(null)
            ->setCustomerEmail($quote->getBillingAddress()->getEmail())
            ->setCustomerIsGuest()
            ->setCustomerGroupId(Mage_Customer_Model_Group::NOT_LOGGED_IN_ID);
        return $this;
    }

    /**
     * Prepare quote for customer registration and customer order submit. Mage_Sales_Service_Order::submit() adds the
     * addresses to the address book.
     */
    protected function _prepareNewCustomerQuote(): void
    {
        $quote = $this->getQuote();
        $customer = $quote->getCustomer();

        Mage::helper('core')->copyFieldset('checkout_onepage_quote', 'to_customer', $quote, $customer);
        $customer->setPassword($customer->decryptPassword($quote->getPasswordHash()));
        $quote->setCustomer($customer)
            ->setCustomerIsNew();
        $quote->setPasswordHash('');
    }

    /**
     * Prepare quote for customer order submit. Mage_Sales_Service_Order::submit() adds the addresses to the address
     * book.
     */
    protected function _prepareCustomerQuote(): void
    {
        $quote = $this->getQuote();
        $customer = $this->getCustomerSession()->getCustomer();
        if (!$customer->getId() && $quote->getCustomerId()) {
            $customer = Mage::getModel('customer/customer')->load($quote->getCustomerId());
        }
        $quote->setCustomer($customer);
    }

    /**
     * Log in the customer who registered in the checkout, or tell the customer to confirm the email first.
     * Mage_Customer_Service_Customer::register() sends the email.
     */
    protected function _involveNewCustomer(): static
    {
        $customer = $this->getQuote()->getCustomer();
        if ($customer->getConfirmation()) {
            $url = Mage::helper('customer')->getEmailConfirmationUrl($customer->getEmail());
            $this->getCustomerSession()->addSuccess(
                Mage::helper('customer')->__('Account confirmation is required. Please, check your e-mail for confirmation link. To resend confirmation email please %s.'),
                new \Maho\Message\Link(Mage::helper('customer')->__('click here'), $url),
            );
        } else {
            $this->getCustomerSession()
                 ->setRememberMe($this->_checkoutSession->getRememberMe())
                 ->loginById((int) $customer->getId());
        }
        return $this;
    }

    /**
     * Return true when $shownTotal, the grand total that the page showed to the customer, is the one of the cart.
     */
    public function isCurrentGrandTotal(float $shownTotal): bool
    {
        $quote = $this->getQuote();
        $store = $quote->getStore();

        return $store->roundPrice($quote->getGrandTotal()) === $store->roundPrice($shownTotal);
    }

    public function getTotalChangedMessage(): string
    {
        $quote = $this->getQuote();

        return Mage::helper('checkout')->__(
            'The total of your order is now %s. Check it and place the order again.',
            $quote->getStore()->formatPrice($quote->getGrandTotal(), false),
        );
    }

    /**
     * Create order based on checkout type. Create customer if necessary.
     *
     * @param list<int|string>|null $agreementIds the agreements that the customer accepted, or null when the flow
     *                                            of the caller has no agreements step
     * @throws Mage_Core_Exception
     */
    public function saveOrder(?array $agreementIds = null): static
    {
        $this->validate();
        $isNewCustomer = false;
        switch ($this->getCheckoutMethod()) {
            case self::METHOD_GUEST:
                $this->_prepareGuestQuote();
                break;
            case self::METHOD_REGISTER:
                $this->_prepareNewCustomerQuote();
                $isNewCustomer = true;
                break;
            default:
                $this->_prepareCustomerQuote();
                break;
        }

        $quote = $this->getQuote();
        // The order service runs this step after the save of the order. Then it sends the new order email, when the
        // payment method does not redirect to a third party and no observer of the event below stopped the email
        // with setCanSendNewEmailFlag(false), and it dispatches checkout_submit_all_after.
        $afterSave = function (Mage_Sales_Model_Order $order) use ($quote): void {
            $this->_checkoutSession->setLastQuoteId($quote->getId())
                ->setLastSuccessQuoteId($quote->getId() === null ? null : (int) $quote->getId())
                ->clearHelperData();

            Mage::dispatchEvent('checkout_type_onepage_save_order_after', ['order' => $order, 'quote' => $quote]);

            $this->_checkoutSession->setLastOrderId($order->getId())
                ->setRedirectUrl($quote->getPayment()->getOrderPlaceRedirectUrl())
                ->setLastRealOrderId($order->getIncrementId());

            // as well a billing agreement can be created
            $agreement = $order->getPayment()->getBillingAgreement();
            if ($agreement) {
                $this->_checkoutSession->setLastBillingAgreementId($agreement->getId());
            }
        };
        $placeOrder = function () use ($quote, $agreementIds, $afterSave): void {
            Mage::getService('sales/order')->submit($quote, Mage_Checkout_Model_Actor::Customer, $agreementIds, afterSave: $afterSave);
        };
        if ($isNewCustomer) {
            /** @var Mage_Customer_Service_Customer $customerService */
            $customerService = Mage::getService('customer/customer');
            $customerService->registerAtCheckout($quote->getCustomer(), (int) $quote->getStoreId(), $placeOrder);
            try {
                $this->_involveNewCustomer();
            } catch (Exception $e) {
                Mage::logException($e);
            }
        } else {
            $placeOrder();
        }

        return $this;
    }

    /**
     * Check if customer email exists
     */
    protected function _customerEmailExists(#[\SensitiveParameter] ?string $email, int|string|null $websiteId = null): false|Mage_Customer_Model_Customer
    {
        $customer = Mage::getModel('customer/customer');
        if ($websiteId) {
            $customer->setWebsiteId($websiteId);
        }
        $customer->loadByEmail($email);
        if ($customer->getId()) {
            return $customer;
        }
        return false;
    }

    /**
     * Get last order increment id by order id
     */
    public function getLastOrderId(): ?string
    {
        $lastId  = $this->getCheckout()->getLastOrderId();
        $orderId = null;
        if ($lastId) {
            $order = Mage::getModel('sales/order');
            $order->load($lastId);
            $orderId = $order->getIncrementId();
        }
        return $orderId;
    }

    /**
     * Sets cart coupon code from checkout to quote
     */
    protected function _setCartCouponCode(): static
    {
        if ($couponCode = $this->getCheckout()->getCartCouponCode()) {
            $this->getQuote()->setCouponCode($couponCode);
        }
        return $this;
    }
}
