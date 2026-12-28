<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\Browser\MahoServer;
use Tests\MahoBrowserTestCase;

uses(MahoBrowserTestCase::class)->group('browser');

/**
 * RegionUpdater fills the region dropdown again for each country. Its first option must stay
 * the translated one that the template renders.
 */

const REGION_PLACEHOLDER_SOURCE = 'Please select region, state or province';
const REGION_PLACEHOLDER_TRANSLATION = 'Chọn tỉnh hoặc bang';

beforeEach(function (): void {
    Mage::getSingleton('core/resource')->getConnection('core_write')->insertOnDuplicate(
        Mage::getSingleton('core/resource')->getTableName('core/translate'),
        ['string' => REGION_PLACEHOLDER_SOURCE, 'store_id' => 0, 'locale' => 'en_US', 'translate' => REGION_PLACEHOLDER_TRANSLATION],
    );
    Mage::app()->cleanCache();
});

afterEach(function (): void {
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    $adapter->delete(
        Mage::getSingleton('core/resource')->getTableName('core/translate'),
        $adapter->quoteInto('translate = ?', REGION_PLACEHOLDER_TRANSLATION),
    );
    Mage::app()->cleanCache();
});

/**
 * Choose $country and return the first option and the option count of the region dropdown.
 *
 * @return array{placeholder: string, count: int}
 */
function regionDropdownFor(object $page, string $country): array
{
    return $page->page()->evaluate('(country) => {
        const countrySelect = document.getElementById("country");
        countrySelect.value = country;
        countrySelect.dispatchEvent(new Event("change"));
        const options = document.getElementById("region_id").options;
        return { placeholder: options[0].text, count: options.length };
    }', $country);
}

it('keeps the translated first option of the region dropdown when the country changes', function (): void {
    $page = visit(MahoServer::baseUrl() . salableProductUrl())
        ->click('Add to Cart')
        ->waitForText('Cart Subtotal')
        ->navigate(MahoServer::baseUrl() . '/checkout/cart');
    waitForPageLoad($page, '#country');

    $withRegions = regionDropdownFor($page, 'US');
    expect($withRegions['count'])->toBeGreaterThan(1)
        ->and($withRegions['placeholder'])->toBe(REGION_PLACEHOLDER_TRANSLATION);
    expect(regionDropdownFor($page, 'US'))->toBe($withRegions);

    expect(regionDropdownFor($page, 'GB'))->toBe(['placeholder' => REGION_PLACEHOLDER_TRANSLATION, 'count' => 1]);
});
