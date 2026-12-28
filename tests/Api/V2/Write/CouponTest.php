<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

use Tests\Helpers\ApiV2Helper;

/**
 * API v2 Coupon Tests (WRITE)
 *
 * Covers coupon scoping (websiteIds / customerGroupIds), per-coupon
 * expirationDate and the rule-level knobs exposed by the Coupon resource.
 *
 * @group write
 */

afterAll(function (): void {
    cleanupTestData();
});

describe('Coupon scoping', function (): void {

    it('creates a coupon with explicit websiteIds and customerGroupIds that round-trip', function (): void {
        $token = adminToken();
        $code = 'PestScope' . substr(uniqid(), -6);

        $create = apiPost('/api/rest/v2/coupons', [
            'code' => $code,
            'discountType' => 'percent',
            'discountAmount' => 10,
            'websiteIds' => [1],
            'customerGroupIds' => [1],
        ], $token);

        expect($create['status'])->toBeSuccessful();
        $id = (int) $create['json']['id'];
        expect($id)->toBeGreaterThan(0);

        $get = apiGet("/api/rest/v2/coupons/{$id}", $token);
        expect($get['status'])->toBe(200);

        // Exactly the requested scope, not the historical all-groups/all-websites default.
        expect($get['json']['websiteIds'])->toBe([1]);
        expect($get['json']['customerGroupIds'])->toBe([1]);
        expect($get['json']['customerGroupIds'])->not->toContain(0);

        expect(apiDelete("/api/rest/v2/coupons/{$id}", $token)['status'])->toBeIn([200, 204]);
    });

    it('keeps the all-groups default when scoping fields are omitted', function (): void {
        $token = adminToken();
        $code = 'PestAll' . substr(uniqid(), -6);

        $create = apiPost('/api/rest/v2/coupons', [
            'code' => $code,
            'discountType' => 'fixed',
            'discountAmount' => 5,
        ], $token);

        expect($create['status'])->toBeSuccessful();
        $id = (int) $create['json']['id'];

        $get = apiGet("/api/rest/v2/coupons/{$id}", $token);
        expect($get['status'])->toBe(200);
        // NOT LOGGED IN (0) is only present under the all-groups default.
        expect($get['json']['customerGroupIds'])->toContain(0);
        expect($get['json']['customerGroupIds'])->toContain(1);

        expect(apiDelete("/api/rest/v2/coupons/{$id}", $token)['status'])->toBeIn([200, 204]);
    });

    it('rejects unknown website and customer group ids', function (): void {
        $token = adminToken();

        $badWebsite = apiPost('/api/rest/v2/coupons', [
            'code' => 'PestBadW' . substr(uniqid(), -6),
            'discountType' => 'percent',
            'discountAmount' => 10,
            'websiteIds' => [999999],
        ], $token);
        expect($badWebsite['status'])->toBeGreaterThanOrEqual(400);
        expect($badWebsite['status'])->toBeLessThan(500);

        $badGroup = apiPost('/api/rest/v2/coupons', [
            'code' => 'PestBadG' . substr(uniqid(), -6),
            'discountType' => 'percent',
            'discountAmount' => 10,
            'customerGroupIds' => [999999],
        ], $token);
        expect($badGroup['status'])->toBeGreaterThanOrEqual(400);
        expect($badGroup['status'])->toBeLessThan(500);
    });

});

