<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Point a store at one currency, in memory only, and drop every memo derived
 * from the old one. Skips the calling test when the install refuses the switch
 * (e.g. a global price scope, which reads the base currency from the default
 * config instead of the store view).
 */
function useSingleStoreCurrency(Mage_Core_Model_Store $store, string $currencyCode): void
{
    $store->setConfig(Mage_Core_Model_Store::XML_PATH_PRICE_SCOPE, Mage_Core_Model_Store::PRICE_SCOPE_WEBSITE);
    $store->setConfig(Mage_Directory_Model_Currency::XML_PATH_CURRENCY_BASE, $currencyCode);
    $store->setConfig(Mage_Directory_Model_Currency::XML_PATH_CURRENCY_DEFAULT, $currencyCode);
    $store->setConfig(Mage_Directory_Model_Currency::XML_PATH_CURRENCY_ALLOW, $currencyCode);
    foreach (['base_currency', 'default_currency', 'available_currency_codes', 'serveable_currency_rates', 'disallowed_base_currency_code_index', 'current_currency', 'requested_currency_code'] as $memo) {
        $store->unsetData($memo);
    }

    if ($store->getCurrentCurrencyCode() !== $currencyCode) {
        test()->markTestSkipped('This install cannot serve ' . $currencyCode . ' on the default store');
    }
}

describe('js price format grouping length', function () {
    beforeEach(function () {
        $this->locale = Mage::app()->getLocale();
        $this->store = Mage::app()->getStore();
        $this->originalLocaleCode = $this->locale->getLocaleCode();
        $this->originalConfig = [];
        foreach ([
            Mage_Core_Model_Store::XML_PATH_PRICE_SCOPE,
            Mage_Directory_Model_Currency::XML_PATH_CURRENCY_BASE,
            Mage_Directory_Model_Currency::XML_PATH_CURRENCY_DEFAULT,
            Mage_Directory_Model_Currency::XML_PATH_CURRENCY_ALLOW,
        ] as $path) {
            $this->originalConfig[$path] = $this->store->getConfig($path);
        }
    });

    afterEach(function () {
        $this->locale->setLocaleCode($this->originalLocaleCode);
        foreach ($this->originalConfig as $path => $value) {
            $this->store->setConfig($path, $value);
        }
        resetCurrencyState();
        foreach (['base_currency', 'default_currency', 'available_currency_codes', 'serveable_currency_rates', 'disallowed_base_currency_code_index', 'current_currency', 'requested_currency_code'] as $memo) {
            $this->store->unsetData($memo);
        }
    });

    it('groups by 3 digits for vi_VN + VND, a currency with no decimals and a trailing symbol', function () {
        // The ICU pattern is "#,##0\u{a0}¤": with no /u modifier the ¤ and the bytes
        // of the no-break space were counted as digits and gave a group of 6.
        $this->locale->setLocaleCode('vi_VN');
        useSingleStoreCurrency($this->store, 'VND');

        $format = $this->locale->getJsPriceFormat();

        expect($format['groupLength'])->toBe(3);
        expect($format['precision'])->toBe(0);
        expect($format['requiredPrecision'])->toBe(0);
        expect($format['integerRequired'])->toBe(1);
        expect($format['pattern'])->toBe("%s\u{a0}₫");
    });

    it('groups by 3 digits for other symbol-trailing, no-decimal currencies', function () {
        foreach ([['de_DE', 'JPY'], ['fr_FR', 'JPY']] as [$localeCode, $currencyCode]) {
            $this->locale->setLocaleCode($localeCode);
            useSingleStoreCurrency($this->store, $currencyCode);

            expect($this->locale->getJsPriceFormat()['groupLength'])->toBe(3);
        }
    });

    it('keeps 3-digit grouping and decimals for a symbol-first currency', function () {
        $this->locale->setLocaleCode('en_US');
        useSingleStoreCurrency($this->store, 'USD');

        $format = $this->locale->getJsPriceFormat();

        expect($format['groupLength'])->toBe(3);
        expect($format['precision'])->toBe(2);
        expect($format['requiredPrecision'])->toBe(2);
        expect($format['pattern'])->toBe('$%s');
    });

    it('keeps 3-digit grouping and decimals for a symbol-trailing currency', function () {
        $this->locale->setLocaleCode('de_DE');
        useSingleStoreCurrency($this->store, 'EUR');

        $format = $this->locale->getJsPriceFormat();

        expect($format['groupLength'])->toBe(3);
        expect($format['precision'])->toBe(2);
        expect($format['requiredPrecision'])->toBe(2);
        expect($format['pattern'])->toBe("%s\u{a0}€");
    });
});

describe('currency output formats', function () {
    beforeEach(function () {
        $this->locale = Mage::app()->getLocale();
        $this->originalLocaleCode = $this->locale->getLocaleCode();
    });

    afterEach(function () {
        $this->locale->setLocaleCode($this->originalLocaleCode);
    });

    it('resolves the generic currency placeholder to a real symbol', function () {
        $this->locale->setLocaleCode('en_GB');

        expect($this->locale->getCurrencyOutputFormat('GBP'))->toBe('£%s');
        expect($this->locale->getCurrencyOutputFormat('EUR'))->toBe('€%s');
    });

    it('keeps the locale symbol placement', function () {
        $this->locale->setLocaleCode('de_DE');

        expect($this->locale->getCurrencyOutputFormat('EUR'))->toBe("%s\u{a0}€");
    });

    it('never leaves ¤ in a currency model output format', function () {
        foreach (['en_US', 'en_GB', 'de_DE', 'fr_FR', 'ja_JP'] as $localeCode) {
            $this->locale->setLocaleCode($localeCode);
            foreach (['GBP', 'EUR', 'USD', 'JPY'] as $code) {
                $format = Mage::getModel('directory/currency')->load($code)->getOutputFormat();

                expect($format)->not->toContain('¤');
                expect($format)->toContain('%s');
            }
        }
    });

    it('exposes the currency symbol on the currency model', function () {
        $this->locale->setLocaleCode('en_GB');

        expect(Mage::getModel('directory/currency')->load('GBP')->getCurrencySymbol())->toBe('£');
    });

    it('never leaves ¤ in the js price format used by the admin product form', function () {
        foreach (Mage::app()->getStores() as $store) {
            $priceFormat = Mage::helper('core')->jsonDecode(Mage::helper('tax')->getPriceFormat($store));

            expect($priceFormat['pattern'])->not->toContain('¤');
            expect($priceFormat['pattern'])->toContain('%s');
        }
    });
});
