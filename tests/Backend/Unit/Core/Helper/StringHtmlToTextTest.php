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
        expect($this->helper->htmlToText('<div style="width: 100%"><p><strong>Test product</strong> with a formatted description.</p></div>'))
            ->toBe('Test product with a formatted description.');
    });

    it('removes the content of style and script blocks, also when a block is not closed', function () {
        expect($this->helper->htmlToText('<style>.a { color: red; }</style>Text<script>alert(1)</script> end<script>alert(2)'))
            ->toBe('Text end');
    });

    it('puts a blank line between blocks', function () {
        expect($this->helper->htmlToText('<p>One</p><p>Two</p>Intro<ul><li>x</li><li>y</li></ul>'))
            ->toBe("One\n\nTwo\n\nIntro\n\nx\n\ny");
    });

    it('keeps a line break and puts a space between table cells', function () {
        expect($this->helper->htmlToText('line<br>break<table><tr><td>a</td><td>b</td></tr></table>'))
            ->toBe("line\nbreak\n\na b");
    });

    it('decodes the entities and collapses the spaces', function () {
        expect($this->helper->htmlToText("Tom &amp; Jerry&nbsp; &quot;cartoon&quot;  \t  show"))
            ->toBe('Tom & Jerry "cartoon" show');
    });

    it('removes a directive that has quotes', function () {
        expect($this->helper->htmlToText('<p>Before{{widget type="cms/widget_page_link" page_id="2"}} after</p>'))
            ->toBe('Before after');
    });
});

describe('Mage_Core_Helper_String::htmlToSingleLine()', function () {
    it('puts all the blocks on one line', function () {
        expect(Mage::helper('core/string')->htmlToSingleLine("<h2>Title</h2>\n<p>One<br>two</p><ul><li>x</li></ul>"))
            ->toBe('Title One two x');
    });
});