describe('Coupon expiration date', function (): void {

    it('round-trips a per-coupon expirationDate and clears it with an empty string', function (): void {
        $token = adminToken();
        $code = 'PestExp' . substr(uniqid(), -6);

        $create = apiPost('/api/rest/v2/coupons', [
            'code' => $code,
            'discountType' => 'percent',
            'discountAmount' => 15,
            'expirationDate' => '2030-12-31',
        ], $token);

        expect($create['status'])->toBeSuccessful();
        $id = (int) $create['json']['id'];
        expect((string) $create['json']['expirationDate'])->toContain('2030-12-31');

        $get = apiGet("/api/rest/v2/coupons/{$id}", $token);
        expect($get['status'])->toBe(200);
        expect((string) $get['json']['expirationDate'])->toContain('2030-12-31');
        // Distinct from the rule-level toDate, which was never set.
        expect($get['json']['toDate'] ?? null)->toBeNull();

        $update = apiPatch("/api/rest/v2/coupons/{$id}", [
            'expirationDate' => '',
        ], $token);
        expect($update['status'])->toBe(200);
        expect($update['json']['expirationDate'] ?? null)->toBeNull();

        expect(apiDelete("/api/rest/v2/coupons/{$id}", $token)['status'])->toBeIn([200, 204]);
    });

    it('replaces a coupon with a PUT, as a POST of the same body creates it, and changes only the fields of a PATCH', function (): void {
        $token = adminToken();
        $code = 'PestPut' . substr(uniqid(), -6);
        $created = apiPost('/api/rest/v2/coupons', [
            'code' => $code, 'discountType' => 'fixed', 'discountAmount' => 5, 'description' => 'Old', 'isActive' => false, 'usageLimit' => 3,
            'usagePerCustomer' => 1, 'fromDate' => '2030-01-01', 'toDate' => '2030-12-31', 'minimumSubtotal' => 50, 'expirationDate' => '2030-12-31',
            'websiteIds' => [1], 'customerGroupIds' => [1], 'sortOrder' => 2, 'stopRulesProcessing' => true, 'discountQty' => 4,
        ], $token)['json'];
        $path = "/api/rest/v2/coupons/{$created['id']}";

        $patched = apiPatch($path, ['description' => 'New', 'usageLimit' => null, 'minimumSubtotal' => null], $token);
        $expected = ['description' => 'New', 'ruleName' => 'New'] + $created;
        unset($expected['usageLimit'], $expected['minimumSubtotal']);
        expect($patched['status'])->toBe(200)
            ->and($patched['json'])->toEqual($expected);

        $newCode = 'PestPost' . substr(uniqid(), -6);
        $new = apiPost('/api/rest/v2/coupons', ['code' => $newCode, 'discountType' => 'percent'], $token)['json'];
        $replaced = apiPut($path, ['code' => $code, 'discountType' => 'percent'], $token);
        expect($replaced['status'])->toBe(200)
            ->and($replaced['json'])->toEqual(['id' => $created['id'], 'ruleId' => $created['ruleId'], 'code' => $code, 'ruleName' => "Coupon: {$code}", 'createdAt' => $created['createdAt']] + $new);

        // The required fields are the ones of a POST
        $missing = apiPut($path, ['description' => 'x'], $token);
        expect($missing['status'])->toBe(422)
            ->and($missing['json']['details']['errors'])->toBe(apiPost('/api/rest/v2/coupons', ['description' => 'x'], $token)['json']['details']['errors']);

        expect(apiDelete($path, $token)['status'])->toBeIn([200, 204])
            ->and(apiDelete("/api/rest/v2/coupons/{$new['id']}", $token)['status'])->toBeIn([200, 204]);
    });

    it('keeps a custom expirationDate across updates that do not touch it', function (): void {
        $token = adminToken();
        $code = 'PestExpK' . substr(uniqid(), -6);

        $create = apiPost('/api/rest/v2/coupons', [
            'code' => $code,
            'discountType' => 'percent',
            'discountAmount' => 15,
            'expirationDate' => '2030-12-31',
        ], $token);
        expect($create['status'])->toBeSuccessful();
        $id = (int) $create['json']['id'];

        $update = apiPatch("/api/rest/v2/coupons/{$id}", [
            'discountAmount' => 20,
        ], $token);
        expect($update['status'])->toBe(200);
        expect((string) ($update['json']['expirationDate'] ?? ''))->toContain('2030-12-31');

        $get = apiGet("/api/rest/v2/coupons/{$id}", $token);
        expect((string) ($get['json']['expirationDate'] ?? ''))->toContain('2030-12-31');

        // The toDate of the rule is not copied to the coupon.
        $toDate = apiPatch("/api/rest/v2/coupons/{$id}", [
            'toDate' => '2031-06-30',
        ], $token);
        expect($toDate['status'])->toBe(200);
        expect((string) ($toDate['json']['expirationDate'] ?? ''))->toContain('2030-12-31');

        expect(apiDelete("/api/rest/v2/coupons/{$id}", $token)['status'])->toBeIn([200, 204]);
    });

});

