<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('keeps the form that a subclass sets before it prepares the layout of the parent', function () {
    $container = new class extends Mage_Adminhtml_Block_Widget_Form_Container {
        protected string $_controller = 'cms_page';

        #[\Override]
        protected function _prepareLayout(): static
        {
            $this->setChild('form', $this->getLayout()->createBlock('core/text')->setText('custom form'));
            return parent::_prepareLayout();
        }
    };

    Mage::app()->getLayout()->createBlock($container, 'form_container_test');

    expect($container->getChild('form'))->toBeInstanceOf(Mage_Core_Block_Text::class)
        ->and($container->getFormHtml())->toBe('custom form');
});

it('gives the layout of the container to a form that a caller set without a layout', function () {
    $container = new class extends Mage_Adminhtml_Block_Widget_Form_Container {
        protected string $_controller = 'cms_page';
    };
    $form = new Mage_Core_Block_Text();
    $container->setChild('form', $form);

    $layout = Mage::app()->getLayout();
    $layout->createBlock($container, 'form_container_test');

    expect($container->getChild('form'))->toBe($form)
        ->and($form->getLayout())->toBe($layout);
});
