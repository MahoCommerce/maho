<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * catalog_category.create and update copied every category attribute from the input, also path, level and
 * children_count. A caller could move a category without the permission of catalog_category.move.
 */
describe('the tree attributes in the legacy category API', function () {
    $stored = ['path' => '1/2/5', 'level' => 2, 'children_count' => 0, 'parent_id' => 2];
    $input = ['name' => 'Renamed', 'position' => 3, 'path' => '1/2/99/5', 'level' => 9, 'children_count' => 40, 'parent_id' => 99];

    beforeEach(function (): void {
        $this->attribute = function (string $code): Mage_Catalog_Model_Resource_Eav_Attribute {
            $attribute = $this->createPartialMock(Mage_Catalog_Model_Resource_Eav_Attribute::class, []);
            $attribute->setData(['attribute_code' => $code, 'backend_type' => 'static']);
            return $attribute;
        };
    });

    it('keeps the category in its place on update', function (string $class, bool $asObject) use ($stored, $input): void {
        $category = $this->createPartialMock(Mage_Catalog_Model_Category::class, ['getAttributes', 'validate', 'save']);
        $category->method('getAttributes')->willReturn(array_map(
            $this->attribute,
            ['name', 'position', 'path', 'level', 'children_count', 'parent_id'],
        ));
        $category->method('validate')->willReturn(true);
        $category->expects($this->once())->method('save')->willReturnSelf();
        $category->setData(['entity_id' => 5, 'name' => 'Shoes', 'position' => 1] + $stored);

        $subject = $this->createPartialMock($class, ['_initCategory']);
        $subject->method('_initCategory')->willReturn($category);

        expect($subject->update(5, $asObject ? (object) $input : $input))->toBeTrue()
            ->and($category->getData('name'))->toBe('Renamed')
            ->and($category->getData('position'))->toBe(3)
            ->and(array_intersect_key($category->getData(), $stored))->toBe($stored);
    })->with([
        'SOAP v1' => [Mage_Catalog_Model_Category_Api::class, false],
        'SOAP v2' => [Mage_Catalog_Model_Category_Api_V2::class, true],
    ]);

    it('does not let create() and update() write the tree attributes', function (string $code, bool $expected): void {
        $subject = new Mage_Catalog_Model_Category_Api();
        $method = new ReflectionMethod($subject, '_isAllowedAttributeForWrite');

        expect($method->invoke($subject, ($this->attribute)($code)))->toBe($expected);
    })->with([
        'path' => ['path', false],
        'level' => ['level', false],
        'children_count' => ['children_count', false],
        'parent_id' => ['parent_id', false],
        'entity_id' => ['entity_id', false],
        'name' => ['name', true],
        'position' => ['position', true],
        'is_active' => ['is_active', true],
    ]);
});
