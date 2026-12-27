<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

beforeEach(function (): void {
    $this->helper = Mage::helper('core');
});

it('escapes single quotes as well as double quotes', function (): void {
    expect($this->helper->escapeHtml('a\' onmouseover=\'alert(1)'))
        ->toBe('a&#039; onmouseover=&#039;alert(1)');
});

it('escapes single quotes when tags are allowed through', function (): void {
    expect($this->helper->escapeHtml('<em>x</em> it\'s', ['em']))
        ->toBe('<em>x</em> it&#039;s');
});

it('escapes single quotes in a url', function (): void {
    expect($this->helper->escapeUrl('/catalog/?a=1\' onmouseover=\'alert(1)'))
        ->toBe('/catalog/?a=1&apos; onmouseover=&apos;alert(1)');
});

it('keeps an escaped value inside a single quoted attribute', function (): void {
    $html = "<a title='" . $this->helper->escapeHtml('Bob\'s \'; alert(1)') . "'>x</a>";

    expect($html)->toBe('<a title=\'Bob&#039;s &#039;; alert(1)\'>x</a>')
        ->and(substr_count($html, "'"))->toBe(2);
});

it('escapes form element values with both quote styles', function (): void {
    $element = new Maho\Data\Form\Element\Text();
    $element->setValue('a" b\' c');

    expect($element->getEscapedValue())->toBe('a&quot; b&#039; c');
});

it('encodes a javascript literal that is inert inside an html attribute', function (): void {
    $js = $this->helper->jsEscape("Bob's \"x\" <b>&</b>\nnext");

    expect($js)->toBe('"Bob\u0027s \u0022x\u0022 \u003Cb\u003E\u0026\u003C\/b\u003E\\nnext"')
        ->and(json_decode($js))->toBe("Bob's \"x\" <b>&</b>\nnext");
});

it('encodes the javascript literal from a block', function (): void {
    $block = Mage::app()->getLayout()->createBlock('core/template');

    expect($block->jsEscape("it's"))->toBe('"it\u0027s"');
});
