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
        [$cart, $quote, , $websiteId, $name, $productClassId] = taxedQuote(
            true,
            10.0,
            [10.0],
            Mage_Tax_Model_Calculation::CALC_UNIT_BASE,
            Mage_Catalog_Model_Product_Type::TYPE_SIMPLE,
        );
        $store = Mage::app()->getStore($quote->getStoreId());
        foreach ([
            Mage_Tax_Model_Config::CONFIG_XML_PATH_SHIPPING_INCLUDES_TAX => '1',
            Mage_Tax_Model_Config::CONFIG_XML_PATH_SHIPPING_TAX_CLASS => (string) $productClassId,
            'carriers/flatrate/active' => '1',
            'carriers/flatrate/type' => 'O',
            'carriers/flatrate/price' => '1.04',
            'carriers/flatrate/sallowspecific' => '0',
        ] as $path => $value) {
            $store->setConfig($path, $value);
        }
        Mage::getModel('salesrule/rule')->setName($name)->setIsActive(true)
            ->setWebsiteIds([$websiteId])->setCustomerGroupIds([Mage_Customer_Model_Group::NOT_LOGGED_IN_ID])
            ->setCouponType(Mage_SalesRule_Model_Rule::COUPON_TYPE_NO_COUPON)
            ->setSimpleAction(Mage_SalesRule_Model_Rule::BY_PERCENT_ACTION)->setDiscountAmount(10.0)
            ->setApplyToShipping()->save();
        $quote->getShippingAddress()->setCollectShippingRates(true)->setShippingMethod('flatrate_flatrate');
        $cart->collectAndSave($quote);

        $address = $quote->getShippingAddress();
        expect(round((float) $address->getShippingTaxAmount(), 4))->toBe(0.09)
            ->and(round((float) $address->getShippingHiddenTaxAmount(), 4))->toBe(0.0)
            ->and(round((float) $quote->getGrandTotal(), 4))->toBe(9.94);
    } finally {
        $connection->rollBack();
    }
});
