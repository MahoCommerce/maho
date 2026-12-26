<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Paypal
 */

declare(strict_types=1);

class Maho_Paypal_CheckoutController extends Mage_Core_Controller_Front_Action
{
    /**
     * PayPal calls shippingCallback from its own servers, so it carries no form key.
     * clientToken changes no state, and a page that the browser restores after the session
     * ended still sends the form key of that old session.
     *
     * @var string[]
     */
    #[\Override]
    protected ?array $_publicActions = ['shippingCallback', 'clientToken'];

    /**
     * Parse JSON request body params into the request object.
     *
     * The JSON body holds the form key, so read it before the base class checks that key.
     */
    #[\Override]
    public function preDispatch(): static
    {
        $contentType = $this->getRequest()->getHeader('Content-Type');
        if ($contentType && str_contains($contentType, 'application/json')) {
            $body = $this->getRequest()->getRawBody();
            if ($body) {
                $data = Mage::helper('core')->jsonDecode($body);
                if (is_array($data)) {
                    $allowed = ['method', 'save_vault', 'vault_token_id', 'paypal_order_id', 'agreement_ids', 'shown_total', 'form_key'];
                    $this->getRequest()->setParams(array_intersect_key($data, array_flip($allowed)));
                }
            }
        }

        parent::preDispatch();

        return $this;
    }

    #[Maho\Config\Route('/paypal/checkout/clientToken', methods: ['POST'])]
    public function clientTokenAction(): void
    {
        $result = ['success' => false];

        try {
            $quote = Mage::getSingleton('checkout/session')->getQuote();
            $storeId = $quote->getStoreId() ? (int) $quote->getStoreId() : null;

            /** @var Maho_Paypal_Model_Api_Client $client */
            $client = Mage::getModel('paypal/api_client', ['store_id' => $storeId]);
            $clientToken = $client->generateClientToken();

            $result['success'] = true;
            $result['client_token'] = $clientToken;
        } catch (\Throwable $e) {
            $result['message'] = $e->getMessage();
            Mage::logException($e);
        }

        $this->getResponse()->setHeader('Content-Type', 'application/json');
        $this->getResponse()->setBody(Mage::helper('core')->jsonEncode($result));
    }

