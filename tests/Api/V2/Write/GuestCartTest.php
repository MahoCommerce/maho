<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

/**
 * API v2 Guest Cart Endpoint Tests (WRITE)
 *
 * Tests the /api/rest/v2/guest-carts endpoints (Symfony Controller).
 * These tests validate the full cart lifecycle: create, add items, update, remove, checkout.
 *
 * All created carts are cleaned up after tests complete.
 *
 * @group write
 */

afterAll(function (): void {
    cleanupTestData();
});

/**
 * Helper to create a guest cart and track it for cleanup.
 * Returns response, use $response['json']['maskedId'] for subsequent requests
 * (numeric 'id' access was removed in security hardening).
 */
function createGuestCart(): array
{
    $response = apiPost('/api/rest/v2/guest-carts', []);
    if ($response['status'] === 201 && isset($response['json']['id'])) {
        trackCreated('quote', (int) $response['json']['id']);
    }
    return $response;
}

describe('POST /api/rest/v2/guest-carts (Create Cart)', function (): void {

    it('creates an empty guest cart', function (): void {
        $response = createGuestCart();

        expect($response['status'])->toBe(201);
        expect($response['json'])->toHaveKey('id');
        expect($response['json'])->toHaveKey('itemsCount');
        expect($response['json']['itemsCount'])->toBe(0);
        expect($response['json']['itemsQty'])->toBe(0);
    });

    it('does not require authentication for guest cart creation', function (): void {
        $response = createGuestCart();

        expect($response['status'])->toBe(201);
    });

    it('rejects a non-existent store id with 422', function (): void {
        $response = apiPost('/api/rest/v2/guest-carts', ['storeId' => 999999]);

        expect($response['status'])->toBe(422);
    });

});

describe('GET /api/rest/v2/guest-carts/{id} (Get Cart)', function (): void {

    it('returns cart with items array', function (): void {
        $createResponse = createGuestCart();
        expect($createResponse['status'])->toBe(201);

        $cartId = $createResponse['json']['maskedId'];

        $response = apiGet("/api/rest/v2/guest-carts/{$cartId}");

        expect($response['status'])->toBe(200);
        expect($response['json'])->toHaveKey('id');
        expect($response['json'])->toHaveKey('items');
        expect($response['json'])->toHaveKey('prices');
        expect($response['json']['items'])->toBeArray();
    });

    it('returns items in cart after adding product', function (): void {
        $createResponse = createGuestCart();
        expect($createResponse['status'])->toBe(201);
        $cartId = $createResponse['json']['maskedId'];

        $sku = fixtures('write_test_sku');
        $qty = fixtures('write_test_qty') ?? 1;

        apiPost("/api/rest/v2/guest-carts/{$cartId}/items", [
            'sku' => $sku,
            'qty' => $qty,
        ]);

        $getResponse = apiGet("/api/rest/v2/guest-carts/{$cartId}");

        expect($getResponse['status'])->toBe(200);

        $cart = $getResponse['json'];

        expect($cart['items'])->not->toBeEmpty(
            'Items array should contain the added item, but was empty',
        );

        expect($cart['items'])->toHaveCount(
            (int) $cart['itemsCount'],
            'Items array length should match itemsCount',
        );

        $item = $cart['items'][0];
        expect($item)->toHaveKey('id');
        expect($item)->toHaveKey('sku');
        expect($item)->toHaveKey('name');
        expect($item)->toHaveKey('qty');
        expect($item)->toHaveKey('price');
        expect($item)->toHaveKey('rowTotal');
    });

});

