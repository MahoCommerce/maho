<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Widget
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * @return array<string, mixed>
 */
function pageGroupEntitiesPost(mixed $entities): array
{
    return [
        'page_group' => 'all_products',
        'all_products' => ['for' => 'specific', 'entities' => $entities, 'block' => 'content', 'template' => ''],
    ];
}

describe('entity IDs of a widget page group', function (): void {
    it('normalizes a list of IDs', function (mixed $entities, string $expected): void {
        $instance = Mage::getModel('widget/widget_instance');

        expect($instance->normalizeEntityIds($entities))->toBe($expected)
            ->and($instance->validatePageGroup(pageGroupEntitiesPost($entities))['entities'])->toBe($expected);
    })->with([
        'list with spaces' => [' 1, 2 ,3 ', '1,2,3'],
        'one ID' => ['7', '7'],
        'integer' => [5, '5'],
        'empty' => ['', ''],
    ]);

    it('refuses a value that is not a list of IDs', function (mixed $entities): void {
        $instance = Mage::getModel('widget/widget_instance');

        expect($instance->normalizeEntityIds($entities))->toBeNull()
            ->and(fn() => $instance->validatePageGroup(pageGroupEntitiesPost($entities)))
            ->toThrow(Mage_Core_Exception::class);
    })->with([
        'markup' => ['1"><img src=x onerror=alert(1)>'],
        'letters' => ['1,a'],
        'array' => [[1, 2]],
        'negative' => [-1],
    ]);

    it('escapes stored entity IDs and casts the page ID in the editor', function (): void {
        $instance = Mage::getModel('widget/widget_instance');
        $instance->setPageGroups([[
            'page_id' => '3"><img src=x onerror=alert(1)>',
            'page_group' => 'all_products',
            'block_reference' => 'content',
            'page_for' => 'specific',
            'layout_handle' => 'catalog_product_view',
            'entities' => '1"><img src=x onerror=alert(2)>',
            'page_template' => '',
        ]]);
        $block = new Mage_Widget_Block_Adminhtml_Widget_Instance_Edit_Tab_Main_Layout();
        $block->setWidgetInstance($instance);

        $pageGroup = $block->getPageGroups()[0];

        expect($pageGroup['page_id'])->toBe(3)
            ->and($pageGroup['all_products_entities'])->toBe('1&quot;&gt;&lt;img src=x onerror=alert(2)&gt;');
    });
});
