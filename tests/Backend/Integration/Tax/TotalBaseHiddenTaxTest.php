<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tax
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('charges no hidden tax for a tax cent that the total based calculation moves to an item with no discount', function (): void {
    $connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    $connection->beginTransaction();
    try {
        [$cart, $quote, $skus, $websiteId, $name] = taxedQuote(true, 25.0, [1.03, 1.04]);
        Mage::getModel('salesrule/rule')->setName($name)->setIsActive(true)
            ->setWebsiteIds([$websiteId])->setCustomerGroupIds([Mage_Customer_Model_Group::NOT_LOGGED_IN_ID])
            ->setCouponType(Mage_SalesRule_Model_Rule::COUPON_TYPE_NO_COUPON)
            ->setSimpleAction(Mage_SalesRule_Model_Rule::BY_FIXED_ACTION)->setDiscountAmount(0.03)
            ->loadPost(['actions' => [
                '1' => ['type' => 'salesrule/rule_condition_product_combine', 'aggregator' => 'all', 'value' => '1'],
                '1--1' => ['type' => 'salesrule/rule_condition_product', 'attribute' => 'sku', 'operator' => '==', 'value' => $skus[1]],
            ]])->save();
        $cart->collectAndSave($quote);

        $address = $quote->getBillingAddress();
        expect(round((float) $quote->getGrandTotal(), 4))->toBe(2.04)
            ->and(round((float) $address->getTaxAmount(), 4))->toBe(0.41)
            ->and(round((float) $address->getTotalAmount('hidden_tax'), 4))->toBe(0.0)
            ->and(round((float) $address->getDiscountAmount(), 4))->toBe(-0.03);
    } finally {
        $connection->rollBack();
    }
});

it('gives the tax cent that is left in a rate to the first item of a tie', function (): void {
    $connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    $connection->beginTransaction();
    try {
        [$cart, $quote] = taxedQuote(false, 10.0, [0.33, 0.33, 0.33]);
        $cart->collectAndSave($quote);

        $itemTaxes = array_map(static fn(Mage_Sales_Model_Quote_Item $item): float => round((float) $item->getTaxAmount(), 4), $quote->getAllVisibleItems());
        expect($itemTaxes)->toBe([0.04, 0.03, 0.03])
            ->and(round((float) $quote->getBillingAddress()->getTaxAmount(), 4))->toBe(0.1)
            ->and(round((float) $quote->getGrandTotal(), 4))->toBe(1.09);
    } finally {
        $connection->rollBack();
    }
});
