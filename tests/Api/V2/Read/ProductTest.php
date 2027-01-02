<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

/**
 * API v2 Product Endpoint Tests
 *
 * Tests GET /api/rest/v2/products endpoints.
 * All tests are READ-ONLY (safe for synced database).
 *
 * @group read
 */

/** Id of a category by its url key path below the root of store 1, for example "women/tops-blouses". */
function apiCategoryId(string $path): int
{
    $parentId = Mage::app()->getStore(1)->getRootCategoryId();
    foreach (explode('/', $path) as $urlKey) {
        $parentId = (int) Mage::getResourceModel('catalog/category_collection')
            ->addAttributeToFilter('url_key', $urlKey)
            ->addFieldToFilter('parent_id', $parentId)
            ->getFirstItem()
            ->getId();
    }
    return $parentId;
}

describe('GET /api/rest/v2/products - Basic', function (): void {

    it('returns products in expected format', function (): void {
        $response = apiGet('/api/rest/v2/products?pageSize=5');

        expect($response['status'])->toBe(200);

        $items = getItems($response);

        expect($items)->toBeArray();
        expect($items)->not->toBeEmpty();

        $product = $items[0];
        expect($product)->toHaveKey('sku');
        expect($product)->toHaveKey('name');
        expect($product)->toHaveKey('price');
        expect($product)->toHaveKey('finalPrice');
        expect($product)->toHaveKey('stockStatus');
    });

    it('returns product images', function (): void {
        $response = apiGet('/api/rest/v2/products?pageSize=50');

        expect($response['status'])->toBe(200);

        $productWithImage = array_find(getItems($response), fn($p): bool => !empty($p['imageUrl']));

        expect($productWithImage)->not->toBeNull();
        expect($productWithImage['imageUrl'])->toContain('media/catalog/product');
    });

    it('respects pageSize parameter', function (): void {
        $response = apiGet('/api/rest/v2/products?pageSize=3');

        expect($response['status'])->toBe(200);

        $items = getItems($response);

        // Should return at most 3 items
        expect(count($items))->toBeLessThanOrEqual(3);
        // Should have items (unless DB is empty)
        expect(count($items))->toBeGreaterThan(0);
    });

});

describe('GET /api/rest/v2/products - Sorting by Name', function (): void {

    // The database performs the ORDER BY, and collations legitimately differ: SQLite compares
    // bytes (uppercase before lowercase), MySQL ignores case but keeps spacing ("A Tale" sorts
    // before "Alice"), and PostgreSQL's dictionary collation ignores spacing ("A Tale" sorts as
    // "ATale"). Every neighbouring pair must be in order under one of the three.
    $isNameSorted = function (array $names, bool $descending): bool {
        $dictionary = static fn(string $s): string => (string) preg_replace('/[^a-z0-9]/', '', strtolower($s));
        $comparators = [
            strcmp(...),
            strcasecmp(...),
            static fn(string $a, string $b): int => strcmp($dictionary($a), $dictionary($b)),
        ];
        for ($i = 1, $n = count($names); $i < $n; $i++) {
            [$a, $b] = $descending ? [$names[$i], $names[$i - 1]] : [$names[$i - 1], $names[$i]];
            $inOrder = array_any($comparators, fn(Closure $cmp): bool => $cmp($a, $b) <= 0);
            if (!$inOrder) {
                return false;
            }
        }
        return true;
    };

    it('sorts products by name ascending (A-Z)', function () use ($isNameSorted): void {
        $response = apiGet('/api/rest/v2/products?pageSize=10&sortBy=name&sortDir=asc');

        expect($response['status'])->toBe(200);

        $items = getItems($response);
        expect($items)->not->toBeEmpty();

        expect($isNameSorted(array_column($items, 'name'), false))->toBeTrue();
    });

    it('sorts products by name descending (Z-A)', function () use ($isNameSorted): void {
        $response = apiGet('/api/rest/v2/products?pageSize=10&sortBy=name&sortDir=desc');

        expect($response['status'])->toBe(200);

        $items = getItems($response);
        expect($items)->not->toBeEmpty();

        expect($isNameSorted(array_column($items, 'name'), true))->toBeTrue();
    });

});

