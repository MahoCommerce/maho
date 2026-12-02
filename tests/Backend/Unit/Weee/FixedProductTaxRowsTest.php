<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The product editor printed the country and the state of each Fixed Product Tax row into a JavaScript string, and
 * the API stored any string in them.
 */
it('escapes the stored rows in the script of the editor', function (): void {
    Mage::getDesign()->setArea('adminhtml')->setPackageName('default')->setTheme('default');
    $element = $this->createPartialMock(\Maho\Data\Form\Element\Text::class, ['getHtmlId', 'getName']);
    $element->method('getHtmlId')->willReturn('fpt');
    $element->method('getName')->willReturn('fpt');
    $block = $this->getMockBuilder(Mage_Weee_Block_Renderer_Weee_Tax::class)
        ->onlyMethods(['getValues', 'getWebsites', 'getCountries', 'isMultiWebsites', 'getAddButtonHtml'])
        ->getMock();
    $block->method('getValues')->willReturn([
        ['website_id' => "0'-alert(1)-'", 'country' => "U'S", 'state' => '</script><script>alert(1)</script>', 'value' => '5'],
    ]);
    $block->method('getWebsites')->willReturn([]);
    $block->method('getCountries')->willReturn([]);
    $block->method('isMultiWebsites')->willReturn(false);
    $block->method('getAddButtonHtml')->willReturn('');
    $block->setLayout(Mage::app()->getLayout())->setArea('adminhtml');
    $block->setElement($element)->setTemplate('weee/renderer/tax.phtml');

    expect($block->toHtml())
        ->toContain("weeeTaxControl.addItem('fpt', '0', 'U\\'S', '<\\/script><script>alert(1)<\\/script>', '5.00');")
        ->not->toContain('</script><script>alert(1)');
});
