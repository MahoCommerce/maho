<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

/**
 * The stock check of a cart line counts every line of the same cart that takes the same product (#2345).
 * Each test has 12 units in stock.
 */

function cartStockProduct(array $stock = []): Mage_Catalog_Model_Product
{
    $product = Mage::getModel('catalog/product')->setStoreId(0)
        ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)
        ->setAttributeSetId(Mage::getModel('catalog/product')->getDefaultAttributeSetId())
        ->setSku('pest-cart-stock-' . uniqid())->setName('Pest cart stock product')->setPrice(10.0)->setWeight(1)
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setTaxClassId(0)->setWebsiteIds([1])
        ->setStockData($stock + ['use_config_manage_stock' => 0, 'manage_stock' => 1, 'use_config_backorders' => 0, 'backorders' => 0, 'is_in_stock' => 1, 'qty' => 12]);

    return $product->save();
}

/**
 * Add one line for each quantity. The custom option keeps the lines apart.
 */
function cartStockQuote(Mage_Catalog_Model_Product $product, float ...$quantities): Mage_Sales_Model_Quote
{
    $quote = Mage::getModel('sales/quote')->setStoreId(1);
    foreach ($quantities as $line => $qty) {
        $candidate = Mage::getModel('catalog/product')->setStoreId(1)->load($product->getId());
        $quote->addProduct($candidate->addCustomOption('line', (string) $line), $qty);
    }
    $quote->getShippingAddress();

    return $quote->collectTotals()->save();
}

/**
 * Load the cart as a new request does.
 */
function cartStockReload(Mage_Sales_Model_Quote $quote): Mage_Sales_Model_Quote
{
    Mage::unregister('_singleton/cataloginventory/observer');

    return Mage::getModel('sales/quote')->setStoreId(1)->load($quote->getId());
}

/**
 * @return list<bool>
 */
function cartStockErrors(Mage_Sales_Model_Quote $quote): array
{
    return array_map(static fn(Mage_Sales_Model_Quote_Item $item): bool => (bool) $item->getHasError(), array_values($quote->getAllVisibleItems()));
}

/**
 * Lower the stock under a saved cart, so that a cart above the stock can exist.
 */
function cartStockSetQty(Mage_Catalog_Model_Product $product, float $qty): void
{
    Mage::getModel('cataloginventory/stock_item')->loadByProduct((int) $product->getId())->setQty($qty)->save();
}

beforeEach(function (): void {
    $this->product = cartStockProduct();
});

afterEach(function (): void {
    Mage::register('isSecureArea', true, true);
    foreach (Mage::getResourceModel('catalog/product_collection')->addAttributeToFilter('sku', ['like' => 'pest-cart-stock-%']) as $product) {
        $product->delete();
    }
    Mage::unregister('isSecureArea');
});

it('refuses a second new line that takes the cart above the stock', function (): void {
    cartStockQuote($this->product, 7, 7);
})->throws(Mage_Core_Exception::class, 'is not available');

it('does not count the lines of another cart', function (): void {
    $first = cartStockReload(cartStockQuote($this->product, 12));
    $second = cartStockQuote($this->product, 12);

    expect(cartStockErrors($first))->toBe([false])
        ->and(cartStockErrors($second))->toBe([false]);
});

it('clears the error of the other lines when a line gives the stock back', function (Closure $change): void {
    $quote = cartStockQuote($this->product, 6, 6);
    cartStockSetQty($this->product, 10);
    $quote = cartStockReload($quote);
    expect(cartStockErrors($quote))->toContain(true)
        ->and($quote->getHasError())->toBeTrue();

    $change($quote, $quote->getAllVisibleItems()[0]);

    expect(array_unique(cartStockErrors($quote)))->toBe([false])
        ->and((bool) $quote->getHasError())->toBeFalse();
})->with([
    'lower quantity' => [static fn(Mage_Sales_Model_Quote $quote, Mage_Sales_Model_Quote_Item $item) => $item->setQty(4)],
    'removed line' => [static fn(Mage_Sales_Model_Quote $quote, Mage_Sales_Model_Quote_Item $item) => $quote->removeItem((int) $item->getId())],
]);

