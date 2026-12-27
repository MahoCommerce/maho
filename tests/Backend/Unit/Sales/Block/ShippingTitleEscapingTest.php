<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

const SHIPPING_TITLE_PAYLOAD = '<img src=x onerror=alert(1)>';

class ShippingTitleTaxCheckoutStub extends Mage_Tax_Block_Checkout_Shipping
{
    #[\Override]
    public function displayBoth(): bool
    {
        return false;
    }

    #[\Override]
    public function displayIncludeTax(): bool
    {
        return true;
    }
}

class ShippingTitleOrderCreateStub extends Mage_Adminhtml_Block_Sales_Order_Create_Totals_Shipping
{
    #[\Override]
    public function displayBoth(): bool
    {
        return false;
    }

    #[\Override]
    public function displayIncludeTax(): bool
    {
        return true;
    }
}

class ShippingTitleProgressStub extends Mage_Checkout_Block_Onepage_Progress
{
    #[\Override]
    public function getCheckout(): \Mage_Checkout_Model_Session
    {
        $checkout = new Mage_Checkout_Model_Session();
        $checkout->setData('steps', ['shipping_method' => ['complete' => true]]);
        return $checkout;
    }

    #[\Override]
    public function getShippingMethod(): ?string
    {
        return 'flatrate_flatrate';
    }

    #[\Override]
    public function getShippingDescription(): ?string
    {
        return SHIPPING_TITLE_PAYLOAD;
    }

    #[\Override]
    public function getShippingPriceExclTax(): string
    {
        return '';
    }

    #[\Override]
    public function getShippingPriceInclTax(): string
    {
        return '';
    }
}

function shippingTitleTotal(): Mage_Sales_Model_Quote_Address_Total
{
    $total = new Mage_Sales_Model_Quote_Address_Total();
    $total->setData(['code' => 'shipping', 'title' => 'Shipping & Handling (' . SHIPPING_TITLE_PAYLOAD . ')', 'value' => 5]);
    $total->setAddress(new Mage_Sales_Model_Quote_Address());
    return $total;
}

it('escapes the shipping total title in the storefront totals', function (): void {
    Mage::getDesign()->setArea('frontend')->setPackageName('base')->setTheme('default');
    $html = Mage::app()->getLayout()->createBlock(ShippingTitleTaxCheckoutStub::class)
        ->setTemplate('tax/checkout/shipping.phtml')
        ->setTotal(shippingTitleTotal())
        ->toHtml();

    expect($html)->toContain('Shipping &amp; Handling (&lt;img src=x onerror=alert(1)&gt;)')
        ->and($html)->not->toContain(SHIPPING_TITLE_PAYLOAD);
});

it('escapes the shipping total title in the admin order creation totals', function (): void {
    Mage::getDesign()->setArea('adminhtml')->setPackageName('default')->setTheme('default');
    $html = Mage::app()->getLayout()->createBlock(ShippingTitleOrderCreateStub::class)
        ->setTemplate('sales/order/create/totals/shipping.phtml')
        ->setTotal(shippingTitleTotal())
        ->toHtml();

    expect($html)->toContain('Shipping &amp; Handling (&lt;img src=x onerror=alert(1)&gt;)')
        ->and($html)->not->toContain(SHIPPING_TITLE_PAYLOAD);
});

it('escapes the shipping description in the checkout progress', function (): void {
    Mage::getDesign()->setArea('frontend')->setPackageName('base')->setTheme('default');
    $html = Mage::app()->getLayout()->createBlock(ShippingTitleProgressStub::class)
        ->setTemplate('checkout/onepage/progress/shipping_method.phtml')
        ->toHtml();

    expect($html)->toContain('&lt;img src=x onerror=alert(1)&gt;')
        ->and($html)->not->toContain(SHIPPING_TITLE_PAYLOAD);
});
