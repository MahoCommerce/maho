<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\MahoBackendTestCase;

uses(MahoBackendTestCase::class);

function formContainerTestInstance(): Mage_Adminhtml_Block_Widget_Form_Container
{
    return new class extends Mage_Adminhtml_Block_Widget_Form_Container {
        public function __construct()
        {
            $this->_blockGroup = 'adminhtml';
            $this->_controller = 'cms_page';
            $this->_mode = 'edit';
            parent::__construct();
        }
    };
}

it('keeps an explicitly provided form child when preparing the layout', function (): void {
    $container = formContainerTestInstance();
    $marker = new Mage_Core_Block_Text();
    $marker->setText('marker');
    $container->setChild('form', $marker);

    $container->setLayout(Mage::app()->getLayout());

    expect($container->getChild('form'))->toBe($marker);
});

it('creates the default form child when none is provided', function (): void {
    $container = formContainerTestInstance();

    $container->setLayout(Mage::app()->getLayout());

    expect($container->getChild('form'))->toBeInstanceOf(Mage_Adminhtml_Block_Cms_Page_Edit_Form::class);
});
