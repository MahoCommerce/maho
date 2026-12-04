<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The Bank Transfer and Cash On Delivery templates printed the instructions of the payment configuration as HTML.
 */
it('escapes the payment instructions and keeps the line breaks', function (string $area, string $package, string $class, string $template): void {
    Mage::getDesign()->setArea($area)->setPackageName($package)->setTheme('default');
    $method = $this->createPartialMock(Mage_Payment_Model_Method_Banktransfer::class, ['getTitle']);
    $method->method('getTitle')->willReturn('Bank Transfer');
    $block = $this->createPartialMock($class, ['getInstructions', 'getMethod']);
    $block->method('getInstructions')->willReturn("IBAN 123\n<img src=x onerror=alert(1)>");
    $block->method('getMethod')->willReturn($method);
    $block->setArea($area)->setTemplate($template);

    expect($block->toHtml())
        ->toContain("IBAN 123<br />\n&lt;img src=x onerror=alert(1)&gt;")
        ->not->toContain('<img src=x');
})->with([
    'storefront bank transfer form' => ['frontend', 'base', Mage_Payment_Block_Form_Banktransfer::class, 'payment/form/banktransfer.phtml'],
    'storefront cash on delivery form' => ['frontend', 'base', Mage_Payment_Block_Form_Cashondelivery::class, 'payment/form/cashondelivery.phtml'],
    'storefront bank transfer info' => ['frontend', 'base', Mage_Payment_Block_Info_Banktransfer::class, 'payment/info/banktransfer.phtml'],
    'admin bank transfer form' => ['adminhtml', 'default', Mage_Payment_Block_Form_Banktransfer::class, 'payment/form/banktransfer.phtml'],
    'admin cash on delivery form' => ['adminhtml', 'default', Mage_Payment_Block_Form_Cashondelivery::class, 'payment/form/cashondelivery.phtml'],
    'admin bank transfer info' => ['adminhtml', 'default', Mage_Payment_Block_Info_Banktransfer::class, 'payment/info/banktransfer.phtml'],
]);