    #[Maho\Config\Route('/paypal/checkout/createOrder', methods: ['POST'])]
    public function createOrderAction(): void
    {
        $result = ['success' => false];

        try {
            $quote = Mage::getSingleton('checkout/session')->getQuote();
            if (!$quote->getId() || !$quote->getItemsCount()) {
                Mage::throwException(Mage::helper('paypal')->__('Cart is empty.'));
            }

            $methodCode = $this->_validateMethodCode(
                $this->getRequest()->getParam('method', Maho_Paypal_Model_Config::METHOD_STANDARD_CHECKOUT),
            );

            /** @var Maho_Paypal_Model_Config $config */
            $config = Mage::getModel('paypal/config');
            $intent = $config->getNewPaymentAction($methodCode);
            $paypalIntent = ($intent === Maho_Paypal_Model_Config::PAYMENT_ACTION_CAPTURE) ? 'CAPTURE' : 'AUTHORIZE';

            $vaultPaymentSource = null;
            if ($this->getRequest()->getParam('save_vault') && $quote->getCustomerId()) {
                $vaultPaymentSource = match ($methodCode) {
                    Maho_Paypal_Model_Config::METHOD_STANDARD_CHECKOUT => 'paypal',
                    Maho_Paypal_Model_Config::METHOD_ADVANCED_CHECKOUT => 'card',
                    default => null,
                };
            }

            // For vault payments, resolve the PayPal token ID
            $vaultTokenId = $this->getRequest()->getParam('vault_token_id');
            $vaultPaypalTokenId = null;
            $vaultSourceType = null;
            if ($vaultTokenId && $methodCode === Maho_Paypal_Model_Config::METHOD_VAULT) {
                /** @var Maho_Paypal_Model_Vault_Token $vaultToken */
                $vaultToken = Mage::getModel('paypal/vault_token')->load($vaultTokenId);
                if ($vaultToken->isUsableBy((int) $quote->getCustomerId())) {
                    $vaultPaypalTokenId = $vaultToken->getPaypalTokenId();
                    $vaultSourceType = $vaultToken->getPaymentSourceType();
                }
            }

            // Vault payments capture synchronously inside createOrder (there is no
            // popup/approve round-trip), so validate the quote here, before the money
            // moves, just as the standard flow validates before its capture.
            // The selection collects the totals again, so it runs before the amount is built.
            if ($vaultPaypalTokenId) {
                // The selection saves the quote, so a second try sends PayPal the same invoice ID
                $quote->reserveOrderId();
                Mage::getService('checkout/cart')->selectPaymentMethod($quote, ['method' => $methodCode]);
                Mage::getService('sales/order')->validateQuote($quote, Mage_Checkout_Model_Actor::Customer, $this->_getAgreementIds());
            } else {
                // The saved total can be old: a special price or a gift card can change after the last calculation
                $quote->getShippingAddress()->setCollectShippingRates(true);
                Mage::getService('checkout/cart')->collectAndSave($quote);
            }

            // The PayPal buttons send no total, because the PayPal window shows it
            $shownTotal = $this->getRequest()->getParam('shown_total');
            $quote->setShownTotal(is_numeric($shownTotal) ? (float) $shownTotal : null);
            if (!Mage::getService('sales/order')->isTotalUnchanged($quote)) {
                $result['total_changed'] = true;
                Mage::throwException(Mage::getService('sales/order')->getTotalChangedMessage($quote));
            }

            /** @var Maho_Paypal_Model_Api_OrderBuilder $builder */
            $builder = Mage::getModel('paypal/api_orderBuilder');

            $returnUrl = null;
            $cancelUrl = null;
            $shippingCallbackUrl = null;
            if ($methodCode === Maho_Paypal_Model_Config::METHOD_STANDARD_CHECKOUT) {
                $returnUrl = Mage::getUrl('paypal/checkout/approveOrder', ['_secure' => true]);
                $cancelUrl = Mage::getUrl('checkout/cart', ['_secure' => true]);
                $shippingCallbackUrl = Mage::helper('paypal')->getShippingCallbackUrl($quote);
            }

            $orderRequest = $builder->buildFromQuote(
                $quote,
                $paypalIntent,
                returnUrl: $returnUrl,
                cancelUrl: $cancelUrl,
                vaultPaymentSource: $vaultPaymentSource,
                vaultPaypalTokenId: $vaultPaypalTokenId,
                vaultSourceType: $vaultSourceType,
                shippingCallbackUrl: $shippingCallbackUrl,
            );

            /** @var Maho_Paypal_Model_Api_Client $client */
            $client = Mage::getModel('paypal/api_client', ['store_id' => (int) $quote->getStoreId()]);
            $paypalOrder = $client->createOrder(['body' => $orderRequest]);

            $paypalOrderId = $paypalOrder['id'] ?? null;
            if (!$paypalOrderId) {
                Mage::log('PayPal createOrder response: ' . Mage::helper('core')->jsonEncode($paypalOrder), Mage::LOG_ERROR, 'paypal.log');
                Mage::throwException(Mage::helper('paypal')->__('Failed to create PayPal order.'));
            }

            // Store PayPal order ID on quote payment
            $quote->getPayment()->setAdditionalInformation('paypal_order_id', $paypalOrderId);
            $quote->getPayment()->setData('paypal_order_id', $paypalOrderId);
            $quote->getPayment()->save();

            // Persist the quote so the reserved order id (used as the PayPal invoice_id and
            // checked in approveOrder) survives the reload there. buildFromQuote reserves it
            // in memory only; without this the invoice_id check rejects the order.
            $quote->save();

            $result['success'] = true;
            $result['paypal_order_id'] = $paypalOrderId;

            $billingAddress = $quote->getBillingAddress();
            if ($billingAddress && $billingAddress->getFirstname()) {
                $street = $billingAddress->getStreet();
                $result['billing_address'] = [
                    'addressLine1' => $street[0] ?? '',
                    'addressLine2' => $street[1] ?? '',
                    'adminArea1' => (string) $billingAddress->getRegionCode(),
                    'adminArea2' => (string) $billingAddress->getCity(),
                    'countryCode' => (string) $billingAddress->getCountryId(),
                    'postalCode' => (string) $billingAddress->getPostcode(),
                ];
            }
        } catch (\Throwable $e) {
            $result['message'] = $e->getMessage();
            Mage::logException($e);
        }

        $this->getResponse()->setHeader('Content-Type', 'application/json');
        $this->getResponse()->setBody(Mage::helper('core')->jsonEncode($result));
    }

    /**
     * The terms and conditions that the customer accepted in the checkout, or null for the buttons of the cart, which
     * have no such step.
     *
     * @return list<int>|null
     */
    protected function _getAgreementIds(): ?array
    {
        $agreementIds = $this->getRequest()->getParam('agreement_ids');

        return is_array($agreementIds) ? array_values(array_map(intval(...), array_filter($agreementIds, is_numeric(...)))) : null;
    }

