<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * A cart keeps only the products of its website. A merchant can remove a product from the website while it is in a cart.
 */
beforeEach(function (): void {
    Mage::app()->setCurrentStore(1);
    $this->db = Mage::getSingleton('core/resource')->getConnection('core_write');
    $this->db->beginTransaction();

    $this->createProduct = fn(float $price): int => (int) Mage::getModel('catalog/product')
        ->setStoreId(0)
        ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)
        ->setAttributeSetId(Mage::getModel('catalog/product')->getDefaultAttributeSetId())
        ->setSku('quote-website-' . uniqid())
        ->setName('Quote website product')
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setPrice($price)
        ->setWeight(1.0)
        ->setTaxClassId(0)
        ->setWebsiteIds([1])
        ->setStockData(['use_config_manage_stock' => 0, 'manage_stock' => 0, 'is_in_stock' => 1, 'qty' => 100])
        ->save()
        ->getId();
    $this->removeFromWebsite = fn(int $productId): Mage_Catalog_Model_Product => Mage::getModel('catalog/product')->load($productId)->setWebsiteIds([])->save();
    $this->loadQuote = fn(int $quoteId): Mage_Sales_Model_Quote => Mage::getModel('sales/quote')->setStoreId(1)->load($quoteId);
    $this->createQuote = function (array $requests): int {
        $quote = Mage::getModel('sales/quote')->setStoreId(1)->setIsActive(true);
        $quote->getBillingAddress();
        $quote->getShippingAddress();
        foreach ($requests as $productId => $request) {
            $item = $quote->addProduct(Mage::getModel('catalog/product')->setStoreId(1)->load($productId), new \Maho\DataObject($request));
            expect($item)->toBeInstanceOf(Mage_Sales_Model_Quote_Item::class);
        }
        return (int) $quote->collectTotals()->save()->getId();
    };
});

afterEach(function (): void {
    $this->db->rollBack();
});

/**
 * Put a configurable product of the catalog in a cart, with its first variant.
 *
 * @return array{int, int, int} the ID of the quote, of the configurable product and of the variant
 */
function quoteWebsiteConfigurable(Closure $createQuote, array $otherRequests = []): array
{
    $parent = Mage::getResourceModel('catalog/product_collection')
        ->setStoreId(1)
        ->addStoreFilter(1)
        ->addAttributeToFilter('type_id', Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE)
        ->addAttributeToFilter('status', Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setPageSize(1)
        ->getFirstItem();
    if (!$parent->getId()) {
        test()->markTestSkipped('The catalog has no configurable product.');
    }
    $parent = Mage::getModel('catalog/product')->setStoreId(1)->load($parent->getId());
    $type = $parent->getTypeInstance(true);
    $variant = array_first($type->getUsedProducts(null, $parent));
    $superAttribute = [];
    foreach ($type->getConfigurableAttributesAsArray($parent) as $attribute) {
        $superAttribute[$attribute['attribute_id']] = $variant->getData($attribute['attribute_code']);
    }
    $parentId = (int) $parent->getId();
    $requests = $otherRequests + [$parentId => ['qty' => 1, 'super_attribute' => $superAttribute]];
    return [$createQuote($requests), $parentId, (int) $variant->getId()];
}

it('blocks a configurable product while its variant is not in the website, and keeps the variant in the cart', function (): void {
    [$quoteId, , $variantId] = quoteWebsiteConfigurable($this->createQuote);
    $websiteIds = Mage::getModel('catalog/product')->load($variantId)->getWebsiteIds();

    ($this->removeFromWebsite)($variantId);

    $quote = ($this->loadQuote)($quoteId);
    $items = $quote->getAllVisibleItems();
    expect($items)->toHaveCount(1)
        ->and($items[0]->getHasError())->toBeTrue()
        ->and($quote->getHasError())->toBeTrue();
    $quote->collectTotals()->save();

    Mage::getModel('catalog/product')->load($variantId)->setWebsiteIds($websiteIds)->save();

    $quote = ($this->loadQuote)($quoteId);
    $items = $quote->getAllVisibleItems();
    expect($items[0]->getHasError())->toBeFalsy()
        ->and($items[0]->getChildren())->toHaveCount(1)
        ->and((int) $items[0]->getChildren()[0]->getProductId())->toBe($variantId);
});

it('removes a product and its variant from the cart and from the totals when the product leaves the website', function (): void {
    $keptId = ($this->createProduct)(10.0);
    [$quoteId, $parentId] = quoteWebsiteConfigurable($this->createQuote, [$keptId => ['qty' => 1]]);

    ($this->removeFromWebsite)($parentId);

    // A page only reads the cart. The checkout collects the totals before it reads the items.
    $quotes = [
        'read' => ($this->loadQuote)($quoteId),
        'collect first' => ($this->loadQuote)($quoteId)->collectTotals(),
    ];
    foreach ($quotes as $case => $quote) {
        $productIds = array_map(fn(Mage_Sales_Model_Quote_Item $item): int => (int) $item->getProductId(), $quote->getAllItems());
        expect(array_values($productIds))->toBe([$keptId], $case)
            ->and((float) $quote->getSubtotal())->toBe(10.0, $case);
    }

    // A change after the read counts in the totals
    $quotes['read']->getItemsCollection()->getItemByColumnValue('product_id', $keptId)->setQty(3.0);
    expect((float) $quotes['read']->collectTotals()->getSubtotal())->toBe(30.0);
});

it('asks for new shipping rates when a product leaves the website', function (): void {
    $keptId = ($this->createProduct)(10.0);
    $removedId = ($this->createProduct)(20.0);
    $quoteId = ($this->createQuote)([$keptId => ['qty' => 1], $removedId => ['qty' => 1]]);
    $quote = ($this->loadQuote)($quoteId);
    $quote->getShippingAddress()->setCountryId('US')->setPostcode('90210')->setShippingMethod('flatrate_flatrate')->setCollectShippingRates();
    $quote->collectTotals()->save();
    $shippingOfTwo = (float) $quote->getShippingAddress()->getShippingAmount();
    expect($shippingOfTwo)->toBeGreaterThan(0.0);

    ($this->removeFromWebsite)($removedId);

    $address = ($this->loadQuote)($quoteId)->collectTotals()->getShippingAddress();
    expect((float) $address->getShippingAmount())->toBe($shippingOfTwo / 2);
});

it('refuses an order that loses its free shipping because a product left the website', function (): void {
    Mage::app()->getStore(1)
        ->setConfig('carriers/freeshipping/active', '1')
        ->setConfig('carriers/freeshipping/free_shipping_subtotal', '25');
    $keptId = ($this->createProduct)(10.0);
    $removedId = ($this->createProduct)(20.0);
    $quote = createPlaceableQuote(Mage::getModel('catalog/product')->setStoreId(1)->load($keptId), 1);
    $quote->addProduct(Mage::getModel('catalog/product')->setStoreId(1)->load($removedId), 1);
    $quote->getShippingAddress()->setShippingMethod('freeshipping_freeshipping')->setCollectShippingRates();
    $quote->resetCollectedTotals()->collectTotals()->save();
    expect($quote->getShippingAddress()->getShippingMethod())->toBe('freeshipping_freeshipping');

    ($this->removeFromWebsite)($removedId);

    $quote = ($this->loadQuote)((int) $quote->getId());
    expect(fn() => Mage::getService('sales/order')->submit($quote, Mage_Checkout_Model_Actor::Staff, sendConfirmation: false))
        ->toThrow(Mage_Core_Exception_Input::class, 'Please specify a shipping method.');
});
