<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function giftcardTotalHtml(string $codes): string
{
    Mage::getDesign()->setArea('frontend')->setPackageName('base')->setTheme('default');
    $total = new Mage_Sales_Model_Quote_Address_Total();
    $total->setData([
        'code' => 'giftcard',
        'title' => 'Gift Card',
        'value' => 0,
        'giftcard_codes' => $codes,
    ]);

    return Mage::app()->getLayout()->createBlock('giftcard/cart_total')
        ->setTotal($total)
        ->toHtml();
}

it('escapes the gift card code in the remove link', function (): void {
    $html = giftcardTotalHtml('GC" onmouseover="alert(1)');

    expect($html)->not->toContain('onmouseover="alert(1)')
        ->and($html)->toContain("removeGiftCardFromTotal('GC&quot; onmouseover=&quot;alert(1)')");
});

it('encodes an entity in the gift card code again, so the browser cannot decode it into a quote', function (): void {
    $html = giftcardTotalHtml('GC&#39;);alert(1);//');

    expect($html)->toContain("removeGiftCardFromTotal('GC&amp;#39;);alert(1);//')")
        ->and($html)->not->toContain("removeGiftCardFromTotal('GC&#39;");
});
