<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The fulltext indexer writes the value of a searchable date attribute in the short date format of the store.
 */
it('formats the value of a date attribute for the search index', function (): void {
    $resource = Mage::getResourceSingleton('catalogsearch/fulltext');
    $method = new ReflectionMethod($resource, '_getStoreDate');
    $storeId = (int) Mage::app()->getDefaultStoreView()->getId();

    $formatter = new IntlDateFormatter(
        Mage::getStoreConfig(Mage_Core_Model_Locale::XML_PATH_DEFAULT_LOCALE, $storeId),
        IntlDateFormatter::SHORT,
        IntlDateFormatter::NONE,
        'UTC',
    );
    $expected = $formatter->format(new DateTimeImmutable('2026-03-15', new DateTimeZone('UTC')));

    expect($method->invoke($resource, $storeId, '2026-03-15 00:00:00'))->toBe($expected)
        ->and($method->invoke($resource, $storeId, null))->toBeNull()
        ->and($method->invoke($resource, $storeId, '0000-00-00 00:00:00'))->toBeNull();
});
