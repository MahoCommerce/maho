<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('Mage_Adminhtml_Helper_Data::getScopePillHtml', function () {
    it('returns an empty string when it has no inherit checkbox and no scope label', function () {
        expect(Mage::helper('adminhtml')->getScopePillHtml())->toBe('');
    });

    it('renders a scope label alone', function () {
        expect(Mage::helper('adminhtml')->getScopePillHtml('', 'Store View'))
            ->toBe('<span class="scope-pill"><span class="scope-pill-scope">Store View</span></span>');
    });

    it('renders an inherit checkbox alone', function () {
        $inherit = '<label class="scope-pill-inherit"><input type="checkbox"><span>Use Default</span></label>';

        expect(Mage::helper('adminhtml')->getScopePillHtml($inherit))
            ->toBe('<span class="scope-pill">' . $inherit . '</span>');
    });

    it('renders an inherit checkbox and a scope label separated by a divider', function () {
        $inherit = '<label class="scope-pill-inherit"><input type="checkbox"><span>Use Default</span></label>';

        expect(Mage::helper('adminhtml')->getScopePillHtml($inherit, 'Website'))
            ->toBe(
                '<span class="scope-pill">' . $inherit
                . '<span class="scope-pill-divider"></span>'
                . '<span class="scope-pill-scope">Website</span></span>',
            );
    });

    it('escapes the scope label', function () {
        $html = Mage::helper('adminhtml')->getScopePillHtml('', '<b>Store & View</b>');

        expect($html)->toContain('&lt;b&gt;Store &amp; View&lt;/b&gt;')
            ->not->toContain('<b>');
    });
});
