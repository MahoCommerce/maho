<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

afterEach(function (): void {
    Mage::getConfig()->deleteConfig('checkout/options/minimal_layout');
    Mage::getConfig()->reinit();
    Mage::app()->reinitStores();
    Mage::app()->cleanCache([Mage_Core_Model_Layout_Update::LAYOUT_GENERAL_CACHE_TAG]);
});

it('shows a change of Use Minimal Checkout Layout on a checkout layout that is in the cache', function (): void {
    Mage::getDesign()->setArea('frontend')->setPackageName('base')->setTheme('default');
    Mage::app()->getCache()->unbanUse('layout');
    $checkoutLayoutXml = fn(): string => Mage::getModel('core/layout_update')
        ->load(['default', 'checkout_onepage_index'])->asString();

    Mage::getService('core/config')->save('checkout/options/minimal_layout', '1');
    expect($checkoutLayoutXml())->toContain('header_minimal.phtml');

    Mage::getService('core/config')->save('checkout/options/minimal_layout', '0');
    expect($checkoutLayoutXml())->not->toContain('header_minimal.phtml');
});
