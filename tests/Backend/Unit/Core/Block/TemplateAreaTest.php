<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

const TEMPLATE_AREA_TEST_DESIGN_KEY = '_singleton/core/design_package';

function useTemplateAreaTestDesign(string $area): void
{
    $design = Mage::getModel('core/design_package');
    if ($area === Mage_Core_Model_App_Area::AREA_ADMINHTML) {
        $design->setArea($area)->setPackageName('default')->setTheme('default');
    } else {
        $design->setArea($area);
    }
    Mage::unregister(TEMPLATE_AREA_TEST_DESIGN_KEY);
    Mage::register(TEMPLATE_AREA_TEST_DESIGN_KEY, $design);
}

beforeEach(function (): void {
    $this->design = Mage::getDesign();
    $this->block = Mage::app()->getLayout()->createBlock('core/template');
});

afterEach(function (): void {
    Mage::unregister(TEMPLATE_AREA_TEST_DESIGN_KEY);
    Mage::register(TEMPLATE_AREA_TEST_DESIGN_KEY, $this->design);
});

it('does not render an admin template outside the admin', function (string $area) {
    useTemplateAreaTestDesign(Mage_Core_Model_App_Area::AREA_FRONTEND);
    $this->block->setTemplate('widget/tabs.phtml')->setData('area', $area);

    expect((string) $this->block->getTemplateFile())->not->toContain(DS . 'adminhtml' . DS);
})->with([
    'admin area' => ['adminhtml'],
    'admin area in upper case' => ['ADMINHTML'],
    'relative path' => ['./adminhtml'],
    'parent directory' => ['frontend/../adminhtml'],
]);

it('renders an admin template in the admin', function () {
    useTemplateAreaTestDesign(Mage_Core_Model_App_Area::AREA_ADMINHTML);
    $this->block->setTemplate('widget/tabs.phtml')->setData('area', Mage_Core_Model_App_Area::AREA_ADMINHTML);

    expect((string) $this->block->getTemplateFile())->toEndWith('adminhtml' . DS . 'default' . DS . 'default' . DS . 'template' . DS . 'widget' . DS . 'tabs.phtml');
});

it('renders a storefront template in the admin when the block names the storefront area', function () {
    useTemplateAreaTestDesign(Mage_Core_Model_App_Area::AREA_ADMINHTML);
    $this->block->setTemplate('page/1column.phtml')->setData('area', Mage_Core_Model_App_Area::AREA_FRONTEND);

    expect((string) $this->block->getTemplateFile())->toContain(DS . 'frontend' . DS);
});
