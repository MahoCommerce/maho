<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Wishlist
 */

declare(strict_types=1);

namespace Mage\Wishlist\Api;

use ApiPlatform\Metadata\ApiProperty;
use Maho\Config\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\GraphQl\Mutation;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use Maho\ApiPlatform\CrudResource;

#[ApiResource(
    mahoId: 'wishlists',
    mahoSection: 'Customers',
    mahoOperations: ['read' => 'View', 'write' => 'Add/Remove'],
    mahoCustomerScoped: true,
    shortName: 'WishlistItem',
    description: 'View wishlist, add/remove items, move to cart',
    operations: [
        new GetCollection(
            uriTemplate: '/customers/me/wishlist',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('wishlists/read')",
            description: 'Get current customer wishlist items',
        ),
        new Post(
            uriTemplate: '/customers/me/wishlist',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('wishlists/write')",
            description: 'Add product to wishlist',
        ),
        new Delete(
            uriTemplate: '/customers/me/wishlist/{id}',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('wishlists/write')",
            description: 'Remove item from wishlist',
        ),
        new Post(
            uriTemplate: '/customers/me/wishlist/{id}/move-to-cart',
            name: 'move_to_cart',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('wishlists/write')",
            description: 'Move wishlist item to cart',
        ),
        new Post(
            uriTemplate: '/customers/me/wishlist/sync',
            name: 'sync_wishlist',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('wishlists/write')",
            description: 'Sync guest wishlist (localStorage) with customer wishlist',
        ),
        new Post(
            uriTemplate: '/customers/me/wishlist/share',
            name: 'share_wishlist',
            security: "is_granted('ROLE_CUSTOMER')",
            description: 'Send the wishlist by email. Body: emails (1 to 5 addresses), message (optional), captchaToken (when the store uses a CAPTCHA)',
        ),
    ],
    security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('wishlists/read')",
    graphQlOperations: [
        // Row-level denial is converted to a null result by OwnershipDenialProvider.
        new Query(name: 'item_query', description: 'Get a wishlist item by ID', security: "has_backend_access('wishlists') or is_owner(object, 'customerId')"),
        new QueryCollection(name: 'collection_query', description: 'Get wishlist items', security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('wishlists/read')"),
        new QueryCollection(
            name: 'my',
            description: 'Get current customer wishlist items',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('wishlists/read')",
        ),
        new Mutation(
            name: 'add',
            description: 'Add product to wishlist',
            args: [
                'productId' => ['type' => 'Int!', 'description' => 'Product ID to add'],
                'qty' => ['type' => 'Int', 'description' => 'Quantity (default 1)'],
                'description' => ['type' => 'String', 'description' => 'Optional note'],
            ],
            security: "is_granted('ROLE_CUSTOMER') or is_granted('wishlists/write')",
        ),
        new Mutation(
            name: 'remove',
            description: 'Remove item from wishlist',
            args: [
                'itemId' => ['type' => 'Int!', 'description' => 'Wishlist item ID'],
            ],
            security: "is_granted('ROLE_CUSTOMER') or is_granted('wishlists/write')",
        ),
        new Mutation(
            name: 'moveToCart',
            description: 'Move wishlist item to cart',
            args: [
                'itemId' => ['type' => 'Int!', 'description' => 'Wishlist item ID'],
                'qty' => ['type' => 'Int', 'description' => 'Quantity to add to cart'],
            ],
            security: "is_granted('ROLE_CUSTOMER') or is_granted('wishlists/write')",
        ),
        new Mutation(
            name: 'sync',
            description: 'Sync guest wishlist with customer account',
            args: [
                'productIds' => ['type' => '[Int!]!', 'description' => 'Product IDs from localStorage'],
            ],
            security: "is_granted('ROLE_CUSTOMER') or is_granted('wishlists/write')",
        ),
        new Mutation(
            name: 'share',
            description: 'Send the wishlist by email',
            args: [
                'emails' => ['type' => '[String!]!', 'description' => '1 to 5 email addresses'],
                'message' => ['type' => 'String', 'description' => 'Message of the customer for the email'],
                'captchaToken' => ['type' => 'String', 'description' => 'CAPTCHA token from the client-side widget, when the store uses a CAPTCHA'],
            ],
            security: "is_granted('ROLE_CUSTOMER')",
        ),
    ],
    provider: WishlistProvider::class,
    processor: WishlistProcessor::class,
)]
class WishlistItem extends CrudResource
{
    public const string MODEL = 'wishlist/item';

    #[ApiProperty(writable: false, identifier: true)]
    public ?int $id = null;

    // Owner of the parent wishlist, set by WishlistProvider from the wishlist it
    // already holds (wishlist_item has no customer_id column). Never serialized;
    // exists for the is_owner(object, 'customerId') security expression.
    #[ApiProperty(readable: false, writable: false)]
    public ?int $customerId = null;

    public ?int $productId = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $productName = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $productSku = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?float $productPrice = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?float $productFinalPrice = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $productImageUrl = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $productUrl = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $productType = null;

    public int $qty = 1;

    public ?string $description = null;

    #[ApiProperty(writable: false)]
    public ?string $addedAt = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public bool $inStock = true;

    public static function afterLoad(self $dto, object $model): void
    {
        $product = $model->getProduct();
        if (!$product || !$product->getId()) {
            return;
        }

        $dto->productName = $product->getName();
        $dto->productSku = $product->getSku();
        // Mirrors the products API: productPrice = base price (null when the type carries
        // no own price, e.g. configurable parents), productFinalPrice = effective price
        // after catalog rules and specials (null when the type yields none).
        $dto->productPrice = $product->getData('price') !== null ? (float) $product->getPrice() : null;
        try {
            $finalPrice = $product->getFinalPrice();
            $dto->productFinalPrice = $finalPrice === null || ($finalPrice === 0.0 && $dto->productPrice === null)
                ? null
                : (float) $finalPrice;
        } catch (\Throwable) {
            $dto->productFinalPrice = $dto->productPrice;
        }
        $dto->productImageUrl = self::getProductImageUrl($product);
        $dto->productUrl = '/' . ($product->getUrlKey() ?: $product->formatUrlKey($product->getName()));
        $dto->productType = $product->getTypeId();
        $dto->inStock = (bool) $product->isInStock();
    }

    public static function getProductImageUrl(\Mage_Catalog_Model_Product $product): string
    {
        try {
            return (string) \Mage::helper('catalog/image')
                ->init($product, 'image')
                ->resize(300);
        } catch (\Exception) {
            return '';
        }
    }
}
