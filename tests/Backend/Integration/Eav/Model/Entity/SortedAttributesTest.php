<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

const SORTED_ATTRIBUTES_SET = 4;

/** Counts how many times the sort reads the data of an attribute. */
class SortedAttributesProbe extends Mage_Catalog_Model_Resource_Eav_Attribute
{
    public static int $reads = 0;

    #[\Override]
    public function getData(array|string|int|false|null $key = '', string|int|bool|null $index = null): mixed
    {
        self::$reads++;
        return parent::getData($key, $index);
    }
}

/**
 * @param array<string, ?array{group_sort: int|string, sort: int|string}> $positions the position in the set by attribute
 *     code, or null for an attribute of another set
 */
function sortedAttributesResource(array $positions): Mage_Catalog_Model_Resource_Product
{
    $resource = Mage::getResourceModel('catalog/product')->unsetAttributes();
    foreach ($positions as $code => $position) {
        $resource->addAttribute(new SortedAttributesProbe([
            'attribute_code' => $code,
            'backend_type' => Mage_Eav_Model_Entity_Attribute_Abstract::TYPE_STATIC,
            'attribute_set_info' => $position === null
                ? [SORTED_ATTRIBUTES_SET + 1 => ['group_id' => 1, 'group_sort' => 1, 'sort' => 1]]
                : [SORTED_ATTRIBUTES_SET => ['group_id' => 1] + $position],
        ]));
    }
    return $resource;
}

it('sorts by the position of the group, then by the position in the group', function () {
    $resource = sortedAttributesResource([
        'last' => ['group_sort' => '10', 'sort' => '1'],
        'second' => ['group_sort' => '2', 'sort' => '10'],
        'other_set' => null,
        'first' => ['group_sort' => '2', 'sort' => '9'],
        'same_as_second' => ['group_sort' => '2', 'sort' => '10'],
    ]);
    $resource->addAttribute(new SortedAttributesProbe([
        'attribute_code' => 'no_set_info',
        'backend_type' => Mage_Eav_Model_Entity_Attribute_Abstract::TYPE_STATIC,
    ]));

    expect(array_keys($resource->getSortedAttributes(SORTED_ATTRIBUTES_SET)))
        ->toBe(['no_set_info', 'first', 'second', 'same_as_second', 'last']);
});

it('reads each attribute the same number of times in a small and in a large set', function () {
    $reads = function (int $count): int {
        mt_srand(1);
        $positions = [];
        for ($i = 0; $i < $count; $i++) {
            $positions["attribute_{$i}"] = ['group_sort' => mt_rand(1, 10), 'sort' => mt_rand(1, 100)];
        }
        $resource = sortedAttributesResource($positions);
        SortedAttributesProbe::$reads = 0;
        expect($resource->getSortedAttributes(SORTED_ATTRIBUTES_SET))->toHaveCount($count);
        return SortedAttributesProbe::$reads;
    };

    expect($reads(200))->toBe(4 * $reads(50));
});
