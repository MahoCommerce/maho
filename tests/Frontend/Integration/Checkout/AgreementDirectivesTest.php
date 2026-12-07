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

/**
 * Remove the agreement and the store rows its delete leaves behind.
 */
function agreementProbeDelete(Mage_Checkout_Model_Agreement $agreement): void
{
    $agreementId = (int) $agreement->getId();
    $agreement->delete();

    $resource = Mage::getSingleton('core/resource');
    $resource->getConnection('core_write')->delete(
        $resource->getTableName('checkout/agreement_store'),
        ['agreement_id = ?' => $agreementId],
    );
}

beforeEach(function () {
    Mage::app()->setCurrentStore(Mage::app()->getDefaultStoreView());
});

it('keeps the directives an HTML agreement resolves and resolves them per store', function () {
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

    expect($block->getProcessedContent($agreement))
        ->toContain('/privacy-policy/')
        ->not->toContain('{{store')
        ->and($block->getProcessedCheckboxText($agreement))
        ->toContain('/terms-and-conditions/')
        ->not->toContain('{{store');

    agreementProbeDelete($agreement);
});

it('leaves the text of a text agreement literal', function () {
    $agreement = agreementProbeAgreement(false, '{{store url="privacy-policy"}}', 'Accept');
    $agreement->save();

    $block = Mage::app()->getLayout()->createBlock('checkout/agreements');

    expect($block->getProcessedContent($agreement))->toBe('{{store url="privacy-policy"}}');

    agreementProbeDelete($agreement);
});

it('shows the agreements in the registration tab of the login page', function () {
    $update = Mage::getSingleton('core/layout')->getUpdate();
    $update->resetHandles();
    $update->resetUpdates();
    $update->addHandle('customer_account_login')->load();

    $nodes = $update->asSimplexml()->xpath(
        '//block[@name="customer.form.register.agreements.embedded"]/action/location',
    );

    expect($nodes)->not->toBeEmpty()
        ->and(trim((string) $nodes[0]))->toBe('registration');
});