    /**
     * Approve (authorize or capture) a PayPal order and place the Mage order
     */
    #[Maho\Config\Route('/paypal/checkout/approveOrder', methods: ['POST'])]
    public function approveOrderAction(): void
    {
        $result = ['success' => false];

        try {
            // Load an inactive quote too: the webhook can place the order before this request takes the lock.
            $quote = Mage::getSingleton('checkout/session')->setLoadInactive()->getQuote();

            // Prefer the PayPal order ID sent by the frontend (the one the user actually
            // approved in the popup) over the quote's stored value, which can be stale
            // when the buyer retried and a newer createOrder overwrote it.
            $requestedPaypalOrderId = (string) $this->getRequest()->getParam('paypal_order_id');
            $storedPaypalOrderId = $quote->getPayment()->getAdditionalInformation('paypal_order_id');

            if ($requestedPaypalOrderId && preg_match('/^[A-Z0-9]+$/', $requestedPaypalOrderId)) {
                $paypalOrderId = $requestedPaypalOrderId;
                if ($storedPaypalOrderId && $storedPaypalOrderId !== $paypalOrderId) {
                    Mage::log(
                        sprintf(
                            'PayPal order ID mismatch – quote had "%s", request sent "%s" (quote %s). Using request value.',
                            $storedPaypalOrderId,
                            $paypalOrderId,
                            $quote->getId(),
                        ),
                        Mage::LOG_WARNING,
                        'paypal.log',
                    );
                    // Update the quote payment so downstream code sees the correct ID
                    $quote->getPayment()->setAdditionalInformation('paypal_order_id', $paypalOrderId);
                    $quote->getPayment()->setData('paypal_order_id', $paypalOrderId);
                    $quote->getPayment()->save();
                }
            } elseif ($storedPaypalOrderId) {
                $paypalOrderId = $storedPaypalOrderId;
            } else {
                Mage::throwException(Mage::helper('paypal')->__('Missing PayPal order ID.'));
            }
            $methodCode = $this->_validateMethodCode(
                $this->getRequest()->getParam('method', Maho_Paypal_Model_Config::METHOD_STANDARD_CHECKOUT),
            );
            $agreementIds = $this->_getAgreementIds();

            // Acquire lock to prevent concurrent order placement with webhook handlers
            /** @var Maho_Paypal_Helper_Data $paypalHelper */
            $paypalHelper = Mage::helper('paypal');
            if (!$paypalHelper->acquireOrderLock($paypalOrderId, blocking: true)) {
                Mage::throwException(Mage::helper('paypal')->__('Could not acquire order lock.'));
            }

            try {
                // Re-check quote is still active after acquiring lock (webhook may have placed the order)
                $quote = Mage::getModel('sales/quote')->load($quote->getId());
                if (!$quote->getIsActive()) {
                    /** @var Mage_Sales_Model_Resource_Order_Payment_Collection $orderPayments */
                    $orderPayments = Mage::getResourceModel('sales/order_payment_collection');
                    $orderPayments->addFieldToFilter('paypal_order_id', $paypalOrderId);
                    $orderPayments->setPageSize(1);
                    $orderPayment = $orderPayments->getFirstItem();
                    if (!$orderPayment->getId()) {
                        Mage::throwException(Mage::helper('paypal')->__('Quote is no longer active and no matching order was found.'));
                    }
                    // Webhook placed the order while we waited for the lock — populate
                    // checkout session so the success page renders instead of redirecting to cart
                    $order = Mage::getModel('sales/order')->load($orderPayment->getParentId());
                    if (!$order->getId() || (int) $order->getQuoteId() !== (int) $quote->getId()) {
                        // Refuse to surface another quote's order via a replayed paypal_order_id
                        Mage::log(
                            sprintf(
                                'PayPal approveOrder: paypal_order_id %s resolves to order %s belonging to quote %s, not session quote %s.',
                                $paypalOrderId,
                                $order->getId() ?: 'n/a',
                                $order->getQuoteId() ?: 'n/a',
                                $quote->getId(),
                            ),
                            Mage::LOG_ERROR,
                            'paypal.log',
                        );
                        Mage::throwException(Mage::helper('paypal')->__('PayPal order does not belong to this cart.'));
                    }
                    $checkoutSession = Mage::getSingleton('checkout/session');
                    $checkoutSession->setLastQuoteId($quote->getId());
                    $checkoutSession->setLastSuccessQuoteId($quote->getId());
                    $checkoutSession->setLastOrderId($order->getId());
                    $checkoutSession->setLastRealOrderId($order->getIncrementId());
                    $result['success'] = true;
                    $result['redirect_url'] = Mage::getUrl('checkout/onepage/success', ['_secure' => true]);
                } else {
                    /** @var Maho_Paypal_Model_Config $config */
                    $config = Mage::getModel('paypal/config');
                    $intent = $config->getNewPaymentAction($methodCode);

                    /** @var Maho_Paypal_Model_Api_Client $client */
                    $client = Mage::getModel('paypal/api_client', ['store_id' => (int) $quote->getStoreId()]);

                    // Fetch the full order representation. A sparse `fields` filter (e.g.
                    // purchase_units.payments) strips invoice_id/amount that the security
                    // assertion below needs; the full GET still includes payments for an
                    // already-completed order.
                    $paypalResult = $client->getOrder($paypalOrderId);

                    // SECURITY: refuse to act on a PayPal order that wasn't created for this
                    // quote, or whose total/currency was tampered with. Without this check an
                    // attacker could replay any past completed paypal_order_id against a
                    // different cart and place an order paid by someone else's capture.
                    $paypalHelper->assertPaypalOrderMatchesQuoteOrOrder($paypalResult, $quote);
                    $this->_assertPaypalOrderNotAlreadyUsed($paypalOrderId);

                    // Prepare and validate the quote BEFORE capturing. A missing or
                    // invalid shipping method must fail here, not after the money moves.
                    $quote->setRemoteUserAgent(Mage::helper('core/http')->getHttpUserAgent() ?: null);
                    $paypalHelper->prepareQuoteForPaypalOrder($quote, $paypalResult, $methodCode, $agreementIds);

                    $status = $paypalResult['status'] ?? '';

                    // If order is not yet completed (standard/advanced checkout flow),
                    // authorize or capture it now
                    if ($status !== 'COMPLETED') {
                        $paypalResult = $paypalHelper->chargeApprovedOrder($client, $paypalOrderId, $intent);
                        $status = $paypalResult['status'] ?? '';
                    }

                    if (!in_array($status, ['COMPLETED', 'APPROVED'])) {
                        Mage::throwException(Mage::helper('paypal')->__('PayPal order could not be approved. Status: %s', $status));
                    }

                    Mage::helper('paypal')->placeOrderFromPaypalResult($quote, $paypalResult, $methodCode, $intent, $agreementIds);

                    $result['success'] = true;
                    $result['redirect_url'] = Mage::getUrl('checkout/onepage/success', ['_secure' => true]);
                }
            } finally {
                $paypalHelper->releaseOrderLock($paypalOrderId);
            }
        } catch (\Throwable $e) {
            $result['message'] = $e->getMessage();
            Mage::logException($e);
        }

        $this->getResponse()->setHeader('Content-Type', 'application/json');
        $this->getResponse()->setBody(Mage::helper('core')->jsonEncode($result));
    }

