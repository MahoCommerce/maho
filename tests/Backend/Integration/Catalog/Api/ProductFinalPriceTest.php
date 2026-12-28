<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Mage\Catalog\Api\Product;
use Mage\Wishlist\Api\WishlistItem;

uses(Tests\MahoBackendTestCase::class);

/**
 * @param array<string, mixed> $data
 */
function priceFieldProduct(string $name, array $data): Mage_Catalog_Model_Product
{
    return Mage::getModel('catalog/product')
        ->addData($data)
        ->setStoreId(0)
        ->setSku('price-field-' . $name . '-' . uniqid())
        ->setName('Price Field ' . ucfirst($name))
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setAttributeSetId(4)
        ->setWebsiteIds([1])
        ->save();
}

function priceFieldDeleteProducts(Mage_Catalog_Model_Product ...$products): void
{
    Mage::register('isSecureArea', true, true);
    try {
        foreach ($products as $product) {
            $loaded = Mage::getModel('catalog/product')->setStoreId(0)->load($product->getId());
            if ($loaded->getId()) {
                $loaded->delete();
            }
        }
    } finally {
        Mage::unregister('isSecureArea');
    }
}

it('reports a final price of 0 for a simple product with a zero special price', function (): void {
    $product = priceFieldProduct('simple', ['price' => 10.0, 'special_price' => 0, 'type_id' => Mage_Catalog_Model_Product_Type::TYPE_SIMPLE]);
    try {
        $loaded = Mage::getModel('catalog/product')->setStoreId(1)->load($product->getId());
        $dto = Product::fromModel($loaded);
        $wishlistItem = Mage::getModel('wishlist/item')->setProduct($loaded);
        $wishlistDto = new WishlistItem();
        WishlistItem::afterLoad($wishlistDto, $wishlistItem);

        expect($dto->price)->toBe(10.0)
            ->and($dto->finalPrice)->toBe(0.0)
            ->and($wishlistDto->productPrice)->toBe(10.0)
            ->and($wishlistDto->productFinalPrice)->toBe(0.0);
    } finally {
        priceFieldDeleteProducts($product);
    }
});

it('keeps a null final price for a grouped product with no priced child', function (): void {
    $grouped = priceFieldProduct('grouped', ['type_id' => Mage_Catalog_Model_Product_Type::TYPE_GROUPED]);
    try {
        $loaded = Mage::getModel('catalog/product')->setStoreId(1)->load($grouped->getId());
        $dto = Product::fromModel($loaded);
        $wishlistItem = Mage::getModel('wishlist/item')->setProduct($loaded);
        $wishlistDto = new WishlistItem();
        WishlistItem::afterLoad($wishlistDto, $wishlistItem);

        expect($dto->price)->toBeNull()
            ->and($dto->finalPrice)->toBeNull()
            ->and($wishlistDto->productPrice)->toBeNull()
            ->and($wishlistDto->productFinalPrice)->toBeNull();
    } finally {
        priceFieldDeleteProducts($grouped);
    }
});
