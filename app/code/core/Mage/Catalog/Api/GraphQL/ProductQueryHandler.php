<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

namespace Mage\Catalog\Api\GraphQL;

use Mage\Catalog\Api\Category;
use Mage\Catalog\Api\CategoryProvider;
use Mage\Catalog\Api\Product;
use Mage\Catalog\Api\ProductProvider;
use Maho\ApiPlatform\Exception\ValidationException;
use Maho\ApiPlatform\Http\RequestInput;
use Maho\ApiPlatform\Security\AdminAcl;
use Maho\ApiPlatform\Service\StoreContext;

/**
 * Product Query Handler.
 *
 * Handles all product-related GraphQL operations for admin API.
 * Uses ProductProvider::toDto() for model-based mapping to ensure
 * events (api_product_dto_build) and extensions fire consistently.
 *
 * Each handler gets the variables of the query as the client sent them, so a value can be any JSON value. Each
 * shape names the variables that the handler reads through RequestInput, which refuses a wrong type with
 * BAD_USER_INPUT.
 *
 * @phpstan-import-type AdminContext from \Maho\ApiPlatform\Controller\AdminGraphQlController
 * The variables of a query for one product by ID. productId is the other name of id.
 * @phpstan-type ProductIdVariables array{id?: mixed, productId?: mixed, ...<array-key, mixed>}
 * The variables of a query for one product by SKU.
 * @phpstan-type SkuVariables array{sku?: mixed, ...<array-key, mixed>}
 * The variables of a query for one product by barcode.
 * @phpstan-type BarcodeVariables array{barcode?: mixed, ...<array-key, mixed>}
 * The variables of a product search. query is the other name of search, and limit is the other name of pageSize.
 * - categoryId: the category that the products must be in
 * @phpstan-type SearchVariables array{search?: mixed, query?: mixed, page?: mixed, pageSize?: mixed, limit?: mixed, categoryId?: mixed, ...<array-key, mixed>}
 * The variables of a query for the category tree.
 * - maxDepth: the number of levels below the parent category, 3 when not set
 * - includeInactive: true to also return the disabled categories
 * - parentId: the category whose children the tree holds, the root category of the store when not set
 * @phpstan-type CategoryTreeVariables array{maxDepth?: mixed, includeInactive?: mixed, parentId?: mixed, ...<array-key, mixed>}
 * One product, as a node of a GraphQL connection.
 * - __typename: the GraphQL type of the product
 * - stockStatus: IN_STOCK or OUT_OF_STOCK
 * @phpstan-type RelayProduct array{__typename: string, id: int|null, sku: string, name: string, type: string, currency: string, finalPrice: float, stockStatus: string, stockQty: int, images: list<array{url: string, label: string}>}
 * One category of the category tree.
 * - path: the IDs of the category and of its parents, separated by a slash
 * @phpstan-type CategoryRow array{id: int, name: string, parentId: int, level: int, position: int, isActive: bool, childrenCount: int, path: string|null, image: string|null}
 */
class ProductQueryHandler
{
    public function __construct(
        private ProductProvider $productProvider,
        private CategoryProvider $categoryProvider,
    ) {}

    /**
     * Handle getProduct query
     *
     * @param ProductIdVariables $variables
     * @return array{product: array<string, mixed>|null}
     */
    public function handleGetProduct(array $variables): array
    {
        AdminAcl::checkResource(Product::class);
        $id = RequestInput::of($variables)->int('id', 'productId');
        if (!$id) {
            throw ValidationException::requiredField('id');
        }
        $dto = $this->productProvider->assertBackendProductAccess(
            $this->productProvider->loadProductDto($id, false),
        );
        return ['product' => $dto ? $dto->toArray() : null];
    }

    /**
     * Handle getProductBySku query
     *
     * @param SkuVariables $variables
     * @return array{productBySku: array<string, mixed>|null}
     */
    public function handleGetProductBySku(array $variables): array
    {
        AdminAcl::checkResource(Product::class);
        $sku = RequestInput::of($variables)->string('sku');
        if (!$sku) {
            throw ValidationException::requiredField('sku');
        }
        $dto = $this->productProvider->assertBackendProductAccess(
            $this->productProvider->getProductBySku($sku, false),
        );
        return ['productBySku' => $dto ? $dto->toArray() : null];
    }

    /**
     * Handle getProductByBarcode query
     *
     * @param BarcodeVariables $variables
     * @return array{productByBarcode: array<string, mixed>|null}
     */
    public function handleGetProductByBarcode(array $variables): array
    {
        AdminAcl::checkResource(Product::class);
        $barcode = RequestInput::of($variables)->string('barcode');
        if (!$barcode) {
            throw ValidationException::requiredField('barcode');
        }
        $dto = $this->productProvider->assertBackendProductAccess(
            $this->productProvider->getProductByBarcode($barcode, false),
        );
        return ['productByBarcode' => $dto ? $dto->toArray() : null];
    }

