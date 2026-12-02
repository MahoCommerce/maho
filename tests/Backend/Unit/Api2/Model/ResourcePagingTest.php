<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

/**
 * The page and limit of a REST collection come from the query string. A value that is not a whole number, or a
 * limit of 0, answers the paging error with 400, not a TypeError with 500 or a collection with no limit.
 */
it('checks the page and the limit of a collection request', function (mixed $page, mixed $limit, ?string $expected) {
    $get = $_GET;
    $_GET = array_filter(['page' => $page, 'limit' => $limit], fn($value) => $value !== null);
    $resource = new class extends Mage_Api2_Model_Resource {};
    $resource->setRequest(new Mage_Api2_Model_Request(SymfonyRequest::create('/api/rest/stores')));
    $collection = Mage::getResourceModel('core/store_collection');

    $error = null;
    $code = null;
    try {
        new ReflectionMethod(Mage_Api2_Model_Resource::class, '_applyCollectionModifiers')->invoke($resource, $collection);
    } catch (Mage_Api2_Exception $e) {
        $error = $e->getMessage();
        $code = $e->getCode();
    } finally {
        $_GET = $get;
    }

    expect($error)->toBe($expected)
        ->and($code)->toBe($expected === null ? null : Mage_Api2_Model_Server::HTTP_BAD_REQUEST);
})->with([
    'no page and no limit' => [null, null, null],
    'page and limit' => ['2', '5', null],
    'empty limit' => ['1', '', null],
    'page 0' => ['0', null, null],
    'negative page' => ['-1', null, Mage_Api2_Model_Resource::RESOURCE_COLLECTION_PAGING_ERROR],
    'page that is not a number' => ['abc', null, Mage_Api2_Model_Resource::RESOURCE_COLLECTION_PAGING_ERROR],
    'empty page' => ['', null, Mage_Api2_Model_Resource::RESOURCE_COLLECTION_PAGING_ERROR],
    'page that is an array' => [['1'], null, Mage_Api2_Model_Resource::RESOURCE_COLLECTION_PAGING_ERROR],
    'negative limit' => [null, '-5', Mage_Api2_Model_Resource::RESOURCE_COLLECTION_PAGING_LIMIT_ERROR],
    'limit over the maximum' => [null, '101', Mage_Api2_Model_Resource::RESOURCE_COLLECTION_PAGING_LIMIT_ERROR],
    'limit that is not a number' => [null, 'abc', Mage_Api2_Model_Resource::RESOURCE_COLLECTION_PAGING_LIMIT_ERROR],
    'page with a fraction' => ['1.5', null, Mage_Api2_Model_Resource::RESOURCE_COLLECTION_PAGING_ERROR],
    'page with an exponent' => ['1e1', null, Mage_Api2_Model_Resource::RESOURCE_COLLECTION_PAGING_ERROR],
    'zero limit' => ['1', '0', Mage_Api2_Model_Resource::RESOURCE_COLLECTION_PAGING_LIMIT_ERROR],
    'limit with a fraction' => [null, '10.5', Mage_Api2_Model_Resource::RESOURCE_COLLECTION_PAGING_LIMIT_ERROR],
    'limit that is an array' => [null, ['5'], Mage_Api2_Model_Resource::RESOURCE_COLLECTION_PAGING_LIMIT_ERROR],
]);