describe('GET /api/rest/v2/products - Sorting by Price', function (): void {

    it('sorts products by price ascending (low to high)', function (): void {
        $response = apiGet('/api/rest/v2/products?pageSize=10&sortBy=price&sortDir=asc&priceMin=1');

        expect($response['status'])->toBe(200);

        $items = getItems($response);
        expect($items)->not->toBeEmpty();

        $prices = array_filter(
            array_map(fn(array $p): float => (float) ($p['finalPrice'] ?? $p['price'] ?? 0), $items),
            fn(float $p): bool => $p > 0,
        );
        $prices = array_values($prices);

        $sorted = $prices;
        sort($sorted);
        expect($prices)->toBe($sorted);
    });

    it('sorts products by price descending (high to low)', function (): void {
        $response = apiGet('/api/rest/v2/products?pageSize=10&sortBy=price&sortDir=desc');

        expect($response['status'])->toBe(200);

        $items = getItems($response);
        expect($items)->not->toBeEmpty();

        $prices = array_map(fn(array $p): float => (float) ($p['price'] ?? 0), $items);

        $sorted = $prices;
        rsort($sorted);
        expect($prices)->toBe($sorted);
    });

});

describe('GET /api/rest/v2/products - Category Filtering', function (): void {

    it('filters products by categoryId', function (): void {
        $sale = apiCategoryId('fashion/sale');
        $response = apiGet("/api/rest/v2/products?pageSize=10&categoryId={$sale}");

        expect($response['status'])->toBe(200);

        $items = getItems($response);
        expect($items)->not->toBeEmpty();

        foreach ($items as $product) {
            expect($product['categoryIds'])->toContain($sale);
        }
    });

    it('returns different products for different categories', function (): void {
        $saleResponse = apiGet('/api/rest/v2/products?pageSize=5&categoryId=' . apiCategoryId('fashion/accessories/eyewear'));
        $vipResponse = apiGet('/api/rest/v2/products?pageSize=5&categoryId=' . apiCategoryId('fashion/accessories/shoes'));

        expect($saleResponse['status'])->toBe(200);
        expect($vipResponse['status'])->toBe(200);

        $saleItems = getItems($saleResponse);
        $vipItems = getItems($vipResponse);

        expect($saleItems)->not->toBeEmpty();
        expect($vipItems)->not->toBeEmpty();

        // Product SKUs should be different between Sale and VIP
        $saleSkus = array_column($saleItems, 'sku');
        $vipSkus = array_column($vipItems, 'sku');

        expect(array_intersect($saleSkus, $vipSkus))->toBeEmpty();
    });

    it('returns products from parent category including subcategories', function (): void {
        // The API filter includes descendants, but products' categoryIds contain leaf IDs
        $women = apiCategoryId('fashion/women');
        $response = apiGet("/api/rest/v2/products?pageSize=5&categoryId={$women}");

        expect($response['status'])->toBe(200);

        $items = getItems($response);
        expect($items)->not->toBeEmpty();

        $womenSubcategoryIds = array_map(intval(...), Mage::getModel('catalog/category')->load($women)->getAllChildren(true));
        foreach ($items as $product) {
            $hasValidCategory = !empty(array_intersect($product['categoryIds'], $womenSubcategoryIds));
            expect($hasValidCategory)->toBeTrue(
                "Product {$product['name']} should belong to Women or its subcategories, has: " . implode(',', $product['categoryIds']),
            );
        }
    });

    it('can combine category filter with price filter', function (): void {
        $response = apiGet('/api/rest/v2/products?pageSize=10&categoryId=' . apiCategoryId('fashion/sale') . '&priceMin=1');

        expect($response['status'])->toBe(200);

        $items = getItems($response);
        expect($items)->not->toBeEmpty();

        // Check category filter is applied
        foreach ($items as $product) {
            expect($product['categoryIds'])->toContain(apiCategoryId('fashion/sale'));
        }

        // Check price filter is applied
        foreach ($items as $product) {
            expect((float) $product['price'])->toBeGreaterThanOrEqual(1);
        }
    });

});