describe('Coupon validation dates', function (): void {

    it('compares the rule dates with the store date, not the UTC date', function (): void {
        ApiV2Helper::ensureMahoBootstrapped();

        // Pick a time zone where the store date is not the UTC date at this hour
        $storeIsAhead = (int) gmdate('G') >= 11;
        $timezone = $storeIsAhead ? 'Pacific/Kiritimati' : 'Etc/GMT+12';
        $config = Mage::getModel('core/config');
        $original = (string) Mage::getStoreConfig(Mage_Core_Model_Locale::XML_PATH_DEFAULT_TIMEZONE, 0);
        $config->saveConfig(Mage_Core_Model_Locale::XML_PATH_DEFAULT_TIMEZONE, $timezone, 'default', 0);
        Mage::app()->getCache()->cleanType('config');

        try {
            $code = 'PestTz' . substr(uniqid(), -6);
            $create = apiPost('/api/rest/v2/coupons', [
                'code' => $code,
                'discountType' => 'percent',
                'discountAmount' => 10,
                $storeIsAhead ? 'toDate' : 'fromDate' => gmdate('Y-m-d'),
            ], adminToken());
            expect($create['status'])->toBeSuccessful();

            $validate = apiPost('/api/rest/v2/coupons/validate', ['code' => $code]);

            expect($validate['json']['isValid'] ?? null)->toBeFalse()
                ->and($validate['json']['validationMessage'] ?? null)
                ->toBe($storeIsAhead ? 'Coupon has expired' : 'Coupon is not yet active');
        } finally {
            $config->saveConfig(Mage_Core_Model_Locale::XML_PATH_DEFAULT_TIMEZONE, $original, 'default', 0);
            Mage::app()->getCache()->cleanType('config');
        }
    });

});

describe('Coupon rule-level knobs', function (): void {

    it('round-trips buy-X-get-Y quantities and processing flags', function (): void {
        $token = adminToken();
        $code = 'PestKnob' . substr(uniqid(), -6);

        $create = apiPost('/api/rest/v2/coupons', [
            'code' => $code,
            'discountType' => 'buy_x_get_y',
            'discountAmount' => 1,
            'discountQty' => 2,
            'discountStep' => 3,
            'sortOrder' => 5,
            'stopRulesProcessing' => true,
            'applyToShipping' => true,
            'simpleFreeShipping' => 1,
        ], $token);

        expect($create['status'])->toBeSuccessful();
        $id = (int) $create['json']['id'];

        $get = apiGet("/api/rest/v2/coupons/{$id}", $token);
        expect($get['status'])->toBe(200);
        expect((float) $get['json']['discountQty'])->toBe(2.0);
        expect($get['json']['discountStep'])->toBe(3);
        expect($get['json']['sortOrder'])->toBe(5);
        expect($get['json']['stopRulesProcessing'])->toBeTrue();
        expect($get['json']['applyToShipping'])->toBeTrue();
        expect($get['json']['simpleFreeShipping'])->toBe(1);

        // Read-only coupon metadata is exposed.
        expect($get['json'])->toHaveKey('isPrimary');
        expect($get['json'])->toHaveKey('createdAt');

        expect(apiDelete("/api/rest/v2/coupons/{$id}", $token)['status'])->toBeIn([200, 204]);
    });

});