it('accepts new options for a line that takes the whole stock, and keeps its quantity when it refuses them', function (): void {
    $quote = cartStockReload(cartStockQuote($this->product, 12));
    $quote->updateItem((int) $quote->getAllVisibleItems()[0]->getId(), new Maho\DataObject(['qty' => 12]));

    expect($quote->getAllVisibleItems())->toHaveCount(1)
        ->and(cartStockErrors($quote))->toBe([false])
        ->and((float) $quote->getAllVisibleItems()[0]->getQty())->toBe(12.0);

    $quote = cartStockReload($quote->collectTotals()->save());
    $item = $quote->getAllVisibleItems()[0];
    expect(fn() => $quote->updateItem((int) $item->getId(), new Maho\DataObject(['qty' => 13])))
        ->toThrow(Mage_Core_Exception::class)
        ->and((float) $item->getQty())->toBe(12.0);
});

it('puts the backorder on the lines that come after the stock ran out', function (): void {
    $product = cartStockProduct(['backorders' => Mage_CatalogInventory_Model_Stock::BACKORDERS_YES_NOTIFY]);
    $quote = cartStockReload(cartStockQuote($product, 10, 5));
    [$first, $second] = $quote->getAllVisibleItems();

    expect([(int) $first->getBackorders(), (int) $second->getBackorders()])->toBe([0, 3])
        ->and($first->getMessage())->toBe('');

    $second->setQty(6);
    expect((int) $second->getBackorders())->toBe(4);
});

it('counts the variant of a configurable product with the lines of the variant itself', function (): void {
    $parent = null;
    $variant = null;
    foreach (Mage::getResourceModel('catalog/product_collection')->addWebsiteFilter(1)->addAttributeToFilter('status', 1)->addAttributeToFilter('type_id', 'configurable') as $candidate) {
        $parent = Mage::getModel('catalog/product')->setStoreId(1)->load($candidate->getId());
        $variant = array_find($parent->getTypeInstance(true)->getUsedProducts(null, $parent), static fn(Mage_Catalog_Model_Product $child): bool => $child->isSaleable());
        if ($variant) {
            break;
        }
    }
    $stock = Mage::getModel('cataloginventory/stock_item')->loadByProduct((int) $variant->getId());
    $oldStock = $stock->getData();
    $stock->setUseConfigBackorders(false)->setBackorders(0)->setQty(12)->setIsInStock(true)->save();

    try {
        $attributes = [];
        foreach ($parent->getTypeInstance(true)->getConfigurableAttributes($parent) as $attribute) {
            $attributes[$attribute->getAttributeId()] = $variant->getData($attribute->getProductAttribute()->getAttributeCode());
        }
        $quote = cartStockReload(cartStockQuote($variant, 6));
        $quote->addProduct($parent, new Maho\DataObject(['qty' => 6, 'super_attribute' => $attributes]));
        $quote->collectTotals()->save();
        $quote = cartStockReload($quote);
        expect(cartStockErrors($quote))->toBe([false, false]);

        $quote->getAllVisibleItems()[1]->setQty(7);
        expect(cartStockErrors($quote))->toBe([false, true])
            ->and($quote->getHasError())->toBeTrue()
            ->and(cartStockErrors(cartStockReload($quote->save())))->toBe([true, true]);

        // The check of the configurable line must not turn off the increments rule of the other line
        $stock->addData(['qty' => 100, 'use_config_enable_qty_inc' => 0, 'enable_qty_increments' => 1, 'use_config_qty_increments' => 0, 'qty_increments' => 2])->save();
        $quote = cartStockReload($quote);
        $quote->getAllVisibleItems()[0]->setQty(5);
        expect(cartStockErrors($quote))->toBe([true, false]);
    } finally {
        Mage::getModel('cataloginventory/stock_item')->load($stock->getId())->addData($oldStock)->save();
    }
});
