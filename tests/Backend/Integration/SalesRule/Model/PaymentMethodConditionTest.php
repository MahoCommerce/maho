<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_SalesRule
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

beforeEach(function (): void {
    $this->connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    $this->connection->beginTransaction();
});

afterEach(function (): void {
    $this->connection->rollBack();
});

it('removes the discount and the free shipping of a payment method rule when the payment method changes in the same request', function (bool $methodOnAddress): void {
    $group = Mage::getModel('customer/group')
        ->setCode('Payment rule test ' . uniqid())
        ->setTaxClassId((int) Mage::getModel('customer/group')->getTaxClassId(Mage_Customer_Model_Group::NOT_LOGGED_IN_ID))
        ->save();
    $rule = Mage::getModel('salesrule/rule')->loadPost([
        'name' => 'Payment rule test',
        'is_active' => 1,
        'coupon_type' => Mage_SalesRule_Model_Rule::COUPON_TYPE_NO_COUPON,
        'website_ids' => [1],
        'customer_group_ids' => [(int) $group->getId()],
        'simple_action' => Mage_SalesRule_Model_Rule::BY_PERCENT_ACTION,
        'discount_amount' => 10,
        'simple_free_shipping' => Mage_SalesRule_Model_Rule::FREE_SHIPPING_ADDRESS,
        'conditions' => [
            '1' => ['type' => 'salesrule/rule_condition_combine', 'aggregator' => 'all', 'value' => '1', 'new_child' => ''],
            '1--1' => [
                'type' => 'salesrule/rule_condition_address',
                'attribute' => 'payment_method',
                'operator' => '==',
                'value' => 'checkmo',
            ],
        ],
    ])->save();
    $ruleId = (string) $rule->getId();

    $product = Mage::getModel('catalog/product')->setStoreId(0);
    $product->setAttributeSetId($product->getDefaultAttributeSetId())
        ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)
        ->setSku('payment-rule-' . uniqid())
        ->setName('Payment rule test item')
        ->setPrice(50.0)
        ->setWeight(1.0)
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setTaxClassId(0)
        ->setWebsiteIds([1])
        ->setStockData(['use_config_manage_stock' => 0, 'manage_stock' => 0, 'is_in_stock' => 1, 'qty' => 100])
        ->save();

    $quote = Mage::getModel('sales/quote')->setStoreId(1)->setCustomerGroupId((int) $group->getId());
    $addressData = ['country_id' => 'US', 'region_id' => 12, 'postcode' => '90210'];
    $quote->getBillingAddress()->addData($addressData);
    $quote->getShippingAddress()->addData($addressData);
    $quote->addProduct(Mage::getModel('catalog/product')->setStoreId(1)->load($product->getId()), 1);
    $quote->getPayment()->setMethod('checkmo');
    $quote->save();
    $address = $quote->getShippingAddress();

    $quote->setTotalsCollectedFlag(false)->collectTotals();
    expect((float) $address->getDiscountAmount())->toBe(-5.0)
        ->and($address->getFreeShipping())->toBeTrue()
        ->and(explode(',', (string) $quote->getAppliedRuleIds()))->toContain($ruleId);

    $quote->getPayment()->setMethod('banktransfer');
    if ($methodOnAddress) {
        $address->setPaymentMethod('banktransfer');
    }
    $quote->setTotalsCollectedFlag(false)->collectTotals();

    expect((float) $address->getDiscountAmount())->toBe(0.0)
        ->and($address->getFreeShipping())->toBeFalse()
        ->and(explode(',', (string) $address->getAppliedRuleIds()))->not->toContain($ruleId)
        ->and(explode(',', (string) $quote->getAppliedRuleIds()))->not->toContain($ruleId);
})->with([
    'the cart service sets the method on the address' => [true],
    'only the quote payment changes' => [false],
]);