describe('Coupon discount amount', function (): void {

    it('creates a free shipping coupon with no discount, as the admin does', function (): void {
        $token = adminToken();
        $code = 'PestFreeShip' . substr(uniqid(), -6);

        $create = apiPost('/api/rest/v2/coupons', [
            'code' => $code,
            'discountType' => 'fixed',
            'discountAmount' => 0,
            'simpleFreeShipping' => 1,
        ], $token);

        expect($create['status'])->toBeSuccessful();
        $id = (int) $create['json']['id'];
        expect((float) $create['json']['discountAmount'])->toBe(0.0);
        expect(apiGet("/api/rest/v2/coupons/{$id}", $token)['json']['simpleFreeShipping'])->toBe(1);

        expect(apiDelete("/api/rest/v2/coupons/{$id}", $token)['status'])->toBeIn([200, 204]);
    });

    it('refuses a negative amount and a percent above 100 with the messages of the admin', function (): void {
        $token = adminToken();

        $negative = apiPost('/api/rest/v2/coupons', ['code' => 'PestNeg' . substr(uniqid(), -6), 'discountType' => 'fixed', 'discountAmount' => -5], $token);
        $percent = apiPost('/api/rest/v2/coupons', ['code' => 'PestPct' . substr(uniqid(), -6), 'discountType' => 'percent', 'discountAmount' => 150], $token);

        expect($negative['status'])->toBe(422);
        expect($negative['json']['details']['errors'][0]['message'])->toBe('The discount amount must be 0 or more.');
        expect($percent['status'])->toBe(422);
        expect($percent['json']['details']['errors'][0]['message'])->toBe('The discount amount must not be more than 100 for a percent discount.');
    });

});

describe('Coupon code', function (): void {

    it('saves a code with a space and a dot, as the admin does', function (): void {
        $token = adminToken();
        $code = 'SUMMER 2026.' . substr(uniqid(), -6);

        $create = apiPost('/api/rest/v2/coupons', ['code' => $code, 'discountType' => 'percent', 'discountAmount' => 10], $token);
        expect($create['status'])->toBeSuccessful()
            ->and($create['json']['code'])->toBe($code);
        $id = (int) $create['json']['id'];

        $newCode = 'WINTER 2026.' . substr(uniqid(), -6);
        expect(apiPatch("/api/rest/v2/coupons/{$id}", ['code' => $newCode], $token)['status'])->toBe(200)
            ->and(apiGet("/api/rest/v2/coupons/{$id}", $token)['json']['code'])->toBe($newCode);

        expect(apiDelete("/api/rest/v2/coupons/{$id}", $token)['status'])->toBeIn([200, 204]);
    });

    it('saves a code of 255 characters and refuses a longer one, also for a generated coupon', function (): void {
        $token = adminToken();
        $message = 'The coupon code must have at most 255 characters.';
        $long = str_repeat('A', 256);

        $max = apiPost('/api/rest/v2/coupons', ['code' => str_repeat('B', 249) . substr(uniqid(), -6), 'discountType' => 'percent', 'discountAmount' => 10], $token);
        expect($max['status'])->toBeSuccessful()
            ->and(strlen($max['json']['code']))->toBe(255)
            ->and(apiDelete("/api/rest/v2/coupons/{$max['json']['id']}", $token)['status'])->toBeIn([200, 204]);

        $create = apiPost('/api/rest/v2/coupons', ['code' => $long, 'discountType' => 'percent', 'discountAmount' => 10], $token);
        expect($create['status'])->toBe(422)
            ->and(array_column($create['json']['details']['errors'], 'field'))->toBe(['code'])
            ->and(array_column($create['json']['details']['errors'], 'message'))->toBe([$message]);

        $rule = apiPost('/api/rest/v2/cart-price-rules', [
            'name' => 'Pest long code ' . substr(uniqid(), -6),
            'websiteIds' => [1],
            'customerGroupIds' => [1],
            'couponType' => 'auto',
        ], $token);
        $ruleId = (int) $rule['json']['id'];
        $coupon = apiPost("/api/rest/v2/cart-price-rules/{$ruleId}/coupons/generate", ['qty' => 1], $token)['json']['coupons'][0];

        $update = apiPatch("/api/rest/v2/coupons/{$coupon['id']}", ['code' => $long], $token);
        expect($update['status'])->toBe(422)
            ->and(array_column($update['json']['details']['errors'], 'field'))->toBe(['code'])
            ->and(array_column($update['json']['details']['errors'], 'message'))->toBe([$message])
            ->and(apiGet("/api/rest/v2/coupons/{$coupon['id']}", $token)['json']['code'])->toBe($coupon['code']);

        expect(apiDelete("/api/rest/v2/cart-price-rules/{$ruleId}", $token)['status'])->toBe(204);
    });

});

