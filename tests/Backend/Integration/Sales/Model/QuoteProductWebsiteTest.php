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

    $this->createProduct = fn(string $type, float $price, array $data = []): int => (int) Mage::getModel('catalog/product')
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
        ->addData($data)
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

it('removes a product from the cart when the product leaves the website', function (): void {
    $keptId = ($this->createProduct)(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE, 10.0);
    $removedId = ($this->createProduct)(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE, 20.0);
    $quoteId = ($this->createQuote)([$keptId => ['qty' => 1], $removedId => ['qty' => 1]]);
    expect(($this->loadQuote)($quoteId)->getAllItems())->toHaveCount(2);

    ($this->removeFromWebsite)($removedId);

    $quote = ($this->loadQuote)($quoteId);
    $productIds = array_map(fn(Mage_Sales_Model_Quote_Item $item): int => (int) $item->getProductId(), $quote->getAllItems());
    expect(array_values($productIds))->toBe([$keptId])
        ->and((float) $quote->getSubtotal())->toBe(10.0);
});

it('counts each item once when the totals are the first thing that reads the items', function (): void {
    $keptId = ($this->createProduct)(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE, 10.0);
    $removedId = ($this->createProduct)(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE, 20.0);
    $quoteId = ($this->createQuote)([$keptId => ['qty' => 1], $removedId => ['qty' => 1]]);
    ($this->removeFromWebsite)($removedId);

    $quote = ($this->loadQuote)($quoteId)->collectTotals();

    expect((float) $quote->getSubtotal())->toBe(10.0)
        ->and((float) $quote->getGrandTotal())->toBe(10.0);
});

/**
 * Put a configurable product of the catalog in a cart, with its first variant.
 *
 * @return array{int, int, int} the ID of the quote, of the configurable product and of the variant
 */
function quoteWebsiteConfigurable(Closure $createQuote): array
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
    return [$createQuote([$parentId => ['qty' => 1, 'super_attribute' => $superAttribute]]), $parentId, (int) $variant->getId()];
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

it('removes a configurable product and its variant when the configurable product leaves the website', function (): void {
    [$quoteId, $parentId] = quoteWebsiteConfigurable($this->createQuote);

    ($this->removeFromWebsite)($parentId);

    $quote = ($this->loadQuote)($quoteId);
    expect($quote->getAllItems())->toHaveCount(0)
        ->and((float) $quote->getSubtotal())->toBe(0.0);
});
