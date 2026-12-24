<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

it('shows the whole checkbox text in the label and in the title', function (bool $isHtml, string $text, string $label, string $title): void {
    $agreement = Mage::getModel('checkout/agreement')
        ->setId(1)
        ->setIsHtml($isHtml)
        ->setCheckboxText($text);

    $html = Mage::app()->getLayout()->createBlock('checkout/agreements')
        ->setTemplate('checkout/onepage/agreements.phtml')
        ->setAgreements([$agreement])
        ->toHtml();

    // An HTML parser closes an open <p>, and the <label> in it, at the next <p>
    $document = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');

    $checkbox = $document->querySelector('input[type="checkbox"]');

    expect(trim((string) $document->querySelector('label')?->textContent))->toBe($label)
        ->and($document->querySelector('label')?->getAttribute('for'))->toBe($checkbox?->getAttribute('id'))
        ->and($checkbox?->getAttribute('title'))->toBe($title);
})->with([
    'HTML with a paragraph' => [true, '<p>I agree to the <a href="/terms">terms</a>.</p>', 'I agree to the terms.', 'I agree to the terms.'],
    'HTML with two paragraphs' => [true, '<p>I agree.</p><p>I am 18.</p>', 'I agree.I am 18.', 'I agree. I am 18.'],
    'HTML with a line break' => [true, 'I agree<br>to the terms.', 'I agreeto the terms.', 'I agree to the terms.'],
    'HTML with a list' => [true, 'I accept:<ul><li>the <b>terms</b></li><li>the policy</li></ul>', 'I accept:the termsthe policy', 'I accept: the terms the policy'],
    'HTML with an encoded entity' => [true, '<p>Read &amp;copy;.</p>', 'Read &copy;.', 'Read &copy;.'],
    'text with angle brackets' => [false, 'I accept the terms of <Company>.', 'I accept the terms of <Company>.', 'I accept the terms of <Company>.'],
]);

it('keeps a content height with a quote inside the style attribute', function (): void {
    $agreement = Mage::getModel('checkout/agreement')
        ->setIsHtml(false)
        ->setContent('Terms')
        ->setContentHeight('"onclick="alert(1)');

    $html = Mage::app()->getLayout()->createBlock('checkout/agreements')
        ->setTemplate('checkout/onepage/agreements.phtml')
        ->setAgreements([$agreement])
        ->toHtml();

    $content = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8')->querySelector('.agreement-content');

    expect($content?->hasAttribute('onclick'))->toBeFalse()
        ->and($content?->getAttribute('style'))->toBe('height:"onclick="alert(1)');
});
