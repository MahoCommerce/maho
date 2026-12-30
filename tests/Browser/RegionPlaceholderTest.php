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
    $folder = Mage::getBaseDir('design') . '/frontend/base/default/locale';
    if (is_dir($folder)) {
        $this->markTestSkipped("{$folder} exists, and this test deletes it");
    }
    $this->localeFolder = $folder;
    mkdir("{$this->localeFolder}/en_US", 0777, true);
    file_put_contents(
        "{$this->localeFolder}/en_US/translate.csv",
        sprintf('"%s","%s"', REGION_PLACEHOLDER_SOURCE, REGION_PLACEHOLDER_TRANSLATION),
    );
    Mage::app()->cleanCache();
});

afterEach(function (): void {
    if (isset($this->localeFolder)) {
        \Maho\Io\File::rmdirRecursive($this->localeFolder);
    }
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