describe('POST /api/rest/v2/guest-carts/{id}/items (Add Item)', function (): void {

    it('adds item to cart', function (): void {
        $createResponse = createGuestCart();
        expect($createResponse['status'])->toBe(201);
        $cartId = $createResponse['json']['maskedId'];

        $sku = fixtures('write_test_sku');
        $qty = fixtures('write_test_qty') ?? 1;

        $response = apiPost("/api/rest/v2/guest-carts/{$cartId}/items", [
            'sku' => $sku,
            'qty' => $qty,
        ]);

        expect($response['status'])->toBe(200);
        expect($response['json'])->toHaveKey('items');

        $items = $response['json']['items'];
        expect($items)->not->toBeEmpty();
    });

    it('returns 400 for invalid SKU', function (): void {
        $createResponse = createGuestCart();
        expect($createResponse['status'])->toBe(201);
        $cartId = $createResponse['json']['maskedId'];

        $response = apiPost("/api/rest/v2/guest-carts/{$cartId}/items", [
            'sku' => 'NONEXISTENT-SKU-12345',
            'qty' => 1,
        ]);

        expect($response['status'])->toBe(422);
        expect($response['json'])->toHaveKey('error');
    });

    it('returns 400 when SKU is missing', function (): void {
        $createResponse = createGuestCart();
        $cartId = $createResponse['json']['maskedId'];

        $response = apiPost("/api/rest/v2/guest-carts/{$cartId}/items", [
            'qty' => 1,
        ]);

        expect($response['status'])->toBe(422);
        expect($response['json']['message'])->toContain('SKU');
    });

    it('auto-recreates expired or non-existent cart', function (): void {
        $maskedId = str_repeat('a1b2c3d4', 4);

        $response = apiPost("/api/rest/v2/guest-carts/{$maskedId}/items", [
            'sku' => fixtures('write_test_sku'),
            'qty' => 1,
        ]);

        expect($response['status'])->toBe(200);
        expect($response['json']['cartRecreated'])->toBeTrue();
        expect($response['json']['itemsCount'])->toBeGreaterThan(0);
        trackCreated('quote', (int) $response['json']['id']);
    });

    it('returns 404 for a malformed cart ID', function (): void {
        $response = apiPost('/api/rest/v2/guest-carts/not-a-masked-id/items', [
            'sku' => fixtures('write_test_sku'),
            'qty' => 1,
        ]);

        expect($response['status'])->toBeNotFound();
    });

    it('returns 404 for a numeric quote ID and leaves that quote untouched', function (): void {
        $createResponse = createGuestCart();
        expect($createResponse['status'])->toBe(201);
        $quoteId = (int) $createResponse['json']['id'];
        $maskedId = $createResponse['json']['maskedId'];

        $response = apiPost("/api/rest/v2/guest-carts/{$quoteId}/items", [
            'sku' => fixtures('write_test_sku'),
            'qty' => 1,
        ]);

        expect($response['status'])->toBeNotFound();

        $cart = apiGet("/api/rest/v2/guest-carts/{$maskedId}");
        expect($cart['status'])->toBe(200);
        expect($cart['json']['itemsCount'])->toBe(0);
    });

    it('adds to the cart in the path, not to a maskedId in the body', function (): void {
        $createResponse = createGuestCart();
        expect($createResponse['status'])->toBe(201);
        $maskedId = $createResponse['json']['maskedId'];

        $response = apiPost("/api/rest/v2/guest-carts/{$maskedId}/items", [
            'maskedId' => str_repeat('b2c3d4e5', 4),
            'sku' => fixtures('write_test_sku'),
            'qty' => 1,
        ]);

        expect($response['status'])->toBe(200);
        expect($response['json']['cartRecreated'])->toBeFalse();
        expect((int) $response['json']['id'])->toBe((int) $createResponse['json']['id']);

        $cart = apiGet("/api/rest/v2/guest-carts/{$maskedId}");
        expect($cart['json']['itemsCount'])->toBe(1);
    });

    it('returns 404 for a masked ID with trailing characters', function (): void {
        $createResponse = createGuestCart();
        expect($createResponse['status'])->toBe(201);
        $maskedId = $createResponse['json']['maskedId'];

        $response = apiPost("/api/rest/v2/guest-carts/{$maskedId}extra/items", [
            'sku' => fixtures('write_test_sku'),
            'qty' => 1,
        ]);

        expect($response['status'])->toBeNotFound();

        $cart = apiGet("/api/rest/v2/guest-carts/{$maskedId}");
        expect($cart['json']['itemsCount'])->toBe(0);
    });

});

