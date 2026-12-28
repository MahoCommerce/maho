<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

const SORTED_ATTRIBUTES_SET = 4;

/**
 * @param array<string, ?array{group_sort: int|string, sort: int|string}> $positions the position in the set by attribute
 *     code, or null for an attribute of another set
 */
function sortedAttributesResource(array $positions): Mage_Catalog_Model_Resource_Product
{
    $resource = Mage::getResourceModel('catalog/product')->unsetAttributes();
    foreach ($positions as $code => $position) {
        $resource->addAttribute(new Mage_Catalog_Model_Resource_Eav_Attribute([
            'attribute_code' => $code,
            'backend_type' => Mage_Eav_Model_Entity_Attribute_Abstract::TYPE_STATIC,
            'attribute_set_info' => $position === null
                ? [SORTED_ATTRIBUTES_SET + 1 => ['group_id' => 1, 'group_sort' => 1, 'sort' => 1]]
                : [SORTED_ATTRIBUTES_SET => ['group_id' => 1] + $position],
        ]));
    }
    return $resource;
}

it('sorts by the position of the group, then by the position in the group', function (): void {
    $resource = sortedAttributesResource([
        'last' => ['group_sort' => '10', 'sort' => '1'],
        'second' => ['group_sort' => '2', 'sort' => '10'],
        'other_set' => null,
        'first' => ['group_sort' => '2', 'sort' => '9'],
        'same_as_second' => ['group_sort' => '2', 'sort' => '10'],
    ]);
    $resource->addAttribute(new Mage_Catalog_Model_Resource_Eav_Attribute([
        'attribute_code' => 'no_set_info',
        'backend_type' => Mage_Eav_Model_Entity_Attribute_Abstract::TYPE_STATIC,
    ]));

    expect(array_keys($resource->getSortedAttributes(SORTED_ATTRIBUTES_SET)))
        ->toBe(['no_set_info', 'first', 'second', 'same_as_second', 'last']);
});
