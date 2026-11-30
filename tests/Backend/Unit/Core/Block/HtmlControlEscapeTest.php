<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The name, the id, the class and the title of a select or a date input can come from stored data, such as the code
 * of an attribute, so the blocks escape them (GHSA-9qmw-3wvr-72c4).
 */

const HTML_CONTROL_ATTRIBUTE_BREAKOUT = 'code" onfocus="alert(1)" autofocus="';
const HTML_CONTROL_TAG_BREAKOUT = 'code"><script>alert(1)</script>';

function htmlControlBlock(string $type): Mage_Core_Block_Abstract
{
    $block = Mage::app()->getLayout()->createBlock($type);
    $block->addData(['name' => 'name', 'id' => 'id', 'class' => 'input-text', 'title' => 'Title']);
    if ($block instanceof Mage_Core_Block_Html_Select) {
        $block->setOptions([['value' => '1', 'label' => 'One']]);
    }
    return $block;
}

it('escapes the attributes of a select', function (string $field): void {
    $block = htmlControlBlock('core/html_select')->setData($field, HTML_CONTROL_ATTRIBUTE_BREAKOUT);
    $html = $block->toHtml();

    $block->setData($field, HTML_CONTROL_TAG_BREAKOUT);
    $tagHtml = $block->toHtml();

    expect($html)->not->toContain(HTML_CONTROL_ATTRIBUTE_BREAKOUT)
        ->and($html)->toContain('code&quot; onfocus=&quot;alert(1)&quot; autofocus=&quot;')
        ->and($tagHtml)->not->toContain('<script>')
        ->and($tagHtml)->toContain('code&quot;&gt;&lt;script&gt;');
})->with(['name', 'id', 'class', 'title']);

it('escapes the attributes of a date input', function (string $field): void {
    $html = htmlControlBlock('core/html_date')->setData($field, HTML_CONTROL_ATTRIBUTE_BREAKOUT)->toHtml();

    expect($html)->not->toContain(HTML_CONTROL_ATTRIBUTE_BREAKOUT)
        ->and($html)->toContain('code&quot; onfocus=&quot;alert(1)&quot; autofocus=&quot;');
})->with(['name', 'id', 'class']);

it('keeps plain values and values that are already escaped in a select', function (): void {
    $html = htmlControlBlock('core/html_select')->addData([
        'name' => 'billing[region_id]',
        'id' => 'billing:region_id',
        'class' => 'required-entry validate-state',
        'title' => 'Tom &amp; Jerry',
    ])->toHtml();

    expect($html)->toStartWith('<select name="billing[region_id]" id="billing:region_id" class="required-entry validate-state" title="Tom &amp; Jerry" >');
});
