<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tax
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Build a quote of virtual products, one for each price, taxed with the total based calculation at $rate.
 * The caller starts and rolls back the transaction.
 *
 * @param list<float> $prices
 * @return array{Mage_Checkout_Service_Cart, Mage_Sales_Model_Quote, list<string>, int, string}
 */
function totalBaseTaxQuote(bool $priceIncludesTax, float $rate, array $prices): array
{
    $store = setStoreDisplayCurrency('USD', 'USD');
    $storeId = (int) $store->getId();
    $websiteId = (int) $store->getWebsiteId();
    Mage::app()->setCurrentStore($storeId);
    foreach ([
        Mage_Weee_Helper_Data::XML_PATH_FPT_ENABLED => '0',
        Mage_Tax_Model_Config::CONFIG_XML_PATH_APPLY_AFTER_DISCOUNT => '1',
        Mage_Tax_Model_Config::CONFIG_XML_PATH_DISCOUNT_TAX => '1',
        Mage_Tax_Model_Config::CONFIG_XML_PATH_PRICE_INCLUDES_TAX => $priceIncludesTax ? '1' : '0',
        Mage_Tax_Model_Config::XML_PATH_ALGORITHM => Mage_Tax_Model_Calculation::CALC_TOTAL_BASE,
        Mage_Tax_Model_Config::CONFIG_XML_PATH_DEFAULT_COUNTRY => 'US',
    ] as $path => $value) {
        $store->setConfig($path, $value);
    }
    $connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    $connection->update(Mage::getSingleton('core/resource')->getTableName('salesrule/rule'), ['is_active' => 0]);

    $name = 'Total based tax ' . uniqid();
    $productClass = Mage::getModel('tax/class')->setClassType(Mage_Tax_Model_Class::TAX_CLASS_TYPE_PRODUCT)->setClassName($name)->save();
    $customerClassId = (int) Mage::getModel('customer/group')->getTaxClassId(Mage_Customer_Model_Group::NOT_LOGGED_IN_ID);
    $taxRate = Mage::getService('tax/rate')->save(Mage::getModel('tax/calculation_rate')
        ->setCode($name)->setTaxCountryId('US')->setTaxPostcode('*')->setRate($rate));
    Mage::getService('tax/rule')->save(Mage::getModel('tax/calculation_rule')->setCode($name)
        ->setPriority(0)->setPosition(0)->setTaxCustomerClass([$customerClassId])
        ->setTaxProductClass([(int) $productClass->getId()])->setTaxRate([(int) $taxRate->getId()]));

    $cart = Mage::getService('checkout/cart');
    $quote = $cart->create(null, $storeId)->setCustomerGroupId(Mage_Customer_Model_Group::NOT_LOGGED_IN_ID);
    $taxAddress = ['country_id' => 'US', 'region_id' => 12, 'postcode' => '90210'];
    $quote->getBillingAddress()->addData($taxAddress);
    $quote->getShippingAddress()->addData($taxAddress);
    $skus = [];
    foreach ($prices as $price) {
        $product = Mage::getModel('catalog/product')->setStoreId(0);
        $product->setAttributeSetId($product->getDefaultAttributeSetId())
            ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_VIRTUAL)
            ->setSku('total-base-tax-' . uniqid())->setName($name)->setPrice($price)
            ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
            ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
            ->setTaxClassId((int) $productClass->getId())->setWebsiteIds([$websiteId])
            ->setStockData(['use_config_manage_stock' => 0, 'manage_stock' => 0, 'is_in_stock' => 1, 'qty' => 20])
            ->save();
        $product = Mage::getModel('catalog/product')->setStoreId($storeId)->load($product->getId());
        $skus[] = $product->getSku();
        $cart->addProduct($quote, $product, new Maho\DataObject(['qty' => 1]), save: false);
    }
    return [$cart, $quote, $skus, $websiteId, $name];
}

it('charges no hidden tax for a tax cent that the total based calculation moves to an item with no discount', function (): void {
    $connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    $connection->beginTransaction();
    try {
        [$cart, $quote, $skus, $websiteId, $name] = totalBaseTaxQuote(true, 25.0, [1.03, 1.04]);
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
        [$cart, $quote] = totalBaseTaxQuote(false, 10.0, [0.33, 0.33, 0.33]);
        $cart->collectAndSave($quote);

        $itemTaxes = array_map(static fn(Mage_Sales_Model_Quote_Item $item): float => round((float) $item->getTaxAmount(), 4), $quote->getAllVisibleItems());
        expect($itemTaxes)->toBe([0.04, 0.03, 0.03])
            ->and(round((float) $quote->getBillingAddress()->getTaxAmount(), 4))->toBe(0.1)
            ->and(round((float) $quote->getGrandTotal(), 4))->toBe(1.09);
    } finally {
        $connection->rollBack();
    }
});
