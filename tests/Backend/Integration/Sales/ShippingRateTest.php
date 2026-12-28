<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * GHSA-crgh-j2hr-gcc9. The shipping total charges the stored rate of the selected shipping method, so a cart that
 * changes at login must request new rates. A carrier error row ("Show Method if Not Applicable") has no price, so it is
 * not a shipping method.
 */

/**
 * Run $body while store 1 has the configuration values $values, then restore the old values.
 *
 * @param array<string, string> $values
 */
function withShippingConfig(array $values, callable $body): mixed
{
    $store = Mage::app()->getStore(1);
    $old = [];
    foreach ($values as $path => $value) {
        $old[$path] = (string) $store->getConfig($path);
        $store->setConfig($path, $value);
    }
    try {
        return $body();
    } finally {
        foreach ($old as $path => $value) {
            $store->setConfig($path, $value);
        }
    }
}

/**
 * The configuration that makes flat rate an error row for a US address.
 *
 * @return array<string, string>
 */
function flatrateErrorRowConfig(): array
{
    return [
        'carriers/flatrate/sallowspecific' => '1',
        'carriers/flatrate/specificcountry' => 'DE',
        'carriers/flatrate/showmethod' => '1',
    ];
}

function shippingRateCustomer(): Mage_Customer_Model_Customer
{
    $customer = Mage::getModel('customer/customer');
    $customer->setWebsiteId(1)
        ->setStoreId(1)
        ->setGroupId(1)
        ->setFirstname('Rate')
        ->setLastname('Customer')
        ->setEmail('shipping-rate.' . uniqid() . '@example.test')
        ->save();

    return $customer;
}

/**
 * Log $customer in on store 1, with $guestQuote as the cart of the session. This is what the storefront login does.
 * The two sessions skip init(), which starts a PHP session and writes a cookie that a test in the CLI cannot send.
 */
function loginWithSessionCart(Mage_Customer_Model_Customer $customer, Mage_Sales_Model_Quote $guestQuote): void
{
    $customerSession = new class ($customer) extends Mage_Customer_Model_Session {
        public function __construct(Mage_Customer_Model_Customer $customer)
        {
            \Maho\DataObject::__construct(['customer_id' => (int) $customer->getId()]);
            $this->_customer = $customer;
        }
    };
    $checkoutSession = new class extends Mage_Checkout_Model_Session {
        public function __construct()
        {
            \Maho\DataObject::__construct();
        }
    };

    $previousStore = Mage::app()->getStore()->getId();
    Mage::app()->setCurrentStore(1);
    Mage::unregister('_singleton/customer/session');
    Mage::register('_singleton/customer/session', $customerSession);
    try {
        $checkoutSession->setQuoteId($guestQuote->getId());
        $checkoutSession->loadCustomerQuote();
    } finally {
        Mage::unregister('_singleton/customer/session');
        Mage::app()->setCurrentStore($previousStore);
    }
}

beforeEach(function (): void {
    $this->product = loadSimplePricedProduct();
    $stock = Mage::getModel('cataloginventory/stock_item')->loadByProduct($this->product);
    $this->stock = [$stock, (float) $stock->getQty(), (bool) $stock->getIsInStock()];
    $this->quotes = [];
});

afterEach(function (): void {
    foreach ($this->quotes as $quote) {
        $order = Mage::getModel('sales/order')->load($quote->getId(), 'quote_id');
        if ($order->getId()) {
            Mage::register('isSecureArea', true, true);
            $order->delete();
            Mage::unregister('isSecureArea');
        }
        $quote->delete();
    }
    [$stock, $qty, $isInStock] = $this->stock;
    $stock->setQty($qty)->setIsInStock($isInStock)->save();
});

