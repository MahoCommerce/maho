<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class)->group('backend', 'paypal');

it('config model defines new method constants', function (): void {
    expect(Maho_Paypal_Model_Config::METHOD_STANDARD_CHECKOUT)->toBe('paypal_standard_checkout');
    expect(Maho_Paypal_Model_Config::METHOD_ADVANCED_CHECKOUT)->toBe('paypal_advanced_checkout');
    expect(Maho_Paypal_Model_Config::METHOD_VAULT)->toBe('paypal_vault');
});

it('can instantiate shortcut button block', function (): void {
    $block = Mage::app()->getLayout()->createBlock('paypal/shortcut_button');
    expect($block)->toBeInstanceOf(Maho_Paypal_Block_Shortcut_Button::class);
});

it('can instantiate admin config blocks', function (): void {
    $testConn = Mage::app()->getLayout()->createBlock('paypal/adminhtml_system_config_testConnection');
    expect($testConn)->toBeInstanceOf(Maho_Paypal_Block_Adminhtml_System_Config_TestConnection::class);

    $webhook = Mage::app()->getLayout()->createBlock('paypal/adminhtml_system_config_registerWebhook');
    expect($webhook)->toBeInstanceOf(Maho_Paypal_Block_Adminhtml_System_Config_RegisterWebhook::class);
});