    /**
     * Server-side callback called directly by PayPal when the buyer changes
     * their shipping address or selects a shipping option inside the popup.
     * PayPal POSTs order data and expects updated purchase_units in response.
     */
    #[Maho\Config\Route('/paypal/checkout/shippingCallback', methods: ['POST'])]
    public function shippingCallbackAction(): void
    {
        try {
            $body = $this->getRequest()->getRawBody();
            $data = Mage::helper('core')->jsonDecode($body);

            $paypalOrderId = $data['id'] ?? '';
            $shippingAddress = $data['shipping_address'] ?? [];
            $selectedOption = $data['shipping_option'] ?? null;

            $token = $this->getRequest()->getParam('token');
            $quote = $this->_findQuoteByPaypalOrderId($paypalOrderId);
            if (!$quote || !$quote->getId() || $quote->isVirtual() || !is_string($token)
                || !Mage::helper('paypal')->isValidShippingCallbackToken($quote, $token)) {
                $this->getResponse()->setHttpResponseCode(422);
                return;
            }

            $shippingAddr = $quote->getShippingAddress();

            // Apply address from PayPal (redacted: country, state, city, postal code)
            if ($shippingAddress) {
                $shippingAddr->setCountryId($shippingAddress['country_code'] ?? '');
                $shippingAddr->setRegion($shippingAddress['admin_area_1'] ?? '');
                $shippingAddr->setCity($shippingAddress['admin_area_2'] ?? '');
                $shippingAddr->setPostcode($shippingAddress['postal_code'] ?? '');
            }

            if (!Mage::helper('paypal')->selectShippingRate($quote, $selectedOption['id'] ?? null)) {
                $this->getResponse()->setHttpResponseCode(422);
                return;
            }
            $rates = $shippingAddr->getAllShippingRates();

            // Build response in PayPal's expected format
            $currency = $quote->getBaseCurrencyCode();

            /** @var Maho_Paypal_Model_Api_OrderBuilder $builder */
            $builder = Mage::getModel('paypal/api_orderBuilder');
            $breakdown = $builder->buildBreakdown($quote, $currency);

            $amount = [
                'currency_code' => $currency,
                'value' => $this->_formatAmount((float) $quote->getBaseGrandTotal()),
            ];
            if ($breakdown !== null) {
                $amount['breakdown'] = $breakdown;
            }

            $shippingOptions = [];
            $currentMethod = $shippingAddr->getShippingMethod();
            foreach ($rates as $rate) {
                $shippingOptions[] = [
                    'id' => $rate->getCode(),
                    'label' => trim($rate->getCarrierTitle() . ' - ' . $rate->getMethodTitle(), ' -'),
                    'type' => 'SHIPPING',
                    'selected' => $rate->getCode() === $currentMethod,
                    'amount' => [
                        'currency_code' => $currency,
                        'value' => $this->_formatAmount((float) $rate->getPrice()),
                    ],
                ];
            }

            $response = [
                'id' => $paypalOrderId,
                'purchase_units' => [
                    [
                        'reference_id' => 'default',
                        'amount' => $amount,
                        'shipping_options' => $shippingOptions,
                    ],
                ],
            ];

            $this->getResponse()->setHeader('Content-Type', 'application/json');
            $this->getResponse()->setBody(Mage::helper('core')->jsonEncode($response));
        } catch (\Throwable $e) {
            Mage::logException($e);
            $this->getResponse()->setHttpResponseCode(422);
        }
    }

