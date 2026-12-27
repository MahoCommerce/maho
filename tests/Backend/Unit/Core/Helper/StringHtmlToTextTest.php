<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('Mage_Core_Helper_String::htmlToText()', function (): void {
    it('puts a space between blocks and none at an inline tag', function (): void {
        expect(Mage::helper('core/string')->htmlToText('<h2>Title</h2><p><strong>One</strong>, two<br>three</p><ul><li>x</li><li>y</li></ul><dl><dt>Size</dt><dd>Large</dd></dl><section>End</section>'))
            ->toBe('Title One, two three x y Size Large End');
    });

    it('puts a space around every element, also one that no list names', function (): void {
        expect(Mage::helper('core/string')->htmlToText('<pre>One</pre><pre>Two</pre><figure>Three</figure><aside>Four</aside>'))
            ->toBe('One Two Three Four');
    });

    it('keeps the spaces that the text has before punctuation, and adds none', function (): void {
        expect(Mage::helper('core/string')->htmlToText('<p>Prix : <strong>20 €</strong> !</p><p>(<em>new</em>) <b>Sale</b>.</p>'))
            ->toBe('Prix : 20 € ! (new) Sale.');
    });

    it('puts a space after the punctuation at the end of a block', function (): void {
        expect(Mage::helper('core/string')->htmlToText('<p>Great quality.</p><p>Free shipping.</p>'))
            ->toBe('Great quality. Free shipping.');
    });

    it('joins the text on the two sides of a removed script, as a browser does', function (): void {
        expect(Mage::helper('core/string')->htmlToText('a<script>alert(1)</script>b'))
            ->toBe('ab');
    });

    it('removes a directive that has quotes', function (): void {
        expect(Mage::helper('core/string')->htmlToText('<p>Before{{widget type="cms/widget_page_link" page_id="2"}} after</p>'))
            ->toBe('Before after');
    });

    it('decodes the entities as a browser does', function (): void {
        expect(Mage::helper('core/string')->htmlToText('<p>AB&copy-12, Pen&notepad set &amp; R&D &copy; &#169; &#xA9; don&#146;t</p>'))
            ->toBe('AB©-12, Pen¬epad set & R&D © © © don’t');
    });
});