    /**
     * Handle searchProducts query
     *
     * @param SearchVariables $variables
     * @param AdminContext $context
     * @return array{products: array{edges: list<array{node: RelayProduct}>, pageInfo: array{totalCount: int, currentPage: int, pageSize: int}}}
     */
    public function handleSearchProducts(array $variables, array $context): array
    {
        AdminAcl::checkResource(Product::class);
        // Honor the requested store like handleGetCategories does: prices and
        // name overrides are store-scoped.
        return StoreContext::withStore($context['store_id'], fn(): array => $this->searchProductsInCurrentScope($variables));
    }

    /**
     * @param SearchVariables $variables
     * @return array{products: array{edges: list<array{node: RelayProduct}>, pageInfo: array{totalCount: int, currentPage: int, pageSize: int}}}
     */
    private function searchProductsInCurrentScope(array $variables): array
    {
        $input = RequestInput::of($variables);
        $products = $this->productProvider->getCollection(['args' => array_filter([
            'search' => $input->string('search', 'query'),
            'page' => $input->int('page'),
            'pageSize' => $input->int('pageSize', 'limit'),
            'categoryId' => $input->int('categoryId'),
        ], static fn(string|int|null $value): bool => $value !== null)], withSubcategories: true);

        $edges = [];
        foreach ($products as $dto) {
            $edges[] = ['node' => $this->mapForRelay($dto)];
        }

        return ['products' => [
            'edges' => $edges,
            'pageInfo' => [
                'totalCount' => (int) $products->getTotalItems(),
                'currentPage' => (int) $products->getCurrentPage(),
                'pageSize' => (int) $products->getItemsPerPage(),
            ],
        ]];
    }

    /**
     * Handle getConfigurableProduct query
     *
     * @param SkuVariables $variables
     * @return array{getConfigurableProduct: array<string, mixed>|null}
     */
    public function handleGetConfigurableProduct(array $variables): array
    {
        AdminAcl::checkResource(Product::class);
        $sku = RequestInput::of($variables)->string('sku');
        if (!$sku) {
            throw ValidationException::requiredField('sku');
        }
        $dto = $this->productProvider->assertBackendProductAccess(
            $this->productProvider->getProductBySku($sku, false),
        );
        return ['getConfigurableProduct' => $dto ? $dto->toArray() : null];
    }

    /**
     * Map a product to relay-style format for paginated GraphQL responses.
     *
     * @return RelayProduct
     */
    public function mapForRelay(Product $dto): array
    {
        $typeName = $this->getProductTypeName($dto->type);

        return [
            '__typename' => $typeName,
            'id' => $dto->id,
            'sku' => $dto->sku,
            'name' => $dto->name,
            'type' => strtoupper($dto->type),
            'currency' => $dto->currency,
            'finalPrice' => $dto->finalPrice ?? $dto->price ?? 0.0,
            'stockStatus' => strtoupper(str_replace('-', '_', $dto->stockStatus)),
            'stockQty' => (int) ($dto->stockQty ?? 0),
            'images' => $dto->imageUrl ? [['url' => $dto->imageUrl, 'label' => $dto->name]] : [],
        ];
    }

    /**
     * Handle getCategories query
     *
     * @param CategoryTreeVariables $variables
     * @param AdminContext $context
     * @return array{categories: list<CategoryRow>}
     */
    public function handleGetCategories(array $variables, array $context): array
    {
        AdminAcl::checkResource(Category::class);
        // Store-scoped names, activity and image URLs
        $storeId = $context['store_id'];
        return StoreContext::withStore($storeId, fn(): array => $this->getCategoriesInCurrentScope($variables, $storeId));
    }

    /**
     * @param CategoryTreeVariables $variables
     * @return array{categories: list<CategoryRow>}
     */
    private function getCategoriesInCurrentScope(array $variables, int $storeId): array
    {
        $input = RequestInput::of($variables);
        $maxDepth = $input->int('maxDepth') ?? 3;
        $includeInactive = $input->bool('includeInactive') ?? false;
        // Get root category for the store if no parent specified
        $parentId = $input->int('parentId') ?? \Mage::app()->getStore($storeId)->getRootCategoryId();

        $categories = [];
        foreach ($this->categoryProvider->getDescendants($parentId, $maxDepth, $includeInactive) as $dto) {
            $categories[] = [
                'id' => (int) $dto->id,
                'name' => $dto->name,
                'parentId' => (int) $dto->parentId,
                'level' => $dto->level,
                'position' => (int) $dto->position,
                'isActive' => (bool) $dto->isActive,
                'childrenCount' => (int) $dto->childrenCount,
                'path' => $dto->path,
                'image' => $dto->image,
            ];
        }

        return ['categories' => $categories];
    }

    /**
     * Get GraphQL __typename for a product type
     */
    public function getProductTypeName(string $typeId): string
    {
        return match ($typeId) {
            \Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE => 'ConfigurableProduct',
            \Mage_Catalog_Model_Product_Type::TYPE_BUNDLE => 'BundleProduct',
            \Mage_Catalog_Model_Product_Type::TYPE_GROUPED => 'GroupedProduct',
            \Mage_Catalog_Model_Product_Type::TYPE_VIRTUAL => 'VirtualProduct',
            \Mage_Downloadable_Model_Product_Type::TYPE_DOWNLOADABLE => 'DownloadableProduct',
            'giftcard' => 'GiftCardProduct',
            default => 'SimpleProduct',
        };
    }

}
