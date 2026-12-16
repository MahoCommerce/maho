<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tax
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('takes the hidden shipping tax of the unit based calculation from the rounded taxes before and after the discount', function (): void {
    $connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    $connection->beginTransaction();
    try {
        [$cart, $quote, , $websiteId, $name] = taxedQuote(
            true,
            10.0,
            [10.0],
            Mage_Tax_Model_Calculation::CALC_UNIT_BASE,
            Mage_Catalog_Model_Product_Type::TYPE_SIMPLE,
            shippingPrice: 1.04,
        );
        Mage::getModel('salesrule/rule')->setName($name)->setIsActive(true)
            ->setWebsiteIds([$websiteId])->setCustomerGroupIds([Mage_Customer_Model_Group::NOT_LOGGED_IN_ID])
            ->setCouponType(Mage_SalesRule_Model_Rule::COUPON_TYPE_NO_COUPON)
            ->setSimpleAction(Mage_SalesRule_Model_Rule::BY_PERCENT_ACTION)->setDiscountAmount(10.0)
            ->setApplyToShipping()->save();
        $cart->collectAndSave($quote);

        $address = $quote->getShippingAddress();
        expect(round((float) $address->getShippingTaxAmount(), 4))->toBe(0.09)
            ->and(round((float) $address->getShippingHiddenTaxAmount(), 4))->toBe(0.0)
            ->and(round((float) $quote->getGrandTotal(), 4))->toBe(9.94);
    } finally {
        $connection->rollBack();
    }
});

it('gives an item the tax cent that the subtotal collector gave it, and the rest of the rate to the shipping', function (): void {
    $connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    $connection->beginTransaction();
    try {
        [$cart, $quote] = taxedQuote(
            true,
            25.0,
            [1.03],
            productType: Mage_Catalog_Model_Product_Type::TYPE_SIMPLE,
            shippingPrice: 1.04,
        );
        $cart->collectAndSave($quote);

        $item = $quote->getAllVisibleItems()[0];
        $address = $quote->getShippingAddress();
        expect(round((float) $item->getTaxAmount(), 4))->toBe(0.21)
            ->and(round((float) $item->getRowTotal() + (float) $item->getTaxAmount(), 4))->toBe(1.03)
            ->and(round((float) $address->getShippingTaxAmount(), 4))->toBe(0.2)
            ->and(round((float) $address->getTaxAmount(), 4))->toBe(0.41)
            ->and(round((float) $quote->getGrandTotal(), 4))->toBe(2.07);
    } finally {
        $connection->rollBack();
    }
});

it('rounds a rate whose tax ends on a half cent the same in the tax and the shipping tax collectors', function (
    bool $priceIncludesTax,
    float $rate,
    float $shippingPrice,
    float $shippingTax,
    float $tax,
    float $grandTotal,
): void {
    $connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    $connection->beginTransaction();
    try {
        [$cart, $quote] = taxedQuote(
            $priceIncludesTax,
            $rate,
            [5.00],
            productType: Mage_Catalog_Model_Product_Type::TYPE_SIMPLE,
            shippingPrice: $shippingPrice,
        );
        $cart->collectAndSave($quote);

        $address = $quote->getShippingAddress();
        expect(round((float) $address->getShippingTaxAmount(), 4))->toBe($shippingTax)
            ->and(round((float) $address->getShippingInclTax() - (float) $address->getShippingAmount(), 4))->toBe($shippingTax)
            ->and(round((float) $address->getTaxAmount(), 4))->toBe($tax)
            ->and(round((float) $quote->getGrandTotal(), 4))->toBe($grandTotal);
    } finally {
        $connection->rollBack();
    }
})->with([
    '19% on prices without tax, 0.95 + 1.045' => [false, 19.0, 5.50, 1.05, 2.0, 12.5],
    '20% on prices with tax, 0.8333 + 1.3417' => [true, 20.0, 8.05, 1.35, 2.18, 13.05],
]);
