<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('Mage_Core_Helper_String::htmlToText()', function () {
    it('puts a space between blocks and none at an inline tag', function () {
        expect(Mage::helper('core/string')->htmlToText('<h2>Title</h2><p><strong>One</strong>, two<br>three</p><ul><li>x</li><li>y</li></ul><dl><dt>Size</dt><dd>Large</dd></dl><section>End</section>'))
            ->toBe('Title One, two three x y Size Large End');
    });

    it('removes a directive that has quotes', function () {
        expect(Mage::helper('core/string')->htmlToText('<p>Before{{widget type="cms/widget_page_link" page_id="2"}} after</p>'))
            ->toBe('Before after');
    });

    it('keeps an ampersand that starts no entity', function () {
        expect(Mage::helper('core/string')->htmlToText('<p>AB&copy-12, A&#169-12, SKU&copy1;, Pen&notepad set &amp; R&D &copy; &#169; &#xA9; don&#146;t</p>'))
            ->toBe('AB&copy-12, A&#169-12, SKU&copy1;, Pen&notepad set & R&D © © © don’t');
    });
});