describe('Coupon minimum subtotal', function (): void {

    it('saves, changes and removes the minimum subtotal condition', function (): void {
        $token = adminToken();
        $code = 'PestMinimum' . substr(uniqid(), -6);

        $create = apiPost('/api/rest/v2/coupons', [
            'code' => $code,
            'discountType' => 'fixed',
            'discountAmount' => 5,
            'minimumSubtotal' => 50,
        ], $token);

        expect($create['status'])->toBeSuccessful();
        $id = (int) $create['json']['id'];
        expect(apiGet("/api/rest/v2/coupons/{$id}", $token)['json']['minimumSubtotal'])->toEqual(50);

        // The stored condition must not come back next to the new one.
        $update = apiPatch("/api/rest/v2/coupons/{$id}", ['minimumSubtotal' => 75], $token);
        expect($update['status'])->toBe(200);
        expect(apiGet("/api/rest/v2/coupons/{$id}", $token)['json']['minimumSubtotal'])->toEqual(75);

        $remove = apiPatch("/api/rest/v2/coupons/{$id}", ['minimumSubtotal' => 0], $token);
        expect($remove['status'])->toBe(200);
        expect(apiGet("/api/rest/v2/coupons/{$id}", $token)['json']['minimumSubtotal'] ?? null)->toBeNull();

        expect(apiDelete("/api/rest/v2/coupons/{$id}", $token)['status'])->toBeIn([200, 204]);
    });

});

function couponTestRuleId(int $couponId): int
{
    return (int) apiGet("/api/rest/v2/coupons/{$couponId}", adminToken())['json']['ruleId'];
}

