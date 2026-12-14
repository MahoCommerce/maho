<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('Mage_Core_Helper_String::htmlToText()', function () {
    beforeEach(function () {
        $this->helper = Mage::helper('core/string');
    });

    it('removes the tags and their attributes', function () {
        expect($this->helper->htmlToText('<div style="width: 100%"><p><strong>Test product</strong>, with a formatted description.</p></div>'))
            ->toBe('Test product, with a formatted description.');
    });

    it('removes the content of style and script blocks, also when a block is not closed', function () {
        expect($this->helper->htmlToText('<style>.a { color: red; }</style>Text<script>alert(1)</script> end<script>alert(2)'))
            ->toBe('Text end');
    });

    it('puts a space between blocks, lines and table cells', function () {
        expect($this->helper->htmlToText('<h2>Title</h2><p>One<br>two</p>Intro<ul><li>x</li><li>y</li></ul><table><tr><td>a</td><td>b</td></tr></table>'))
            ->toBe('Title One two Intro x y a b');
    });

    it('decodes the entities and collapses the whitespace', function () {
        expect($this->helper->htmlToText("Tom &amp; Jerry&nbsp; &quot;cartoon&quot;\n\t show"))
            ->toBe('Tom & Jerry "cartoon" show');
    });

    it('keeps the text after a > in an attribute, and removes the comments', function () {
        expect($this->helper->htmlToText('<p title="a > b">Text</p><!-- note > here -->after'))
            ->toBe('Text after');
    });

    it('removes a directive that has quotes', function () {
        expect($this->helper->htmlToText('<p>Before{{widget type="cms/widget_page_link" page_id="2"}} after</p>'))
            ->toBe('Before after');
    });

    it('returns an empty string for markup with no text', function () {
        expect($this->helper->htmlToText('<div><img src="a.png"></div>'))->toBe('')
            ->and($this->helper->htmlToText(''))->toBe('');
    });
});
