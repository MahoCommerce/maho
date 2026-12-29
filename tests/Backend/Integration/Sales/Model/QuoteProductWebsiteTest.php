<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * A cart keeps only the enabled products of its website. A merchant can remove a product from the website, or disable it, while it is in a cart.
 */
beforeEach(function (): void {
    Mage::app()->setCurrentStore(1);
    $this->db = Mage::getSingleton('core/resource')->getConnection('core_write');
    $this->db->beginTransaction();

    $this->createProduct = fn(float $price, string $type = Mage_Catalog_Model_Product_Type::TYPE_SIMPLE): int => (int) Mage::getModel('catalog/product')
        ->setStoreId(0)
        ->setTypeId($type)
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
    // This save marks no cart for a new calculation, because it loads no admin events
    $this->disable = fn(int $productId): Mage_Catalog_Model_Product => Mage::getModel('catalog/product')->load($productId)->setStatus(Mage_Catalog_Model_Product_Status::STATUS_DISABLED)->save();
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
    $this->selectFlatRate = function (int $quoteId): Mage_Sales_Model_Quote {
        $quote = ($this->loadQuote)($quoteId);
        $quote->getShippingAddress()->setCountryId('US')->setPostcode('90210')->setShippingMethod('flatrate_flatrate')->setCollectShippingRates();
        return $quote->collectTotals()->save();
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

it('does not count a product that left the website in the stock check of the other lines', function (): void {
    [$quoteId, $parentId, $variantId] = quoteWebsiteConfigurable($this->createQuote);
    $configurableRequest = ($this->loadQuote)($quoteId)->getAllVisibleItems()[0]->getBuyRequest()->getData();
    $setVariantStock = fn(float $qty): Mage_CatalogInventory_Model_Stock_Item => Mage::getModel('cataloginventory/stock_item')->loadByProduct($variantId)
        ->addData(['use_config_manage_stock' => 0, 'manage_stock' => 1, 'use_config_backorders' => 0, 'backorders' => 0, 'use_config_min_qty' => 0, 'min_qty' => 0, 'is_in_stock' => 1, 'qty' => $qty])
        ->save();

    // The variant is also a line of its own, before the configurable product. The two lines share the stock
    $setVariantStock(3.0);
    $quoteId = ($this->createQuote)([$variantId => ['qty' => 2], $parentId => $configurableRequest]);
    $setVariantStock(2.0);
    ($this->removeFromWebsite)($parentId);

    $quote = ($this->loadQuote)($quoteId);
    $items = $quote->getAllItems();
    expect($items)->toHaveCount(1)
        ->and((int) array_first($items)->getProductId())->toBe($variantId)
        ->and(array_first($items)->getHasError())->toBeFalsy()
        ->and($quote->getHasError())->toBeFalsy();
});

it('asks for new shipping rates when a product leaves the website', function (): void {
    $keptId = ($this->createProduct)(10.0);
    $removedId = ($this->createProduct)(20.0);
    $quoteId = ($this->createQuote)([$keptId => ['qty' => 1], $removedId => ['qty' => 1]]);
    $shippingOfTwo = (float) ($this->selectFlatRate)($quoteId)->getShippingAddress()->getShippingAmount();
    expect($shippingOfTwo)->toBeGreaterThan(0.0);

    ($this->removeFromWebsite)($removedId);

    $address = ($this->loadQuote)($quoteId)->collectTotals()->getShippingAddress();
    expect((float) $address->getShippingAmount())->toBe($shippingOfTwo / 2);
});

it('leaves a disabled product out of the totals and of the shipping price', function (bool $recollectOnLoad): void {
    $disabledId = ($this->createProduct)(20.0);
    $quoteId = ($this->createQuote)([($this->createProduct)(10.0) => ['qty' => 1], $disabledId => ['qty' => 1]]);
    $shippingOfTwo = (float) ($this->selectFlatRate)($quoteId)->getShippingAddress()->getShippingAmount();
    expect($shippingOfTwo)->toBeGreaterThan(0.0);

    ($this->disable)($disabledId);
    $this->db->update(Mage::getSingleton('core/resource')->getTableName('sales/quote'), ['trigger_recollect' => (int) $recollectOnLoad], ['entity_id = ?' => $quoteId]);
    $quote = ($this->loadQuote)($quoteId)->collectTotals()->save();

    expect($quote->getAllItems())->toHaveCount(1);
    foreach ([$quote, ($this->loadQuote)($quoteId)] as $result) {
        expect((float) $result->getSubtotal())->toBe(10.0)
            ->and((float) $result->getShippingAddress()->getShippingAmount())->toBe($shippingOfTwo / 2)
            ->and((float) $result->getGrandTotal())->toBe(10.0 + $shippingOfTwo / 2);
    }
})->with(['admin save' => true, 'save outside the admin' => false]);

it('removes a product from a cart that a page only reads, after a mass action of the product grid disables it', function (): void {
    $disabledId = ($this->createProduct)(20.0);
    $quoteId = ($this->createQuote)([($this->createProduct)(10.0) => ['qty' => 1], $disabledId => ['qty' => 1]]);
    // The cart of an open admin order is not active, and staff can sell a disabled product
    $adminOrderQuoteId = ($this->createQuote)([$disabledId => ['qty' => 1]]);
    ($this->loadQuote)($adminOrderQuoteId)->setIsActive(false)->save();

    Mage::app()->addEventArea(Mage_Core_Model_App_Area::AREA_ADMINHTML);
    Mage::getService('catalog/product')->updateStatus([$disabledId], Mage_Catalog_Model_Product_Status::STATUS_DISABLED, 0);

    $quote = ($this->loadQuote)($quoteId);
    expect($quote->getAllItems())->toHaveCount(1)
        ->and((float) $quote->getSubtotal())->toBe(10.0)
        ->and(($this->loadQuote)($adminOrderQuoteId)->getAllItems())->toHaveCount(1);
});

it('keeps the price of a virtual product when the only physical product is disabled', function (): void {
    $disabledId = ($this->createProduct)(20.0);
    $virtualId = ($this->createProduct)(50.0, Mage_Catalog_Model_Product_Type::TYPE_VIRTUAL);
    $quoteId = ($this->createQuote)([$virtualId => ['qty' => 1], $disabledId => ['qty' => 1]]);

    ($this->disable)($disabledId);
    $quote = ($this->loadQuote)($quoteId)->collectTotals();

    expect($quote->isVirtual())->toBeTrue()
        ->and((float) $quote->getBillingAddress()->getGrandTotal())->toBe(50.0)
        ->and((float) $quote->getShippingAddress()->getGrandTotal())->toBe(0.0)
        ->and((float) $quote->getGrandTotal())->toBe(50.0);
});

it('merges a guest cart without its disabled product', function (): void {
    [$ownId, $keptId, $disabledId] = [($this->createProduct)(5.0), ($this->createProduct)(10.0), ($this->createProduct)(20.0)];
    $customerQuoteId = ($this->createQuote)([$ownId => ['qty' => 1]]);
    $guestQuoteId = ($this->createQuote)([$keptId => ['qty' => 1], $disabledId => ['qty' => 1]]);

    ($this->disable)($disabledId);
    ($this->loadQuote)($customerQuoteId)->merge(($this->loadQuote)($guestQuoteId))->collectTotals()->save();

    $quote = ($this->loadQuote)($customerQuoteId);
    $productIds = array_map(fn(Mage_Sales_Model_Quote_Item $item): int => (int) $item->getProductId(), $quote->getAllItems());
    expect($productIds)->toEqualCanonicalizing([$ownId, $keptId])
        ->and((float) $quote->getSubtotal())->toBe(15.0);
});

it('leaves a disabled product out of a cart that the SOAP API reads', function (): void {
    $disabledId = ($this->createProduct)(20.0);
    $quoteId = ($this->createQuote)([($this->createProduct)(10.0) => ['qty' => 1], $disabledId => ['qty' => 1]]);

    ($this->disable)($disabledId);

    $info = Mage::getModel('checkout/cart_api')->info($quoteId);
    expect($info['items'])->toHaveCount(1)
        ->and((float) $info['subtotal'])->toBe(10.0);
});

it('refuses the order of a cart whose only product is disabled', function (): void {
    $productId = ($this->createProduct)(20.0);
    $quoteId = ($this->createQuote)([$productId => ['qty' => 1]]);

    ($this->disable)($productId);

    expect(fn() => Mage::getService('sales/order')->validateQuote(($this->loadQuote)($quoteId), Mage_Checkout_Model_Actor::Staff))
        ->toThrow(Mage_Core_Exception::class, 'Cart is empty');
});
