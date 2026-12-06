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

/**
 * Run the collection setup of a report grid with the filter $filter, as the URL of the grid sends it.
 */
function localeDateReportGrid(string $filter): Mage_Adminhtml_Block_Report_Grid
{
    $block = Mage::app()->getLayout()->createBlock('adminhtml/report_grid');
    $request = Mage::app()->getRequest();
    $request->setParam('filter', base64_encode($filter));
    try {
        (fn() => $this->_prepareCollection())->call($block);
    } finally {
        $request->setParam('filter', null);
    }
    return $block;
}

it('fills a missing date of the report filter in the format of the date input', function (): void {
    $block = localeDateReportGrid('report_period=year');

    expect($block->getFilter('report_from'))->toBe('2001-01-01')
        ->and($block->getFilter('report_to'))->toBe(new DateTime()->format('Y-m-d'))
        ->and(array_column($block->getCollection()->getIntervals(), 'title')[0] ?? null)->toBe('2001');
});

it('reads the dates of the report filter that a date input sends', function (): void {
    $block = localeDateReportGrid('report_period=day&report_from=2026-12-24&report_to=2026-12-25');

    expect(array_column($block->getCollection()->getIntervals(), 'title'))->toBe(['12/24/26', '12/25/26']);
});

it('reports by day when the report filter has no period or an unknown one', function (string $filter): void {
    $collection = localeDateReportGrid($filter . '&report_from=2026-12-24&report_to=2026-12-25')->getCollection();

    expect((fn() => $this->_period)->call($collection))->toBe(Mage_Reports_Helper_Data::REPORT_PERIOD_TYPE_DAY);
    expect(array_column($collection->getIntervals(), 'title'))->toBe(['12/24/26', '12/25/26']);
})->with([
    'no period' => ['report_type=created_at_order'],
    'an empty period' => ['report_period='],
    'an unknown period' => ['report_period=week'],
]);

it('returns no report intervals for an unknown period', function (string $period): void {
    $collection = Mage::getResourceModel('reports/report_collection')
        ->setPeriod($period)
        ->setInterval(new DateTime('2026-12-24'), new DateTime('2026-12-25'));

    expect($collection->getIntervals())->toBe([]);
})->with(['', 'week']);