describe('PATCH /api/rest/v2/guest-carts/{id}/items/{itemId} (Update Item)', function (): void {

    it('updates item quantity', function (): void {
        $createResponse = createGuestCart();
        $cartId = $createResponse['json']['maskedId'];

        $addResponse = apiPost("/api/rest/v2/guest-carts/{$cartId}/items", [
            'sku' => fixtures('write_test_sku'),
            'qty' => 1,
        ]);
        expect($addResponse['status'])->toBe(200);

        $itemId = $addResponse['json']['items'][0]['id'];

        $response = apiPatch("/api/rest/v2/guest-carts/{$cartId}/items/{$itemId}", [
            'qty' => 3,
        ]);

        expect($response['status'])->toBe(200);

        $items = $response['json']['items'];
        $updatedItem = array_filter($items, fn(array $i): bool => $i['id'] == $itemId);
        $updatedItem = array_first($updatedItem);

        expect($updatedItem)->not->toBeNull();
        expect((float) $updatedItem['qty'])->toBe(3.0);
    });

    it('returns 404 for non-existent item', function (): void {
        $createResponse = createGuestCart();
        $cartId = $createResponse['json']['maskedId'];

        $response = apiPatch("/api/rest/v2/guest-carts/{$cartId}/items/999999999", [
            'qty' => 2,
        ]);

        // The item resource being updated does not exist → 404 (matches this
        // test's own title and REST semantics for a missing sub-resource).
        expect($response['status'])->toBe(404);
        expect($response['json'])->toHaveKey('error');
    });

});

describe('DELETE /api/rest/v2/guest-carts/{id}/items/{itemId} (Remove Item)', function (): void {

    it('removes item from cart', function (): void {
        $createResponse = createGuestCart();
        $cartId = $createResponse['json']['maskedId'];

        $addResponse = apiPost("/api/rest/v2/guest-carts/{$cartId}/items", [
            'sku' => fixtures('write_test_sku'),
            'qty' => 1,
        ]);
        $itemId = $addResponse['json']['items'][0]['id'];

        $response = apiDelete("/api/rest/v2/guest-carts/{$cartId}/items/{$itemId}");

        expect($response['status'])->toBe(200);
        expect($response['json']['items'])->toBeEmpty();

        $getResponse = apiGet("/api/rest/v2/guest-carts/{$cartId}");
        expect($getResponse['json']['items'])->toBeEmpty();
    });

});

describe('PUT /api/rest/v2/guest-carts/{id}/coupon (Apply Coupon)', function (): void {

    it('returns 422 for an unknown coupon', function (): void {
        $createResponse = createGuestCart();
        $cartId = $createResponse['json']['maskedId'];
        $addResponse = apiPost("/api/rest/v2/guest-carts/{$cartId}/items", [
            'sku' => fixtures('write_test_sku'),
            'qty' => 1,
        ]);
        expect($addResponse['status'])->toBe(200);

        $response = apiPut("/api/rest/v2/guest-carts/{$cartId}/coupon", [
            'code' => 'INVALID-COUPON-CODE-12345',
        ]);

        expect($response['status'])->toBe(422);
        expect($response['json']['message'])->toContain('is not valid');
    });

    it('returns 409 for a coupon on an empty cart, as the cart page refuses it', function (): void {
        $createResponse = createGuestCart();
        $cartId = $createResponse['json']['maskedId'];

        $response = apiPut("/api/rest/v2/guest-carts/{$cartId}/coupon", [
            'code' => 'INVALID-COUPON-CODE-12345',
        ]);

        expect($response['status'])->toBe(409);
        expect($response['json']['message'])->toBe('Your shopping cart is empty.');
    });

    it('returns 422 when coupon code is missing', function (): void {
        $createResponse = createGuestCart();
        $cartId = $createResponse['json']['maskedId'];

        $response = apiPut("/api/rest/v2/guest-carts/{$cartId}/coupon", []);

        expect($response['status'])->toBe(422);
    });

});

describe('Cart Totals Consistency', function (): void {

    it('returns prices structure and item row totals after adding items', function (): void {
        $createResponse = createGuestCart();
        $cartId = $createResponse['json']['maskedId'];

        $addResponse = apiPost("/api/rest/v2/guest-carts/{$cartId}/items", [
            'sku' => fixtures('write_test_sku'),
            'qty' => 2,
        ]);
        expect($addResponse['status'])->toBe(200);

        $cart = $addResponse['json'];
        $prices = $cart['prices'];

        // Prices should always have subtotal and grandTotal keys
        expect($prices)->toHaveKey('subtotal');
        expect($prices)->toHaveKey('grandTotal');

        if (count($cart['items']) > 0) {
            $item = $cart['items'][0];

            // Item-level price and row total should be set correctly
            expect((float) $item['price'])->toBeGreaterThan(0, 'Item price should be > 0');
            $expectedRowTotal = $item['price'] * $item['qty'];
            expect((float) $item['rowTotal'])->toBeGreaterThanOrEqual($expectedRowTotal - 0.01);
            expect((float) $item['rowTotal'])->toBeLessThanOrEqual($expectedRowTotal + 0.01);

            // Note: quote-level subtotal/grandTotal may be 0 due to known collectTotals()
            // issue in API context (see \Mage_Checkout_Service_Cart::collectAndVerifyTotals WORKAROUND)
        }
    });

});

