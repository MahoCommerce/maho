<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

class ContinueShoppingButtonCartStub extends Mage_Checkout_Block_Cart
{
    #[\Override]
    public function hasError(): ?bool
    {
        return true;
    }

    #[\Override]
    public function getItems(): array
    {
        return [];
    }

    #[\Override]
    public function getIsVirtual(): bool
    {
        return true;
    }
}

function continueShoppingButtonOnclick(string $url): string
{
    Mage::getDesign()->setArea('frontend')->setPackageName('base')->setTheme('default');
    $html = Mage::app()->getLayout()->createBlock(ContinueShoppingButtonCartStub::class)
        ->setTemplate('checkout/cart.phtml')
        ->setData('continue_shopping_url', $url)
        ->toHtml();

    expect(preg_match('/class="button2 btn-continue" onclick="([^"]*)"/', $html, $match))->toBe(1);
    return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

it('keeps the referer inside one JavaScript string of the button', function (string $query): void {
    $url = Mage::getBaseUrl() . '?q=' . $query;

    expect(continueShoppingButtonOnclick($url))
        ->toBe("setLocation('" . Mage::helper('core')->jsQuoteEscape($url) . "')");
})->with([
    'quote' => ["');alert(1);//"],
    'numeric character reference' => ['&#39;);alert(1);//'],
    'named character reference' => ['&apos;);alert(1);//'],
    'backslash' => ["\\');alert(1);//"],
]);
