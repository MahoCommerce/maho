<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

// Mage_Core_Model_Locale::getDateFormat() and getDateTimeFormat() return an ICU pattern. These displays passed it to
// DateTime::format(), which reads a PHP format, so "MMM d, y" showed as "DecDecDec 24, 26".

beforeEach(function (): void {
    $this->locale = Mage::app()->getLocale();
    $this->localeCode = $this->locale->getLocaleCode();
    $this->locale->setLocaleCode('en_US');
    $this->store = Mage::app()->getStore();
    $this->timezone = $this->store->getConfig(Mage_Core_Model_Locale::XML_PATH_DEFAULT_TIMEZONE);
    $this->store->setConfig(Mage_Core_Model_Locale::XML_PATH_DEFAULT_TIMEZONE, 'UTC');
});

afterEach(function (): void {
    $this->locale->setLocaleCode($this->localeCode);
    $this->store->setConfig(Mage_Core_Model_Locale::XML_PATH_DEFAULT_TIMEZONE, $this->timezone);
});

function localeDateDisplay(string $value): string
{
    return str_replace("\u{202F}", ' ', $value);
}

function localeDateConfigField(string $block, string $value): string
{
    $element = new Maho\Data\Form\Element\Text(['value' => $value]);
    return localeDateDisplay((fn() => $this->_getElementHtml($element))->call(Mage::app()->getLayout()->createBlock($block)));
}

it('shows a date and time config field in the format of the locale', function (): void {
    expect(localeDateConfigField('adminhtml/system_config_form_field_datetime', (string) strtotime('2026-12-24 10:30:00 UTC')))
        ->toBe('Dec 24, 2026, 10:30:00 AM');
});

it('shows the last check of the admin notifications in the format of the locale', function (): void {
    $lastCheck = Mage::app()->loadCache('admin_notifications_lastcheck');
    Mage::app()->saveCache((string) strtotime('2026-12-24 10:30:00 UTC'), 'admin_notifications_lastcheck');

    try {
        expect(localeDateConfigField('adminhtml/system_config_form_field_notification', ''))->toBe('Dec 24, 2026, 10:30:00 AM');
    } finally {
        Mage::app()->saveCache((string) $lastCheck, 'admin_notifications_lastcheck');
    }
});

it('shows the delivery date and time of a tracking in the format of the locale', function (): void {
    $block = Mage::app()->getLayout()->createBlock('shipping/tracking_popup');

    expect(localeDateDisplay($block->formatDeliveryDate('2026-12-24')))->toBe('Dec 24, 2026')
        ->and(localeDateDisplay($block->formatDeliveryTime('22:30:00', '2026-12-24')))->toBe('10:30 PM')
        ->and(localeDateDisplay($block->formatDeliveryDateTime('2026-12-24', '22:30:00')))->toBe('Dec 24, 2026 10:30 PM');
});

it('titles each day of a report in the format of the locale', function (): void {
    $collection = Mage::getResourceModel('reports/report_collection')
        ->setPeriod(Mage_Reports_Helper_Data::REPORT_PERIOD_TYPE_DAY)
        ->setInterval(new DateTime('2026-12-24'), new DateTime('2026-12-25'));

    expect(array_column($collection->getIntervals(), 'title'))->toBe(['12/24/26', '12/25/26']);
});
