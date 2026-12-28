<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

/**
 * API v2: the admin activity log holds the ID of a deleted record.
 *
 * @group write
 */

beforeEach(function (): void {
    if (!Mage::helper('adminactivitylog')->isEnabled()) {
        $this->markTestSkipped('The admin activity log is off');
    }
});

afterAll(function (): void {
    cleanupTestData();
});

/**
 * Create a record with POST and return its ID.
 */
function logDeleteCreate(string $path, array $body): int
{
    $response = apiPost("/api/rest/v2/{$path}", $body, adminToken());
    expect($response['status'])->toBe(201);
    return (int) $response['json']['id'];
}

/**
 * Create a record that the tested record needs. The cleanup after the tests deletes it.
 */
function logDeleteTrack(string $type, string $path, array $body): int
{
    $id = logDeleteCreate($path, $body);
    trackCreated($type, $id);
    return $id;
}

/**
 * Delete the record and expect one log entry of $entityType with the ID of the record.
 */
function logDeleteExpectEntry(string $entityType, string $path, int $id): void
{
    $entries = fn(int $entityId): int => Mage::getResourceModel('adminactivitylog/activity_collection')
        ->addFieldToFilter('entity_type', $entityType)
        ->addFieldToFilter('action_type', 'delete')
        ->addFieldToFilter('entity_id', $entityId)
        ->getSize();
    $withoutId = $entries(0);

    expect(apiDelete("/api/rest/v2/{$path}/{$id}", adminToken())['status'])->toBeSuccessful()
        ->and($entries($id))->toBe(1)
        ->and($entries(0))->toBe($withoutId);
}

it('writes the ID of a deleted record to the admin activity log', function (string $entityType, string $path, Closure $body): void {
    logDeleteExpectEntry($entityType, $path, logDeleteCreate($path, $body('Pest ' . substr(uniqid(), -8))));
})->with([
    'design change' => ['design_change', 'design-changes', fn(string $name): array => ['storeId' => 1, 'design' => 'base/default', 'dateFrom' => '2093-01-01', 'dateTo' => '2093-01-31']],
    'email template' => ['email_template', 'email-templates', fn(string $name): array => ['templateCode' => $name, 'templateSubject' => 'x', 'templateText' => 'x']],
    'URL rewrite' => ['url_rewrite', 'url-rewrites', fn(string $name): array => ['storeId' => 1, 'requestPath' => md5($name), 'idPath' => md5($name), 'targetPath' => 'cms/index/index']],
    'tax class' => ['tax_class', 'tax-classes', fn(string $name): array => ['className' => $name, 'classType' => 'PRODUCT']],
    'tax rate' => ['tax_rate', 'tax-rates', fn(string $name): array => ['code' => $name, 'taxCountryId' => 'US', 'taxPostcode' => '*', 'rate' => 5]],
    'tax rule' => ['tax_rule', 'tax-rules', fn(string $name): array => [
        'code' => $name,
        'priority' => 99,
        'customerTaxClassIds' => [logDeleteTrack('tax_class', 'tax-classes', ['className' => "{$name} C", 'classType' => 'CUSTOMER'])],
        'productTaxClassIds' => [logDeleteTrack('tax_class', 'tax-classes', ['className' => "{$name} P", 'classType' => 'PRODUCT'])],
        'taxRateIds' => [logDeleteTrack('tax_rate', 'tax-rates', ['code' => $name, 'taxCountryId' => 'US', 'taxPostcode' => '*', 'rate' => 5])],
    ]],
    'customer group' => ['customer_group', 'customer-groups', fn(string $name): array => ['code' => $name, 'taxClassId' => logDeleteTrack('tax_class', 'tax-classes', ['className' => $name, 'classType' => 'CUSTOMER'])]],
    'catalog price rule' => ['catalog_price_rule', 'catalog-price-rules', fn(string $name): array => ['name' => $name, 'websiteIds' => [1], 'customerGroupIds' => [0]]],
    'cart price rule' => ['cart_price_rule', 'cart-price-rules', fn(string $name): array => ['name' => $name, 'websiteIds' => [1], 'customerGroupIds' => [0]]],
    'customer segment' => ['customer_segment', 'customer-segments', fn(string $name): array => ['name' => $name, 'websiteIds' => [1]]],
    'scheduled task' => ['scheduled_task', 'scheduled-tasks', fn(string $name): array => ['title' => $name, 'instruction' => 'Report the number of orders', 'cronExpr' => '0 8 * * *', 'isActive' => false]],
]);

it('writes the ID of a deleted coupon to the admin activity log', function (): void {
    $ruleId = logDeleteCreate('cart-price-rules', ['name' => 'Pest coupon log', 'websiteIds' => [1], 'customerGroupIds' => [0], 'couponType' => 'auto']);
    $coupons = apiPost("/api/rest/v2/cart-price-rules/{$ruleId}/coupons/generate", ['qty' => 1], adminToken())['json']['coupons'];
    try {
        logDeleteExpectEntry('coupon', "cart-price-rules/{$ruleId}/coupons", (int) $coupons[0]['id']);
    } finally {
        apiDelete("/api/rest/v2/cart-price-rules/{$ruleId}", adminToken());
    }
});