describe('Coupon and cart price rule', function (): void {

    it('changes the minimum subtotal in place and keeps the other conditions', function (): void {
        $token = adminToken();
        $create = apiPost('/api/rest/v2/coupons', [
            'code' => 'PestRich' . substr(uniqid(), -6),
            'discountType' => 'fixed',
            'discountAmount' => 5,
            'minimumSubtotal' => 30,
        ], $token);
        expect($create['status'])->toBeSuccessful();
        $id = (int) $create['json']['id'];
        $ruleId = couponTestRuleId($id);

        $found = [
            'type' => 'salesrule/rule_condition_product_found', 'aggregator' => 'all', 'value' => true,
            'conditions' => [
                ['type' => 'salesrule/rule_condition_product', 'attribute' => 'quote_item_qty', 'operator' => '>=', 'value' => '2'],
            ],
        ];
        $subtotal = ['type' => 'salesrule/rule_condition_address', 'attribute' => 'base_subtotal', 'operator' => '>=', 'value' => '30'];
        $tree = apiPatch("/api/rest/v2/cart-price-rules/{$ruleId}", ['conditions' => [
            'type' => 'salesrule/rule_condition_combine', 'aggregator' => 'all', 'value' => true,
            'conditions' => [$found, $subtotal],
        ]], $token);
        expect($tree['status'])->toBe(200);

        $types = fn(): array => array_column(apiGet("/api/rest/v2/cart-price-rules/{$ruleId}", $token)['json']['conditions']['conditions'], 'value', 'type');

        expect(apiPatch("/api/rest/v2/coupons/{$id}", ['minimumSubtotal' => 75], $token)['status'])->toBe(200);
        $afterChange = apiGet("/api/rest/v2/cart-price-rules/{$ruleId}", $token)['json']['conditions']['conditions'];
        expect(array_column($afterChange, 'type'))->toBe(['salesrule/rule_condition_product_found', 'salesrule/rule_condition_address'])
            ->and($afterChange[1]['value'])->toBe('75')
            ->and(apiGet("/api/rest/v2/coupons/{$id}", $token)['json']['minimumSubtotal'])->toEqual(75);

        expect(apiPatch("/api/rest/v2/coupons/{$id}", ['minimumSubtotal' => 0], $token)['status'])->toBe(200)
            ->and(array_keys($types()))->toBe(['salesrule/rule_condition_product_found']);

        expect(apiPatch("/api/rest/v2/coupons/{$id}", ['minimumSubtotal' => 40], $token)['status'])->toBe(200)
            ->and(array_keys($types()))->toBe(['salesrule/rule_condition_product_found', 'salesrule/rule_condition_address']);

        // With ANY at the root, a minimum would no longer be a minimum
        expect(apiPatch("/api/rest/v2/cart-price-rules/{$ruleId}", ['conditions' => [
            'type' => 'salesrule/rule_condition_combine', 'aggregator' => 'any', 'value' => true,
            'conditions' => [$found],
        ]], $token)['status'])->toBe(200);
        $code = apiGet("/api/rest/v2/coupons/{$id}", $token)['json']['code'];
        expect(apiPatch("/api/rest/v2/coupons/{$id}", ['minimumSubtotal' => 60], $token)['status'])->toBe(409);

        // A refused request saves nothing, also not a new code in the same body
        expect(apiPatch("/api/rest/v2/coupons/{$id}", ['code' => 'PestRefused' . substr(uniqid(), -6), 'minimumSubtotal' => 30], $token)['status'])->toBe(409)
            ->and(apiGet("/api/rest/v2/coupons/{$id}", $token)['json']['code'])->toBe($code);

        expect(apiDelete("/api/rest/v2/coupons/{$id}", $token)['status'])->toBeIn([200, 204]);
    });

    it('deletes only a generated coupon and keeps its rule', function (): void {
        $token = adminToken();
        $rule = apiPost('/api/rest/v2/cart-price-rules', [
            'name' => 'Pest generated delete ' . substr(uniqid(), -6),
            'websiteIds' => [1],
            'customerGroupIds' => [1],
            'couponType' => 'auto',
        ], $token);
        expect($rule['status'])->toBe(201);
        $ruleId = (int) $rule['json']['id'];
        $coupons = apiPost("/api/rest/v2/cart-price-rules/{$ruleId}/coupons/generate", ['qty' => 2], $token)['json']['coupons'];

        expect(apiDelete("/api/rest/v2/coupons/{$coupons[0]['id']}", $token)['status'])->toBeIn([200, 204]);
        $after = apiGet("/api/rest/v2/cart-price-rules/{$ruleId}", $token);
        expect($after['status'])->toBe(200)
            ->and($after['json']['couponCount'])->toBe(1)
            ->and(apiGet("/api/rest/v2/coupons/{$coupons[1]['id']}", $token)['status'])->toBe(200);

        expect(apiDelete("/api/rest/v2/cart-price-rules/{$ruleId}", $token)['status'])->toBe(204);
    });

    it('deletes the rule with its primary coupon', function (): void {
        $token = adminToken();
        $create = apiPost('/api/rest/v2/coupons', [
            'code' => 'PestPrimary' . substr(uniqid(), -6),
            'discountType' => 'percent',
            'discountAmount' => 10,
        ], $token);
        $id = (int) $create['json']['id'];
        $ruleId = couponTestRuleId($id);

        expect(apiDelete("/api/rest/v2/coupons/{$id}", $token)['status'])->toBeIn([200, 204])
            ->and(apiGet("/api/rest/v2/cart-price-rules/{$ruleId}", $token)['status'])->toBe(404);
    });

    it('shows the rule of a coupon in the cart price rules', function (): void {
        $token = adminToken();
        $code = 'PestShared' . substr(uniqid(), -6);
        $create = apiPost('/api/rest/v2/coupons', [
            'code' => $code,
            'discountType' => 'percent',
            'discountAmount' => 15,
            'description' => 'Pest shared rule',
            'websiteIds' => [1],
            'customerGroupIds' => [1],
            'minimumSubtotal' => 20,
        ], $token);
        $id = (int) $create['json']['id'];
        $ruleId = couponTestRuleId($id);

        $rule = apiGet("/api/rest/v2/cart-price-rules/{$ruleId}", $token);
        expect($rule['status'])->toBe(200)
            ->and($rule['json']['couponType'])->toBe('specific')
            ->and($rule['json']['couponCode'])->toBe($code)
            ->and($rule['json']['primaryCouponId'])->toBe($id)
            ->and($rule['json']['simpleAction'])->toBe('by_percent')
            ->and((float) $rule['json']['discountAmount'])->toBe(15.0)
            ->and($rule['json']['conditions']['conditions'][0]['value'])->toBe('20');

        $list = apiGet('/api/rest/v2/cart-price-rules?code=' . $code, $token);
        expect(array_column($list['json']['member'] ?? [], 'id'))->toBe([$ruleId]);

        expect(apiDelete("/api/rest/v2/coupons/{$id}", $token)['status'])->toBeIn([200, 204]);
    });

});

