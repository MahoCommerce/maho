<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * A cart drops a product that a merchant disabled. The first calculation after it must be correct, because the cart saves it.
 */
beforeEach(function (): void {
    Mage::app()->setCurrentStore(1);
    Mage::app()->getStore(1)->setConfig('carriers/flatrate/active', '1');
    Mage::app()->getStore(1)->setConfig('carriers/flatrate/type', 'I');
    Mage::app()->getStore(1)->setConfig('carriers/flatrate/price', '5');
    $this->db = Mage::getSingleton('core/resource')->getConnection('core_write');
    $this->db->beginTransaction();

    $this->createProduct = fn(float $price, string $type = Mage_Catalog_Model_Product_Type::TYPE_SIMPLE): int => (int) Mage::getModel('catalog/product')
        ->setStoreId(0)
        ->setTypeId($type)
        ->setAttributeSetId(Mage::getModel('catalog/product')->getDefaultAttributeSetId())
        ->setSku('quote-disabled-' . uniqid())
        ->setName('Quote disabled product')
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setPrice($price)
        ->setWeight(1.0)
        ->setTaxClassId(0)
        ->setWebsiteIds([1])
        ->setStockData(['use_config_manage_stock' => 0, 'manage_stock' => 0, 'is_in_stock' => 1, 'qty' => 100])
        ->save()
        ->getId();
    $this->loadQuote = fn(int $quoteId): Mage_Sales_Model_Quote => Mage::getModel('sales/quote')->setStoreId(1)->load($quoteId);
    // A cart with one product to keep and one product of 20 that is disabled after the cart is saved
    $this->createQuote = function (int $keptId): int {
        $disabledId = ($this->createProduct)(20.0);
        $quote = Mage::getModel('sales/quote')->setStoreId(1)->setIsActive(true);
        $quote->getBillingAddress();
        $quote->getShippingAddress()->setCountryId('US')->setPostcode('90210')->setShippingMethod('flatrate_flatrate')->setCollectShippingRates();
        foreach ([$keptId, $disabledId] as $productId) {
            $quote->addProduct(Mage::getModel('catalog/product')->setStoreId(1)->load($productId), 1);
        }
        $quoteId = (int) $quote->collectTotals()->save()->getId();
        Mage::getModel('catalog/product')->load($disabledId)->setStatus(Mage_Catalog_Model_Product_Status::STATUS_DISABLED)->save();
        return $quoteId;
    };
});

afterEach(function (): void {
    $this->db->rollBack();
});

it('leaves a disabled product out of the totals and of the shipping price', function (bool $recollectOnLoad): void {
    $quoteId = ($this->createQuote)(($this->createProduct)(10.0));

    // Only a save in the admin sets the flag. An import or an API call does not
    $this->db->update(Mage::getSingleton('core/resource')->getTableName('sales/quote'), ['trigger_recollect' => (int) $recollectOnLoad], ['entity_id = ?' => $quoteId]);
    $quote = ($this->loadQuote)($quoteId)->collectTotals()->save();

    expect($quote->getAllItems())->toHaveCount(1);
    foreach ([$quote, ($this->loadQuote)($quoteId)] as $result) {
        expect((float) $result->getSubtotal())->toBe(10.0)
            ->and((float) $result->getShippingAddress()->getShippingAmount())->toBe(5.0)
            ->and((float) $result->getGrandTotal())->toBe(15.0);
    }
})->with(['admin save' => true, 'save outside the admin' => false]);

it('keeps the price of a virtual product when the only physical product is disabled', function (): void {
    $quoteId = ($this->createQuote)(($this->createProduct)(50.0, Mage_Catalog_Model_Product_Type::TYPE_VIRTUAL));

    $quote = ($this->loadQuote)($quoteId)->collectTotals();

    expect($quote->isVirtual())->toBeTrue()
        ->and((float) $quote->getBillingAddress()->getGrandTotal())->toBe(50.0)
        ->and((float) $quote->getShippingAddress()->getGrandTotal())->toBe(0.0)
        ->and((float) $quote->getGrandTotal())->toBe(50.0);
});
