<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Checkout
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The checkout page prints an HTML agreement without escaping it. No filter ran before this
 * change. The checkout ACL is separate from the CMS one, so an admin with only sales rights
 * could put a script tag on every checkout page.
 *
 * With `is_html` off the page escapes the value. The save keeps that value unchanged.
 */
function makeAgreement(string $content, string $checkboxText = 'I agree', bool $isHtml = true): Mage_Checkout_Model_Agreement
{
    return Mage::getModel('checkout/agreement')
        ->setName('Terms ' . uniqid())
        ->setIsActive()
        ->setIsHtml($isHtml)
        ->setStores([0])
        ->setContent($content)
        ->setCheckboxText($checkboxText)
        ->save();
}

describe('checkout agreement sanitization', function (): void {
    it('strips a script tag from html content', function (): void {
        $agreement = makeAgreement('<p>Terms</p><script>alert(document.cookie)</script>');

        expect($agreement->getContent())->not->toContain('<script');

        $agreement->delete();
    });

    it('strips an event handler from the checkbox text', function (): void {
        $agreement = makeAgreement('<p>Terms</p>', '<span onclick="alert(1)">I agree</span>');

        expect($agreement->getCheckboxText())->not->toContain('onclick');

        $agreement->delete();
    });

    it('records what it removed so the admin can be told', function (): void {
        $agreement = makeAgreement('<p>Terms</p><iframe src="https://example.com/v"></iframe>');

        expect($agreement->getData('removed_html'))->toBe(['<iframe>']);

        $agreement->delete();
    });

    it('keeps ordinary formatting and links', function (): void {
        $content = '<h2>Terms</h2><p>Read the <a href="/privacy">privacy policy</a>.</p><ul><li>One</li></ul>';
        $agreement = makeAgreement($content);

        expect($agreement->getContent())->toContain('<h2>Terms</h2>')
            ->and($agreement->getContent())->toContain('href="/privacy"')
            ->and($agreement->getContent())->toContain('<li>One</li>')
            ->and($agreement->getData('removed_html'))->toBe([]);

        $agreement->delete();
    });

    it('opens links in a new tab so checkout is not abandoned', function (): void {
        $agreement = makeAgreement('<p><a href="/privacy">Privacy</a></p>');

        expect($agreement->getContent())->toContain('target="_blank"')
            ->and($agreement->getContent())->toContain('rel="noopener noreferrer"');

        $agreement->delete();
    });

    it('keeps a directive, because the cms processor resolves it on output', function (): void {
        // The save must not escape the double quotes inside a directive: the block resolves
        // it with the CMS processor, and an escaped token would reach the browser as text.
        $agreement = makeAgreement('<p>See {{store url="privacy"}} for details</p>');

        expect($agreement->getContent())->toContain('{{store url="privacy"}}')
            ->and($agreement->getData('removed_html'))->toBe([]);

        $agreement->delete();
    });

    it('leaves a plain text agreement exactly as authored', function (): void {
        // With is_html off the checkout escapes the value. The brackets are text.
        $content = "Use <brackets> freely.\nThey are shown, not parsed.";
        $agreement = makeAgreement($content, 'I agree', false);

        expect($agreement->getContent())->toBe($content)
            ->and($agreement->getData('removed_html'))->toBeNull();

        $agreement->delete();
    });
});
