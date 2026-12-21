<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('Mage_Adminhtml_Helper_Data::getScopePillHtml', function () {
    it('returns an empty string when it has no checkbox and no scope label', function () {
        expect(Mage::helper('adminhtml')->getScopePillHtml())->toBe('');
    });

    it('renders a scope label alone', function () {
        expect(Mage::helper('adminhtml')->getScopePillHtml('', 'Store View'))
            ->toBe('<span class="scope-pill"><span class="scope-pill-scope">Store View</span></span>');
    });

    it('puts a checkbox in a label with the Use Default text', function () {
        expect(Mage::helper('adminhtml')->getScopePillHtml('<input type="checkbox" id="a">', checkboxId: 'a'))
            ->toBe(
                '<span class="scope-pill"><label class="scope-pill-inherit" for="a">'
                . '<input type="checkbox" id="a"><span>Use Default</span></label></span>',
            );
    });

    it('separates the checkbox and the scope label with a divider', function () {
        expect(Mage::helper('adminhtml')->getScopePillHtml('<input type="checkbox">', 'Website'))
            ->toBe(
                '<span class="scope-pill"><label class="scope-pill-inherit"><input type="checkbox"><span>Use Default</span></label>'
                . '<span class="scope-pill-divider"></span>'
                . '<span class="scope-pill-scope">Website</span></span>',
            );
    });

    it('writes the label text and the title that the caller gives', function () {
        expect(Mage::helper('adminhtml')->getScopePillHtml('<input type="checkbox">', checkboxLabel: 'Use Website', title: 'Yes'))
            ->toBe(
                '<span class="scope-pill"><label class="scope-pill-inherit" title="Yes">'
                . '<input type="checkbox"><span>Use Website</span></label></span>',
            );
    });

    it('escapes the scope label, the label text and the title', function () {
        $html = Mage::helper('adminhtml')->getScopePillHtml(
            '<input type="checkbox">',
            '<b>Store & View</b>',
            checkboxLabel: '<i>Label</i>',
            title: '"x" & <y>',
        );

        expect($html)
            ->toContain('&lt;b&gt;Store &amp; View&lt;/b&gt;')
            ->toContain('<span>&lt;i&gt;Label&lt;/i&gt;</span>')
            ->toContain('title="&quot;x&quot; &amp; &lt;y&gt;"')
            ->not->toContain('<b>')
            ->not->toContain('<i>');
    });
});