describe('GET /api/rest/v2/products/{id}', function (): void {

    it('returns product with all expected fields', function (): void {
        $productId = fixtures('product_id');

        if (!$productId) {
            $this->markTestSkipped('No product_id configured in fixtures');
        }

        $response = apiGet("/api/rest/v2/products/{$productId}");

        expect($response['status'])->toBe(200);

        $product = $response['json'];
        expect($product)->toHaveKey('id');
        expect($product)->toHaveKey('sku');
        expect($product)->toHaveKey('name');
        expect($product)->toHaveKey('price');
        expect($product)->toHaveKey('finalPrice');
        expect($product)->toHaveKey('stockStatus');
        expect($product)->toHaveKey('categoryIds');
    });

    it('returns 404 for non-existent product', function (): void {
        $invalidId = fixtures('invalid_product_id');

        $response = apiGet("/api/rest/v2/products/{$invalidId}");

        expect($response['status'])->toBeNotFound();
    });

});

describe('GET /api/rest/v2/products - Price Filtering', function (): void {

    it('filters products by minimum price', function (): void {
        $minPrice = 100;
        $response = apiGet("/api/rest/v2/products?pageSize=10&priceMin={$minPrice}");

        expect($response['status'])->toBe(200);

        $items = getItems($response);
        expect($items)->not->toBeEmpty();

        foreach ($items as $product) {
            expect((float) $product['price'])->toBeGreaterThanOrEqual($minPrice);
        }
    });

    it('filters products by maximum price', function (): void {
        $maxPrice = 50;
        $response = apiGet("/api/rest/v2/products?pageSize=10&priceMax={$maxPrice}");

        expect($response['status'])->toBe(200);

        $items = getItems($response);
        expect($items)->not->toBeEmpty();

        foreach ($items as $product) {
            expect((float) ($product['finalPrice'] ?? $product['price']))->toBeLessThanOrEqual($maxPrice);
        }
    });

    it('filters products by price range', function (): void {
        $minPrice = 50;
        $maxPrice = 100;
        $response = apiGet("/api/rest/v2/products?pageSize=10&priceMin={$minPrice}&priceMax={$maxPrice}");

        expect($response['status'])->toBe(200);

        $items = getItems($response);
        expect($items)->not->toBeEmpty();

        foreach ($items as $product) {
            $price = (float) $product['price'];
            expect($price)->toBeGreaterThanOrEqual($minPrice);
            expect($price)->toBeLessThanOrEqual($maxPrice);
        }
    });

    it('gives the total and the link to the next page in the headers of a plain JSON list', function (): void {
        $response = apiGet('/api/rest/v2/products?itemsPerPage=1&sortBy=name', null, ['Accept' => 'application/json']);

        expect($response['json'])->toHaveCount(1)
            ->and((int) apiHeader($response, 'X-Total-Count'))->toBeGreaterThan(1)
            ->and(implode(', ', Tests\Helpers\ApiV2Helper::headersByName($response['headers'])['link']))->toMatch('#products\?page=2&itemsPerPage=1&sortBy=name>; rel="next"#');
    });

    it('rejects a filter with a wrong name', function (): void {
        $response = apiGet('/api/rest/v2/products?categoryIdd=3');

        expect($response['status'])->toBe(400)
            ->and($response['json']['message'])->toContain('categoryIdd');
    });

    it('rejects a sortBy field that is not allowlisted', function (): void {
        $response = apiGet('/api/rest/v2/products?sortBy=' . urlencode('(SELECT 1)'));
        expect($response['status'])->toBe(400);
    });

});

describe('GET /api/rest/v2/products - SKU lookup', function (): void {

    it('returns only the product with the SKU to a guest', function (): void {
        $sku = getItems(apiGet('/api/rest/v2/products?pageSize=1'))[0]['sku'];

        $response = apiGet('/api/rest/v2/products?sku=' . rawurlencode($sku));

        expect($response['status'])->toBe(200)
            ->and($response['json']['totalItems'])->toBe(1)
            ->and(array_column(getItems($response), 'sku'))->toBe([$sku]);
    });

    it('returns an empty list to a guest when no product has the value', function (string $filter): void {
        $response = apiGet("/api/rest/v2/products?{$filter}=pest-no-such-product");

        expect($response['status'])->toBe(200)
            ->and($response['json']['totalItems'])->toBe(0)
            ->and(getItems($response))->toBe([]);
    })->with(['sku', 'barcode']);
});