describe('GraphQL coupon mutations', function (): void {

    $createCoupon = function (): int {
        $create = apiPost('/api/rest/v2/coupons', [
            'code' => 'PestGql' . substr(uniqid(), -6),
            'discountType' => 'percent',
            'discountAmount' => 10,
        ], adminToken());
        expect($create['status'])->toBeSuccessful();

        return (int) $create['json']['id'];
    };

    it('updates a coupon that the id names as a plain ID', function () use ($createCoupon): void {
        $id = $createCoupon();

        $response = gqlQuery(
            'mutation { updateCoupon(input: {id: ' . $id . ', discountAmount: 15}) { coupon { discountAmount } } }',
            [],
            adminToken(),
        );

        expect($response['json']['errors'] ?? [])->toBeEmpty()
            ->and($response['json']['data']['updateCoupon']['coupon']['discountAmount'] ?? null)->toEqual(15)
            ->and(apiGet("/api/rest/v2/coupons/{$id}", adminToken())['json']['discountAmount'])->toEqual(15);
    });

    it('updates a coupon that the id names as an IRI', function () use ($createCoupon): void {
        $id = $createCoupon();

        $response = gqlQuery(
            'mutation { updateCoupon(input: {id: "/api/rest/v2/coupons/' . $id . '", discountAmount: 20}) { coupon { discountAmount } } }',
            [],
            adminToken(),
        );

        expect($response['json']['errors'] ?? [])->toBeEmpty()
            ->and($response['json']['data']['updateCoupon']['coupon']['discountAmount'] ?? null)->toEqual(20);
    });

    it('deletes a coupon that the id names as an IRI', function () use ($createCoupon): void {
        $id = $createCoupon();

        $response = gqlQuery(
            'mutation { deleteCoupon(input: {id: "/api/rest/v2/coupons/' . $id . '"}) { coupon { id } } }',
            [],
            adminToken(),
        );

        expect($response['json']['errors'] ?? [])->toBeEmpty()
            ->and(apiGet("/api/rest/v2/coupons/{$id}", adminToken())['status'])->toBe(404);
    });

    it('deletes a coupon that the id names as a plain ID', function () use ($createCoupon): void {
        $id = $createCoupon();

        $response = gqlQuery(
            'mutation { deleteCoupon(input: {id: "' . $id . '"}) { coupon { id } } }',
            [],
            adminToken(),
        );

        expect($response['json']['errors'] ?? [])->toBeEmpty()
            ->and(apiGet("/api/rest/v2/coupons/{$id}", adminToken())['status'])->toBe(404);
    });

});
