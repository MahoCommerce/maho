<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\Browser\MahoServer;
use Tests\MahoBrowserTestCase;

uses(MahoBrowserTestCase::class)->group('browser');

it('formats a price in JavaScript exactly as PHP does', function (): void {
    $locale = Mage::app()->getLocale();
    $store = Mage::app()->getStore();
    $originalLocaleCode = $locale->getLocaleCode();
    $originalCurrency = $store->getData('current_currency');

    $formats = [];
    $expected = [];
    try {
        foreach ([
            ['vi_VN', 'VND'], ['fr_FR', 'JPY'], ['en_US', 'VND'], ['en_US', 'USD'], ['de_DE', 'EUR'],
            ['de_AT', 'EUR'], ['fr_CH', 'CHF'], ['en_DE', 'EUR'], ['en_IN', 'INR'],
        ] as [$localeCode, $currencyCode]) {
            $locale->setLocaleCode($localeCode);
            $store->setData('current_currency', Mage::getModel('directory/currency')->load($currencyCode));
            $key = "$localeCode $currencyCode";
            $formats[$key] = $locale->getJsPriceFormat();
            foreach ([0, 5, 999, 1000, 149000, 1490000, 123456789] as $price) {
                $expected[$key][] = $locale->currency($currencyCode)->formatCurrency($price, $currencyCode);
            }
        }
    } finally {
        $locale->setLocaleCode($originalLocaleCode);
        $store->setData('current_currency', $originalCurrency);
    }

    $page = waitForPageLoad(visit(MahoServer::baseUrl() . '/admin'), '#username');
    // The standalone login page does not load the shared helper used by admin pages.
    $page->script(<<<'JS'
        new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = '/js/varien/js.js';
            script.onload = () => resolve(true);
            script.onerror = () => reject(new Error('Could not load js.js'));
            document.head.append(script);
        })
        JS);

    $formatsJson = Mage::helper('core')->jsonEncode($formats);
    $actual = $page->script(<<<JS
        Object.fromEntries(Object.entries({$formatsJson}).map(([key, format]) =>
            [key, [0, 5, 999, 1000, 149000, 1490000, 123456789].map(price => formatCurrency(price, format))]))
        JS);

    expect($actual)->toBe($expected);
});
