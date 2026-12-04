<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

// The value of a date option is the store-local date that the customer entered, with no time zone. The cart and
// the order show it in the format of the locale, and a time zone conversion must not move it.

function customOptionDateFormatted(string $type, string $value): string
{
    $option = Mage::getModel('catalog/product_option')->setType($type);
    return Mage::getModel('catalog/product_option_type_date')->setOption($option)->getFormattedOptionValue($value);
}

beforeEach(function (): void {
    $this->locale = Mage::app()->getLocale();
    $this->localeCode = $this->locale->getLocaleCode();
    $this->store = Mage::app()->getStore();
    $this->timezone = $this->store->getConfig(Mage_Core_Model_Locale::XML_PATH_DEFAULT_TIMEZONE);
    // Twelve hours from UTC, so a conversion would move the date to the next day
    $this->store->setConfig(Mage_Core_Model_Locale::XML_PATH_DEFAULT_TIMEZONE, 'Pacific/Auckland');
});

afterEach(function (): void {
    $this->locale->setLocaleCode($this->localeCode);
    $this->store->setConfig(Mage_Core_Model_Locale::XML_PATH_DEFAULT_TIMEZONE, $this->timezone);
});

it('shows a date option in the format of the locale', function (string $localeCode, string $type, string $value, string $expected): void {
    $this->locale->setLocaleCode($localeCode);

    // ICU puts a narrow no-break space before AM and PM
    expect(str_replace("\u{202F}", ' ', customOptionDateFormatted($type, $value)))->toBe($expected);
})->with([
    'en_US date' => ['en_US', 'date', '2026-12-24 00:00:00', 'Dec 24, 2026'],
    'en_US date and time' => ['en_US', 'date_time', '2026-12-24 10:30:00', '12/24/26, 10:30 AM'],
    'en_US late date and time' => ['en_US', 'date_time', '2026-12-24 23:45:00', '12/24/26, 11:45 PM'],
    'de_DE date' => ['de_DE', 'date', '2026-12-24 00:00:00', '24.12.2026'],
    'de_DE date and time' => ['de_DE', 'date_time', '2026-12-24 10:30:00', '24.12.26, 10:30'],
    'time' => ['de_DE', 'time', '2026-12-24 09:05:00', '09:05'],
]);