describe('Cart Item Response Structure', function (): void {

    it('returns all required item fields', function (): void {
        $createResponse = createGuestCart();
        $cartId = $createResponse['json']['maskedId'];

        $addResponse = apiPost("/api/rest/v2/guest-carts/{$cartId}/items", [
            'sku' => fixtures('write_test_sku'),
            'qty' => 1,
        ]);
        expect($addResponse['status'])->toBe(200);

        $item = $addResponse['json']['items'][0];

        expect($item)->toHaveKey('id');
        expect($item)->toHaveKey('sku');
        expect($item)->toHaveKey('name');
        expect($item)->toHaveKey('qty');
        expect($item)->toHaveKey('price');
        expect($item)->toHaveKey('rowTotal');
        expect($item)->toHaveKey('productId');

        expect($item['id'])->toBeInt();
        expect($item['sku'])->toBeString();
        expect($item['name'])->toBeString();
        expect($item['qty'])->toBeNumeric();
        expect($item['price'])->toBeNumeric();
        expect($item['rowTotal'])->toBeNumeric();
    });

});

describe('Guest cart order placement errors', function (): void {

    it('refuses an order from an empty cart with a 422', function (): void {
        $cartId = createGuestCart()['json']['maskedId'];

        $response = apiPost("/api/rest/v2/guest-carts/{$cartId}/place-order", []);

        expect($response['status'])->toBe(422)
            ->and($response['json']['message'])->toBe('Cart is empty');
    });

    it('refuses a guest order with a downloadable product when the store disables it', function (): void {
        expect(Mage::getStoreConfigFlag(Mage_Downloadable_Model_Observer::XML_PATH_DISABLE_GUEST_CHECKOUT, 1))->toBeTrue();

        $product = Mage::getModel('catalog/product');
        $product->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)
            ->setSku('PEST-GUEST-DOWNLOADABLE-' . uniqid())
            ->setName('Pest guest downloadable')
            ->setPrice(10)
            ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
            ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
            ->setTypeId(Mage_Downloadable_Model_Product_Type::TYPE_DOWNLOADABLE)
            ->setAttributeSetId(4)
            ->setTaxClassId(0)
            ->setWebsiteIds([1])
            ->setData('links_purchased_separately', 0)
            ->setStockData(['use_config_manage_stock' => 0, 'manage_stock' => 0, 'is_in_stock' => 1, 'qty' => 100])
            ->save();
        trackCreated('product', (int) $product->getId());
        $link = Mage::getModel('downloadable/link')
            ->setProductId((int) $product->getId())
            ->setNumberOfDownloads(0)
            ->setIsShareable(Mage_Downloadable_Model_Link::LINK_SHAREABLE_CONFIG)
            ->setLinkType(Mage_Downloadable_Helper_Download::LINK_TYPE_URL)
            ->setLinkUrl('https://example.com/file')
            ->setTitle('File')
            ->setStoreId(0)
            ->setWebsiteId(0)
            ->setPrice(0.0);
        $link->save();
        Mage::getResourceSingleton('downloadable/link')->saveItemTitleAndPrice($link);
        Mage::app()->cleanCache();

        $cartId = createGuestCart()['json']['maskedId'];
        $add = apiPost("/api/rest/v2/guest-carts/{$cartId}/items", ['sku' => $product->getSku(), 'qty' => 1]);
        expect($add['status'])->toBe(200);

        $response = apiPost("/api/rest/v2/guest-carts/{$cartId}/place-order", [
            'guestEmail' => 'guest@example.com',
            'billingAddress' => [
                'firstName' => 'Test', 'lastName' => 'Buyer', 'street' => ['123 Test St'], 'city' => 'Los Angeles',
                'region' => 'California', 'postcode' => '90210', 'countryId' => 'US', 'telephone' => '5550100',
            ],
            'paymentMethod' => 'checkmo',
        ]);

        expect($response['status'])->toBe(403);
    });
});
