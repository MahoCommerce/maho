<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Mage\Checkout\Api\CartMapper;
use Mage\Checkout\Api\GraphQL\CartMutationHandler;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;

uses(Tests\MahoBackendTestCase::class);

it('refuses a cart variable of the wrong type', function (string $method, array $variables, string $field): void {
    $handler = new CartMutationHandler(new CartMapper());

    expect(fn(): array => $handler->{$method}(['cartId' => 1] + $variables))
        ->toThrow(NotNormalizableValueException::class, "\"{$field}\"");
})->with([
    'an item id that starts with a number' => ['handleRemoveItem', ['itemId' => '5x'], 'itemId'],
    'a qty that starts with a number' => ['handleUpdateQty', ['itemId' => 5, 'qty' => '3abc'], 'qty'],
    'a gift card amount that is a word' => ['handleApplyGiftCard', ['code' => 'X', 'amount' => 'abc'], 'amount'],
]);

it('adds a product with a required option', function (): void {
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    $adapter->beginTransaction();
    try {
        // A product that is visible on its own, as the variant of a configurable product takes no custom option
        $products = Mage::getResourceModel('catalog/product_collection')
            ->addWebsiteFilter([1])
            ->addAttributeToFilter('type_id', 'simple')
            ->addAttributeToFilter('status', Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
            ->addAttributeToFilter('visibility', Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
            ->addAttributeToSort('entity_id', 'ASC')
            ->setPageSize(1);
        Mage::getSingleton('cataloginventory/stock')->addInStockFilterToCollection($products);
        $product = $products->getFirstItem();
        $option = Mage::getModel('catalog/product_option')->setProduct($product)->addData([
            'product_id' => (int) $product->getId(),
            'store_id' => 0,
            'type' => 'field',
            'is_require' => 1,
            'title' => 'Engraving',
            'price' => 0,
            'price_type' => 'fixed',
        ])->save();
        $adapter->update(
            Mage::getSingleton('core/resource')->getTableName('catalog/product'),
            ['has_options' => 1, 'required_options' => 1],
            ['entity_id = ?' => (int) $product->getId()],
        );
        $quote = Mage::getModel('sales/quote')->setStoreId(1)->save();

        $cart = new CartMutationHandler(new CartMapper())->handleAddToCart(['cartId' => (int) $quote->getId(), 'input' => [
            'sku' => $product->getSku(),
            'qty' => 1,
            'options' => [(int) $option->getId() => 'Hello'],
        ]])['addToCart'];

        expect($cart['items'][0]['options'])->toBe([['label' => 'Engraving', 'value' => 'Hello']]);
    } finally {
        $adapter->rollBack();
    }
});
