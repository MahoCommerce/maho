<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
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

/** The configuration that makes flat rate an error row for a US address. */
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

beforeEach(function () {
    $this->product = loadSimplePricedProduct();
    $stock = Mage::getModel('cataloginventory/stock_item')->loadByProduct($this->product);
    $this->stock = [$stock, (float) $stock->getQty(), (bool) $stock->getIsInStock()];
    $this->quotes = [];
});

afterEach(function () {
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

describe('a carrier error row', function () {
    it('is not selectable', function () {
        $error = Mage::getModel('sales/quote_address_rate')
            ->importShippingRate(Mage::getModel('shipping/rate_result_error')
                ->setCarrier('flatrate')
                ->setErrorMessage('This shipping method is currently unavailable.'));
        $method = Mage::getModel('sales/quote_address_rate')
            ->importShippingRate(Mage::getModel('shipping/rate_result_method')
                ->setCarrier('flatrate')
                ->setMethod('flatrate')
                ->setPrice(5.0));

        expect($error->getCode())->toBe('flatrate_error')
            ->and($error->isSelectable())->toBeFalse()
            ->and($method->isSelectable())->toBeTrue();
    });

    it('does not stay the shipping method of an address when the rates are requested again', function () {
        $quote = $this->quotes[] = createPlaceableQuote($this->product, 1);

        withShippingConfig(flatrateErrorRowConfig(), function () use ($quote) {
            $address = $quote->getShippingAddress();
            $address->setShippingMethod('flatrate_error')->setCollectShippingRates(true);
            $quote->setTotalsCollectedFlag(false)->collectTotals();

            expect($address->getShippingRateByCode('flatrate_error'))->not->toBeFalse()
                ->and((string) $address->getShippingMethod())->toBe('')
                ->and((float) $address->getBaseShippingAmount())->toBe(0.0);
        });
    });

    it('is not charged or described by the shipping total', function () {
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

    it('cannot be selected through the cart service', function () {
        $quote = $this->quotes[] = withShippingConfig(flatrateErrorRowConfig(), fn() => createPlaceableQuote($this->product, 1));

        expect(fn() => Mage::getService('checkout/cart')->assertShippingMethodAvailable($quote, 'flatrate_error'))
            ->toThrow(Mage_Core_Exception::class, 'Shipping method is not available for this address');
    });
});

describe('a cart that changes at login', function () {
    it('requests the rates again when a guest cart merges into the customer cart', function () {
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

    it('requests the rates again when a customer takes a guest cart', function () {
        $quote = $this->quotes[] = createPlaceableQuote($this->product, 1);
        $customer = shippingRateCustomer();

        withShippingConfig(['carriers/flatrate/price' => '7.00'], function () use ($quote, $customer) {
            Mage::getService('checkout/cart')->assignCustomer($quote, $customer);
        });

        expect((float) $quote->getShippingAddress()->getBaseShippingAmount())->toBe(7.0);
    });
});
