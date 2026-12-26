<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Paypal
 */

declare(strict_types=1);

/**
 * @phpstan-import-type PaypalOrder from Maho_Paypal_Model_Api_Client
 */
class Maho_Paypal_Helper_Data extends Mage_Core_Helper_Abstract
{
    #[\Override]
    protected ?string $_moduleName = 'Maho_Paypal';

    /**
     * Per-order lock preventing the webhook and the JS controller from
     * placing the same order concurrently.
     */
    public function acquireOrderLock(string $paypalOrderId, bool $blocking = false): bool
    {
        return Mage::getSingleton('core/lock')->acquire('paypal_order_' . $paypalOrderId, $blocking);
    }

    public function releaseOrderLock(string $paypalOrderId): void
    {
        Mage::getSingleton('core/lock')->release('paypal_order_' . $paypalOrderId);
    }

    /**
     * Return the shipping callback URL of the quote, with a token in it.
     * Maho sends this URL to PayPal only, so a callback with a valid token comes from PayPal.
     */
    public function getShippingCallbackUrl(Mage_Sales_Model_Quote $quote): string
    {
        return Mage::getUrl('paypal/checkout/shippingCallback', [
            '_secure' => true,
            '_query' => ['token' => $this->getShippingCallbackToken((int) $quote->getId())],
        ]);
    }

