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
    $taxConfig = Mage::getSingleton('tax/config');
    $cachedShippingIncludesTax = (fn(): ?bool => $this->_shippingPriceIncludeTax)->call($taxConfig);
    try {
        $store = setStoreDisplayCurrency('USD', 'USD');
        $storeId = (int) $store->getId();
        $websiteId = (int) $store->getWebsiteId();
        Mage::app()->setCurrentStore($storeId);
        $name = 'Shipping hidden tax ' . uniqid();
        $productClass = Mage::getModel('tax/class')->setClassType(Mage_Tax_Model_Class::TAX_CLASS_TYPE_PRODUCT)->setClassName($name)->save();
        foreach ([
            Mage_Weee_Helper_Data::XML_PATH_FPT_ENABLED => '0',
            Mage_Tax_Model_Config::CONFIG_XML_PATH_APPLY_AFTER_DISCOUNT => '1',
            Mage_Tax_Model_Config::CONFIG_XML_PATH_DISCOUNT_TAX => '1',
            Mage_Tax_Model_Config::CONFIG_XML_PATH_PRICE_INCLUDES_TAX => '1',
            Mage_Tax_Model_Config::CONFIG_XML_PATH_SHIPPING_INCLUDES_TAX => '1',
            Mage_Tax_Model_Config::CONFIG_XML_PATH_SHIPPING_TAX_CLASS => (string) $productClass->getId(),
            Mage_Tax_Model_Config::XML_PATH_ALGORITHM => Mage_Tax_Model_Calculation::CALC_UNIT_BASE,
            Mage_Tax_Model_Config::CONFIG_XML_PATH_DEFAULT_COUNTRY => 'US',
            'carriers/flatrate/active' => '1',
            'carriers/flatrate/type' => 'O',
            'carriers/flatrate/price' => '1.04',
            'carriers/flatrate/sallowspecific' => '0',
        ] as $path => $value) {
            $store->setConfig($path, $value);
        }
        $taxConfig->setShippingPriceIncludeTax(true);
        $connection->update(Mage::getSingleton('core/resource')->getTableName('salesrule/rule'), ['is_active' => 0]);

        $customerClassId = (int) Mage::getModel('customer/group')->getTaxClassId(Mage_Customer_Model_Group::NOT_LOGGED_IN_ID);
        $rate = Mage::getService('tax/rate')->save(Mage::getModel('tax/calculation_rate')
            ->setCode($name)->setTaxCountryId('US')->setTaxPostcode('*')->setRate(10.0));
        Mage::getService('tax/rule')->save(Mage::getModel('tax/calculation_rule')->setCode($name)
            ->setPriority(0)->setPosition(0)->setTaxCustomerClass([$customerClassId])
            ->setTaxProductClass([(int) $productClass->getId()])->setTaxRate([(int) $rate->getId()]));
        Mage::getModel('salesrule/rule')->setName($name)->setIsActive(true)
            ->setWebsiteIds([$websiteId])->setCustomerGroupIds([Mage_Customer_Model_Group::NOT_LOGGED_IN_ID])
            ->setCouponType(Mage_SalesRule_Model_Rule::COUPON_TYPE_NO_COUPON)
            ->setSimpleAction(Mage_SalesRule_Model_Rule::BY_PERCENT_ACTION)->setDiscountAmount(10.0)
            ->setApplyToShipping()->save();

        $product = Mage::getModel('catalog/product')->setStoreId(0);
        $product->setAttributeSetId($product->getDefaultAttributeSetId())
            ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)
            ->setSku('shipping-hidden-tax-' . uniqid())->setName($name)->setPrice(10.0)->setWeight(1)
            ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
            ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
            ->setTaxClassId((int) $productClass->getId())->setWebsiteIds([$websiteId])
            ->setStockData(['use_config_manage_stock' => 0, 'manage_stock' => 0, 'is_in_stock' => 1, 'qty' => 20])
            ->save();
        $product = Mage::getModel('catalog/product')->setStoreId($storeId)->load($product->getId());

        $cart = Mage::getService('checkout/cart');
        $quote = $cart->create(null, $storeId)->setCustomerGroupId(Mage_Customer_Model_Group::NOT_LOGGED_IN_ID);
        $taxAddress = ['country_id' => 'US', 'region_id' => 12, 'postcode' => '90210'];
        $quote->getBillingAddress()->addData($taxAddress);
        $quote->getShippingAddress()->addData($taxAddress);
        $cart->addProduct($quote, $product, new Maho\DataObject(['qty' => 1]), save: false);
        $quote->getShippingAddress()->setCollectShippingRates(true)->setShippingMethod('flatrate_flatrate');
        $cart->collectAndSave($quote);

        $address = $quote->getShippingAddress();
        expect(round((float) $address->getShippingTaxAmount(), 4))->toBe(0.09)
            ->and(round((float) $address->getShippingHiddenTaxAmount(), 4))->toBe(0.0)
            ->and(round((float) $quote->getGrandTotal(), 4))->toBe(9.94);
    } finally {
        (fn() => $this->_shippingPriceIncludeTax = $cachedShippingIncludesTax)->call($taxConfig);
        $connection->rollBack();
    }
});
