<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

/**
 * An agreement of the current store, not saved yet.
 */
function agreementProbeAgreement(bool $isHtml, string $content, string $checkboxText): Mage_Checkout_Model_Agreement
{
    return Mage::getModel('checkout/agreement')
        ->setName('Directive probe')
        ->setIsActive(true)
        ->setIsHtml($isHtml)
        ->setPosition(1)
        ->setShowOnCheckout(true)
        ->setStores([(int) Mage::app()->getStore()->getId()])
        ->setContent($content)
        ->setCheckboxText($checkboxText);
}

beforeEach(function (): void {
    Mage::app()->setCurrentStore(Mage::app()->getDefaultStoreView());
});

it('keeps the directives an HTML agreement resolves and resolves them per store', function (): void {
    $agreement = agreementProbeAgreement(
        true,
        '<p>Read the <a href="{{store url="privacy-policy"}}">privacy policy</a>.</p>',
        'I accept the {{store url="terms-and-conditions"}}',
    );
    $agreement->save();

    // The save keeps a directive the renderer can resolve instead of dropping it
    expect((string) $agreement->getContent())->toContain('{{store')
        ->and((string) $agreement->getCheckboxText())->toContain('{{store');

    $block = Mage::app()->getLayout()->createBlock('checkout/agreements');
    $html = $block->setTemplate('checkout/agreements/form.phtml')->setAgreements([$agreement])->toHtml();

    expect($html)
        ->toContain('/privacy-policy/')
        ->toContain('/terms-and-conditions/')
        ->not->toContain('{{store');

    $agreement->delete();
});

it('sends no directive to an API client', function (): void {
    $agreement = agreementProbeAgreement(
        true,
        '<p>Read the <a href="{{store url="privacy-policy"}}">privacy policy</a>.</p>',
        'I accept the {{store url="terms-and-conditions"}}',
    );

    $resolved = Mage\Checkout\Api\CheckoutAgreementProvider::resolveDirectives($agreement);

    expect($resolved->getContent())->toContain('/privacy-policy/')->not->toContain('{{store')
        ->and($resolved->getCheckboxText())->toContain('/terms-and-conditions/')->not->toContain('{{store');
});

it('leaves the text of a text agreement literal', function (): void {
    $agreement = agreementProbeAgreement(false, '{{store url="privacy-policy"}}', 'Accept');
    $agreement->save();

    $block = Mage::app()->getLayout()->createBlock('checkout/agreements');

    expect($block->getProcessedContent($agreement))->toBe('{{store url="privacy-policy"}}');

    $agreement->delete();
});

it('shows the agreements in the registration tab of the login page', function (): void {
    $layout = Mage::app()->getLayout();
    $layout->getUpdate()->addHandle(['default', 'customer_account_login'])->load();
    $layout->generateXml()->generateBlocks();

    $child = $layout->getBlock('customer_form_register_embedded')->getChild('agreements');

    expect($child)->toBeInstanceOf(Mage_Checkout_Block_Agreements::class)
        ->and($child->getLocation())->toBe('registration');
});