describe('a carrier error row', function (): void {

    it('does not stay the shipping method of an address when the rates are requested again', function (): void {
        $quote = $this->quotes[] = createPlaceableQuote($this->product, 1);

        withShippingConfig(flatrateErrorRowConfig(), function () use ($quote): void {
            $address = $quote->getShippingAddress();
            $address->setShippingMethod('flatrate_error')->setCollectShippingRates(true);
            $quote->setTotalsCollectedFlag(false)->collectTotals();

            expect($address->getShippingRateByCode('flatrate_error'))->not->toBeFalse()
                ->and((string) $address->getShippingMethod())->toBe('')
                ->and((float) $address->getBaseShippingAmount())->toBe(0.0);
        });
    });

    it('is not charged or described by the shipping total', function (): void {
        $quote = $this->quotes[] = createPlaceableQuote($this->product, 1);
        $address = $quote->getShippingAddress();
        $address->removeAllShippingRates();
        $address->addShippingRate(Mage::getModel('sales/quote_address_rate')
            ->importShippingRate(Mage::getModel('shipping/rate_result_error')
                ->setCarrier('flatrate')
                ->setCarrierTitle('Flat Rate')
                ->setErrorMessage('This shipping method is currently unavailable.')));
        $address->setShippingMethod('flatrate_error')
            ->setShippingDescription('')
            ->setCollectShippingRates(false);
        $quote->setTotalsCollectedFlag(false)->collectTotals();

        expect((string) $address->getShippingDescription())->toBe('')
            ->and((float) $address->getBaseShippingAmount())->toBe(0.0);
    });
});

describe('a cart that changes at login', function (): void {
    it('requests the rates again when a guest cart merges into the customer cart', function (): void {
        $cart = Mage::getService('checkout/cart');
        $customer = shippingRateCustomer();

        $customerCart = $this->quotes[] = $cart->create((int) $customer->getId(), 1);
        $customerCart->addProduct($this->product, 1);
        $customerCart->getShippingAddress()
            ->setCountryId('US')
            ->setRegionId(12)
            ->setPostcode('90210')
            ->setCollectShippingRates(true)
            ->setShippingMethod('flatrate_flatrate');
        $customerCart->collectTotals()->save();
        expect((float) $customerCart->getShippingAddress()->getBaseShippingAmount())->toBe(5.0);

        $guestCart = $this->quotes[] = $cart->create(null, 1);
        $guestCart->addProduct($this->product, 1);
        $guestCart->collectTotals()->save();

        $merged = $cart->merge((string) $guestCart->getData('masked_quote_id'), (int) $customer->getId(), 1);

        expect((int) $merged->getId())->toBe((int) $customerCart->getId())
            ->and((float) $merged->getShippingAddress()->getBaseShippingAmount())->toBe(10.0);
    });

    it('requests the rates again when a customer takes a guest cart', function (): void {
        $quote = $this->quotes[] = createPlaceableQuote($this->product, 1);
        $customer = shippingRateCustomer();

        withShippingConfig(['carriers/flatrate/price' => '7.00'], function () use ($quote, $customer): void {
            Mage::getService('checkout/cart')->assignCustomer($quote, $customer);
        });

        expect((float) $quote->getShippingAddress()->getBaseShippingAmount())->toBe(7.0);
    });

    it('requests the rates again when the storefront login merges the session cart into the customer cart', function (): void {
        $customer = shippingRateCustomer();
        $customerCart = $this->quotes[] = Mage::getService('checkout/cart')->create((int) $customer->getId(), 1);
        $customerCart->addProduct($this->product, 1);
        $customerCart->getShippingAddress()
            ->setCountryId('US')
            ->setRegionId(12)
            ->setPostcode('90210')
            ->setCollectShippingRates(true)
            ->setShippingMethod('flatrate_flatrate');
        $customerCart->collectTotals()->save();
        expect((float) $customerCart->getShippingAddress()->getBaseShippingAmount())->toBe(5.0);

        loginWithSessionCart($customer, $this->quotes[] = createPlaceableQuote($this->product, 1));

        $merged = Mage::getModel('sales/quote')->setStoreId(1)->load($customerCart->getId());
        expect((float) $merged->getShippingAddress()->getBaseShippingAmount())->toBe(10.0);
    });

    it('requests the rates again when the storefront login keeps the session cart', function (): void {
        $customer = shippingRateCustomer();
        $quote = $this->quotes[] = createPlaceableQuote($this->product, 1);
        expect((float) $quote->getShippingAddress()->getBaseShippingAmount())->toBe(5.0);

        withShippingConfig(['carriers/flatrate/price' => '7.00'], fn() => loginWithSessionCart($customer, $quote));

        $reloaded = Mage::getModel('sales/quote')->setStoreId(1)->load($quote->getId());
        expect((float) $reloaded->getShippingAddress()->getBaseShippingAmount())->toBe(7.0);
    });
});
