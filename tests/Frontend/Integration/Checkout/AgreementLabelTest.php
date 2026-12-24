<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

it('keeps a checkbox text with a paragraph inside its label', function (): void {
    $agreement = Mage::getModel('checkout/agreement')
        ->setIsHtml(true)
        ->setCheckboxText('<p>I agree to the <a href="/terms">terms</a>.</p>');

    $html = Mage::app()->getLayout()->createBlock('checkout/agreements')
        ->setTemplate('checkout/agreements/form.phtml')
        ->setAgreements([$agreement])
        ->toHtml();

    // An HTML parser closes an open <p>, and the <label> in it, at the next <p>
    $document = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');

    expect(trim((string) $document->querySelector('label')?->textContent))->toBe('I agree to the terms.')
        ->and($document->querySelector('input[type="checkbox"]')?->getAttribute('title'))->toBe('I agree to the terms.');
});