    protected function _validateMethodCode(string $methodCode): string
    {
        $allowed = [
            Maho_Paypal_Model_Config::METHOD_STANDARD_CHECKOUT,
            Maho_Paypal_Model_Config::METHOD_ADVANCED_CHECKOUT,
            Maho_Paypal_Model_Config::METHOD_VAULT,
        ];
        if (!in_array($methodCode, $allowed, true)) {
            Mage::throwException(Mage::helper('paypal')->__('Invalid payment method.'));
        }
        return $methodCode;
    }

    /**
     * Reject a paypal_order_id already tied to an existing order payment.
     * In the active-quote branch this should never be true legitimately —
     * if it is, someone is trying to replay a completed PayPal order.
     */
    protected function _assertPaypalOrderNotAlreadyUsed(string $paypalOrderId): void
    {
        /** @var Mage_Sales_Model_Resource_Order_Payment_Collection $payments */
        $payments = Mage::getResourceModel('sales/order_payment_collection');
        $payments->addFieldToFilter('paypal_order_id', $paypalOrderId);
        $payments->setPageSize(1);
        if ($payments->getFirstItem()->getId()) {
            Mage::log(
                sprintf('PayPal approveOrder: refused replay of paypal_order_id %s already tied to an order.', $paypalOrderId),
                Mage::LOG_ERROR,
                'paypal.log',
            );
            Mage::throwException(Mage::helper('paypal')->__('This PayPal order has already been used.'));
        }
    }

    protected function _findQuoteByPaypalOrderId(string $paypalOrderId): ?Mage_Sales_Model_Quote
    {
        if (!$paypalOrderId || !preg_match('/^[A-Z0-9]+$/', $paypalOrderId)) {
            return null;
        }

        // First try session quote
        $sessionQuote = Mage::getSingleton('checkout/session')->getQuote();
        if ($sessionQuote->getPayment()->getAdditionalInformation('paypal_order_id') === $paypalOrderId) {
            return $sessionQuote;
        }

        // Fallback: search by the dedicated paypal_order_id column (PayPal callbacks have no session)
        /** @var Mage_Sales_Model_Resource_Quote_Payment_Collection $payments */
        $payments = Mage::getResourceModel('sales/quote_payment_collection');
        $payments->addFieldToFilter('paypal_order_id', $paypalOrderId);
        $payments->setPageSize(1);

        $payment = $payments->getFirstItem();
        if (!$payment->getId()) {
            return null;
        }

        /** @var Mage_Sales_Model_Quote $quote */
        $quote = Mage::getModel('sales/quote')->load($payment->getQuoteId());

        if (!$quote->getId() || !$quote->getIsActive()) {
            return null;
        }

        // Verify the payment's stored order ID matches exactly
        $storedOrderId = $quote->getPayment()->getAdditionalInformation('paypal_order_id');
        if ($storedOrderId !== $paypalOrderId) {
            return null;
        }

        return $quote;
    }

    protected function _formatAmount(float $amount): string
    {
        return number_format(round($amount, 2), 2, '.', '');
    }

}
