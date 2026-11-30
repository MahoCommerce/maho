<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('escapes the gift card code in the remove link', function () {
    Mage::getDesign()->setArea('frontend')->setPackageName('base')->setTheme('default');
    $total = new Mage_Sales_Model_Quote_Address_Total();
    $total->setData([
        'code' => 'giftcard',
        'title' => 'Gift Card',
        'value' => 0,
        'giftcard_codes' => 'GC" onmouseover="alert(1)',
    ]);

    $html = Mage::app()->getLayout()->createBlock('giftcard/cart_total')
        ->setTotal($total)
        ->toHtml();

    expect($html)->not->toContain('onmouseover="alert(1)')
        ->and($html)->toContain("removeGiftCardFromTotal('GC&quot; onmouseover=&quot;alert(1)')");
});