    public function isValidShippingCallbackToken(Mage_Sales_Model_Quote $quote, #[\SensitiveParameter] string $token): bool
    {
        return $token !== '' && hash_equals($this->getShippingCallbackToken((int) $quote->getId()), $token);
    }

    protected function getShippingCallbackToken(int $quoteId): string
    {
        return hash_hmac('sha256', 'paypal_shipping_callback|' . $quoteId, Mage::getEncryptionKeyAsHex());
    }

    /**
     * Capture or authorize the PayPal order that the buyer approved, as $intent says.
     *
     * @return PaypalOrder
     * @throws Mage_Core_Exception When PayPal declines the funding source, with a message for the buyer
     * @throws Maho_Paypal_Model_Api_Exception When PayPal refuses the request for another reason
     */
    public function chargeApprovedOrder(Maho_Paypal_Model_Api_Client $client, string $paypalOrderId, string $intent): array
    {
        try {
            return $intent === Maho_Paypal_Model_Config::PAYMENT_ACTION_CAPTURE
                ? $client->captureOrder($paypalOrderId)
                : $client->authorizeOrder($paypalOrderId);
        } catch (Maho_Paypal_Model_Api_Exception $e) {
            if ($e->isInstrumentDeclined()) {
                throw new Mage_Core_Exception($this->__('PayPal declined this payment method. Please click the PayPal button again and choose a different card or bank account, or choose another way to pay.'), 0, $e);
            }
            throw $e;
        }
    }

    /**
     * Refuse a PayPal order that was not created for the given quote or order, or whose
     * total was changed since: invoice_id must equal the reserved order id, and currency
     * and amount must match (1-cent tolerance for rounding drift).
     *
     * @param PaypalOrder $paypalResult
     */
    public function assertPaypalOrderMatchesQuoteOrOrder(array $paypalResult, Mage_Sales_Model_Quote|Mage_Sales_Model_Order $target): void
    {
        $invoiceId = (string) ($target instanceof Mage_Sales_Model_Quote ? $target->getReservedOrderId() : $target->getIncrementId());
        $currencyCode = (string) $target->getBaseCurrencyCode();
        $amount = (float) $target->getBaseGrandTotal();

        $unit = $paypalResult['purchase_units'][0] ?? [];
        $actualInvoiceId = (string) ($unit['invoice_id'] ?? '');
        $actualCurrency = (string) ($unit['amount']['currency_code'] ?? '');
        $actualAmount = (float) ($unit['amount']['value'] ?? 0);

        if ($invoiceId === '' || $actualInvoiceId !== $invoiceId) {
            $message = $this->__('PayPal order does not belong to this cart.');
        } elseif ($actualCurrency !== $currencyCode) {
            $message = $this->__('PayPal order currency does not match this cart.');
        } elseif (abs($amount - $actualAmount) > 0.01) {
            $message = $this->__('PayPal order amount does not match this cart.');
        } else {
            return;
        }

        Mage::log(
            sprintf(
                'PayPal order %s rejected: expected invoice "%s" %s %.2f, got "%s" %s %.2f.',
                $paypalResult['id'] ?? '',
                $invoiceId,
                $currencyCode,
                $amount,
                $actualInvoiceId,
                $actualCurrency,
                $actualAmount,
            ),
            Mage::LOG_ERROR,
            'paypal.log',
        );
        Mage::throwException($message);
    }

    /**
     * @param PaypalOrder $paypalResult
     */
    public function importPaypalAddress(array $paypalResult, Mage_Sales_Model_Quote $quote): void
    {
        $payer = $paypalResult['payer'] ?? [];
        $shipping = $paypalResult['purchase_units'][0]['shipping'] ?? [];
        $paypalAddress = $shipping['address'] ?? [];
        $paypalName = $shipping['name']['full_name'] ?? '';

        $email = $payer['email_address'] ?? '';
        if (!$email) {
            Mage::throwException($this->__('PayPal did not return a payer email address.'));
        }

        if (!$paypalName) {
            $payerName = $payer['name'] ?? [];
            $firstname = $payerName['given_name'] ?? '';
            $lastname = $payerName['surname'] ?? $firstname;
        } else {
            $nameParts = explode(' ', $paypalName, 2);
            $firstname = $nameParts[0] ?? '';
            $lastname = $nameParts[1] ?? $firstname;
        }

        $quote->setCustomerEmail($email);
        $quote->setCustomerFirstname($firstname);
        $quote->setCustomerLastname($lastname);

        $billingData = [
            'firstname' => $firstname,
            'lastname' => $lastname,
            'email' => $email,
            'telephone' => $payer['phone']['phone_number']['national_number']
                ?? $quote->getBillingAddress()->getTelephone()
                ?: '0000000000',
        ];

        if ($paypalAddress) {
            $billingData['street'] = implode("\n", array_filter([
                $paypalAddress['address_line_1'] ?? '',
                $paypalAddress['address_line_2'] ?? '',
            ], boolval(...)));
            $billingData['city'] = $paypalAddress['admin_area_2'] ?? '';
            $billingData['region'] = $paypalAddress['admin_area_1'] ?? '';
            $billingData['postcode'] = $paypalAddress['postal_code'] ?? '';
            $billingData['country_id'] = $paypalAddress['country_code'] ?? '';
        }

        $billing = $quote->getBillingAddress();
        $billing->addData($billingData);
        $billing->setPaymentMethod($quote->getPayment()->getMethod());
        $billing->save();

        if (!$quote->isVirtual() && $paypalAddress) {
            $shippingAddr = $quote->getShippingAddress();
            $previousMethod = $shippingAddr->getShippingMethod();
            $shippingAddr->addData($billingData);
            $shippingAddr->setSameAsBilling();
            if (!$this->selectShippingRate($quote, $previousMethod)) {
                $shippingAddr->save();
            }
        }
    }

    /**
     * Collect the shipping rates of $quote, and select the method $preferred when it has a rate, else the first rate.
     * Return false when the shipping address has no rate.
     */
    public function selectShippingRate(Mage_Sales_Model_Quote $quote, ?string $preferred): bool
    {
        $address = $quote->getShippingAddress();
        $address->setCollectShippingRates(true)->collectShippingRates();
        $codes = [];
        foreach ($address->getAllShippingRates() as $rate) {
            if (!$rate->getErrorMessage()) {
                $codes[] = $rate->getCode();
            }
        }
        $code = in_array($preferred, $codes, true) ? $preferred : ($codes[0] ?? null);
        if ($code === null) {
            return false;
        }

        Mage::getService('checkout/cart')->selectShippingMethod($quote, $code);
        return true;
    }

    /**
     * @param PaypalOrder $paypalResult
     * @param list<int>|null $agreementIds the agreements that the buyer accepted in the review step of the checkout,
     *                                     or null when the flow has no such step, such as a webhook
     */
    public function placeOrderFromPaypalResult(
        Mage_Sales_Model_Quote $quote,
        array $paypalResult,
        string $methodCode,
        string $intent,
        ?array $agreementIds = null,
    ): void {
        $payment = $quote->getPayment();
        $payment->setMethod($methodCode);
        $payment->setAdditionalInformation('paypal_order_id', $paypalResult['id']);
        $payment->setData('paypal_order_id', $paypalResult['id']);

        $purchaseUnit = $paypalResult['purchase_units'][0] ?? [];
        $paymentsData = $purchaseUnit['payments'] ?? [];

        if ($intent === Maho_Paypal_Model_Config::PAYMENT_ACTION_CAPTURE) {
            $captureId = $paymentsData['captures'][0]['id'] ?? null;
            if ($captureId) {
                $payment->setAdditionalInformation('paypal_capture_id', $captureId);
            }
        }

        $authId = $paymentsData['authorizations'][0]['id'] ?? null;
        if ($authId) {
            $payment->setAdditionalInformation('paypal_authorization_id', $authId);
        }

        $payer = $paypalResult['payer'] ?? [];
        if (!empty($payer['email_address'])) {
            $payment->setAdditionalInformation('payer_email', $payer['email_address']);
        }
        if (!empty($payer['payer_id'])) {
            $payment->setAdditionalInformation('payer_id', $payer['payer_id']);
        }

        $payment->save();

        if (!$quote->getBillingAddress()->getFirstname()) {
            $this->importPaypalAddress($paypalResult, $quote);
        }

        $this->saveVaultToken($paypalResult, $quote);

        // Ensure correct checkout method for sessionless contexts (webhooks)
        if ($quote->getCustomerId() && !$quote->getData('checkout_method')) {
            $quote->setData('checkout_method', Mage_Checkout_Model_Type_Onepage::METHOD_CUSTOMER);
        }

        $quote->collectTotals();

        try {
            /** @var Mage_Checkout_Model_Type_Onepage $onepage */
            $onepage = Mage::getSingleton('checkout/type_onepage');
            $onepage->setQuote($quote);
            $onepage->saveOrder($agreementIds);
        } catch (\Throwable $e) {
            Mage::log(
                sprintf(
                    'CRITICAL: PayPal order %s was captured/authorized but Mage order placement failed: %s',
                    $paypalResult['id'],
                    $e->getMessage(),
                ),
                Mage::LOG_ERROR,
                'paypal.log',
            );
            throw $e;
        }

        $quote->setIsActive(false);
        $quote->save();

        // Register capture on the order immediately so payment data is complete
        // before any external system (e.g. dispatch) pulls it, instead of
        // relying on the CaptureCompleted webhook which may arrive seconds later.
        if ($intent === Maho_Paypal_Model_Config::PAYMENT_ACTION_CAPTURE) {
            $capture = $paymentsData['captures'][0] ?? [];
            $captureId = $capture['id'] ?? '';
            $captureAmount = (float) ($capture['amount']['value'] ?? 0);

            if ($captureId && $captureAmount) {
                try {
                    $order = Mage::getModel('sales/order')->load($quote->getId(), 'quote_id');
                    if ($order->getId()) {
                        $orderPayment = $order->getPayment();
                        $orderPayment->setAdditionalInformation('paypal_capture_id', $captureId);
                        $orderPayment->setTransactionId($captureId);
                        $orderPayment->setIsTransactionClosed(true);
                        $orderPayment->registerCaptureNotification($captureAmount);

                        $invoice = $orderPayment->getCreatedInvoice();
                        $transactionSave = Mage::getModel('core/resource_transaction')
                            ->addObject($order);
                        if ($invoice) {
                            $transactionSave->addObject($invoice);
                        }
                        $transactionSave->save();
                    }
                } catch (\Throwable $e) {
                    Mage::log(
                        sprintf('Inline capture registration failed for PayPal order %s: %s', $paypalResult['id'], $e->getMessage()),
                        Mage::LOG_ERROR,
                        'paypal.log',
                    );
                }
            }
        }
    }

    /**
     * Prepare and validate the quote before any payment is captured.
     *
     * Imports the PayPal address (assigning a shipping method) when needed,
     * selects the payment method, then runs the same validation order placement will
     * run. Throws here, before the irreversible capture, when the quote is not
     * placeable (e.g. missing shipping method), so no money moves for an order
     * that cannot be created.
     *
     * @param PaypalOrder $paypalResult
     * @param list<int>|null $agreementIds see placeOrderFromPaypalResult()
     */
    public function prepareQuoteForPaypalOrder(
        Mage_Sales_Model_Quote $quote,
        array $paypalResult,
        string $methodCode,
        ?array $agreementIds = null,
    ): void {
        $hasAddress = (bool) $quote->getBillingAddress()->getFirstname();
        if (!$hasAddress) {
            $this->importPaypalAddress($paypalResult, $quote);
        }

        // Ensure correct checkout method for sessionless contexts (webhooks)
        if ($quote->getCustomerId() && !$quote->getData('checkout_method')) {
            $quote->setData('checkout_method', Mage_Checkout_Model_Type_Onepage::METHOD_CUSTOMER);
        }

        if (($paypalResult['status'] ?? '') === 'COMPLETED') {
            // The buyer has paid, so a check of the method that fails now leaves a payment without an order
            $quote->getPayment()->setMethod($methodCode);
            $quote->collectTotals();
        } else {
            Mage::getService('checkout/cart')->selectPaymentMethod($quote, ['method' => $methodCode]);
        }

        Mage::getService('sales/order')->validateQuote($quote, Mage_Checkout_Model_Actor::Customer, $agreementIds);

        // The total can change while the PayPal window is open. An address from PayPal can also change the tax.
        if ($hasAddress && ($paypalResult['status'] ?? '') !== 'COMPLETED') {
            $this->assertPaypalOrderMatchesQuoteOrOrder($paypalResult, $quote);
        }
    }

    /**
     * @param PaypalOrder $paypalResult
     */
    public function saveVaultToken(array $paypalResult, Mage_Sales_Model_Quote $quote): void
    {
        $customerId = $quote->getCustomerId();
        if (!$customerId) {
            return;
        }

        $paymentSource = $paypalResult['payment_source'] ?? [];
        $sourceType = null;
        $vaultData = null;
        $cardLastFour = null;
        $cardBrand = null;
        $cardExpiry = null;
        $payerEmail = null;

        if (isset($paymentSource['card']['attributes']['vault'])) {
            $vaultData = $paymentSource['card']['attributes']['vault'];
            $sourceType = 'card';
            $cardLastFour = $paymentSource['card']['last_digits'] ?? null;
            $cardBrand = $paymentSource['card']['brand'] ?? null;
            $cardExpiry = $paymentSource['card']['expiry'] ?? null;
        } elseif (isset($paymentSource['paypal']['attributes']['vault'])) {
            $vaultData = $paymentSource['paypal']['attributes']['vault'];
            $sourceType = 'paypal';
            $payerEmail = $paymentSource['paypal']['email_address'] ?? null;
        }

        if (!$vaultData || ($vaultData['status'] ?? '') !== 'VAULTED') {
            return;
        }

        $paypalTokenId = $vaultData['id'] ?? '';
        if (!$paypalTokenId) {
            return;
        }

        /** @var Maho_Paypal_Model_Resource_Vault_Token_Collection $existing */
        $existing = Mage::getResourceModel('paypal/vault_token_collection');
        $existing->addPaypalTokenFilter($paypalTokenId);
        if ($existing->getSize() > 0) {
            return;
        }

        /** @var Maho_Paypal_Model_Resource_Vault_Token_Collection $oldTokens */
        $oldTokens = Mage::getResourceModel('paypal/vault_token_collection');
        $oldTokens->addCustomerFilter((int) $customerId)->addActiveFilter();
        $oldTokens->addFieldToFilter('payment_source_type', $sourceType);
        if ($sourceType === 'card') {
            $oldTokens->addFieldToFilter('card_last_four', $cardLastFour);
            $oldTokens->addFieldToFilter('card_brand', $cardBrand);
        } elseif ($sourceType === 'paypal' && $payerEmail) {
            $oldTokens->addFieldToFilter('payer_email', $payerEmail);
        }
        foreach ($oldTokens as $oldToken) {
            $oldToken->setIsActive(false)->save();
        }

        /** @var Maho_Paypal_Model_Vault_Token $token */
        $token = Mage::getModel('paypal/vault_token');
        $token->setData([
            'customer_id' => (int) $customerId,
            'paypal_token_id' => $paypalTokenId,
            'payment_source_type' => $sourceType,
            'card_last_four' => $cardLastFour,
            'card_brand' => $cardBrand,
            'card_expiry' => $cardExpiry,
            'payer_email' => $payerEmail,
        ]);
        $token->save();
    }
}
