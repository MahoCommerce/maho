<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

const MINIMAL_LAYOUT_PATH = 'checkout/options/minimal_layout';

function checkoutLayoutXml(): string
{
    return Mage::getModel('core/layout_update')->load(['default', 'checkout_onepage_index'])->asString();
}

beforeEach(function () {
    Mage::getDesign()->setArea('frontend')->setPackageName('base')->setTheme('default');
    Mage::app()->getCache()->unbanUse('layout');
    Mage::app()->cleanCache([Mage_Core_Model_Layout_Update::LAYOUT_GENERAL_CACHE_TAG]);
});

afterEach(function () {
    Mage::app()->cleanCache([Mage_Core_Model_Layout_Update::LAYOUT_GENERAL_CACHE_TAG]);
});

describe('Layout cache and <update ifconfig>', function () {
    it('merges the minimal checkout layout when the setting is turned on after the layout was cached', function () {
        Mage::app()->getStore()->setConfig(MINIMAL_LAYOUT_PATH, '0');
        expect(checkoutLayoutXml())->not->toContain('header_minimal.phtml');

        Mage::app()->getStore()->setConfig(MINIMAL_LAYOUT_PATH, '1');
        expect(checkoutLayoutXml())->toContain('header_minimal.phtml');
    });

    it('drops the minimal checkout layout when the setting is turned off after the layout was cached', function () {
        Mage::app()->getStore()->setConfig(MINIMAL_LAYOUT_PATH, '1');
        expect(checkoutLayoutXml())->toContain('header_minimal.phtml');

        Mage::app()->getStore()->setConfig(MINIMAL_LAYOUT_PATH, '0');
        expect(checkoutLayoutXml())->not->toContain('header_minimal.phtml');
    });

    it('uses the cached layout while the setting stays the same', function () {
        Mage::app()->getStore()->setConfig(MINIMAL_LAYOUT_PATH, '1');
        checkoutLayoutXml();

        $update = Mage::getModel('core/layout_update');
        $update->addHandle('default');
        $update->addHandle('checkout_onepage_index');

        expect($update->loadCache())->toBeTrue();
    });
});
