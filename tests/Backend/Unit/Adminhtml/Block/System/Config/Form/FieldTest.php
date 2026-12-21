<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('Mage_Adminhtml_Block_System_Config_Form_Field::render', function () {
    it('renders the Use Default checkbox and the scope label in one scope pill', function () {
        $element = new Maho\Data\Form\Element\Text([
            'html_id' => 'f',
            'name' => 'groups[g][fields][f][value]',
            'label' => 'Field',
            'scope' => true,
            'scope_label' => 'Store View',
            'can_use_default_value' => true,
            'inherit' => 1,
        ]);
        $element->setForm(new Maho\Data\Form());

        $html = Mage::app()->getLayout()->createBlock('adminhtml/system_config_form_field')->render($element);

        expect($html)
            ->toContain('<div class="config-use-default"><span class="scope-pill"><label class="scope-pill-inherit">')
            ->toContain('name="groups[g][fields][f][inherit]"')
            ->toContain('<span>Use Default</span></label>')
            ->toContain('<span class="scope-pill-divider"></span><span class="scope-pill-scope">Store View</span></span></div>')
            ->not->toContain('config-scope-group');
    });

    it('puts the Use Website label and the default value, escaped once, in the title of the scope pill label', function () {
        $element = new Maho\Data\Form\Element\Text([
            'html_id' => 'f',
            'name' => 'groups[g][fields][f][value]',
            'label' => 'Field',
            'can_use_website_value' => true,
            'default_value' => 'Yes & No',
        ]);
        $element->setForm(new Maho\Data\Form());

        $html = Mage::app()->getLayout()->createBlock('adminhtml/system_config_form_field')->render($element);

        expect($html)
            ->toContain('<label class="scope-pill-inherit" title="Yes &amp; No">')
            ->toContain('<span>Use Website</span></label>');
    });
});
