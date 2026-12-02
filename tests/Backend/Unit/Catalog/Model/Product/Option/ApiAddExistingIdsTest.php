<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * @param array<int|string, mixed> $data
 * @return string[]
 */
function productOptionApiIdKeys(array $data, string $path = ''): array
{
    $found = [];
    foreach ($data as $key => $value) {
        if (in_array($key, ['option_id', 'option_type_id', 'value_id'], true)) {
            $found[] = $path . $key;
        }
        if (is_array($value)) {
            $found = [...$found, ...productOptionApiIdKeys($value, $path . $key . '.')];
        }
    }
    return $found;
}

function productOptionApiToObjects(mixed $value): mixed
{
    if (!is_array($value)) {
        return $value;
    }
    $value = array_map(productOptionApiToObjects(...), $value);
    return array_is_list($value) ? $value : (object) $value;
}

describe('Mage_Catalog_Model_Product_Option_Api::add()', function () {
    beforeEach(function (): void {
        $this->saved = null;
        $this->subject = function (string $class) {
            $subject = $this->createPartialMock($class, ['_getProduct', '_saveProductCustomOption']);
            $subject->method('_getProduct')->willReturn($this->createPartialMock(Mage_Catalog_Model_Product::class, []));
            $subject->expects($this->once())
                ->method('_saveProductCustomOption')
                ->willReturnCallback(function ($product, array $data): void {
                    $this->saved = $data;
                });
            return $subject;
        };
    });

    $options = [
        'select option copied from info() with value_id rows' => [[
            'title' => 'Size',
            'type' => 'drop_down',
            'option_id' => 7,
            'additional_fields' => [
                ['value_id' => 11, 'title' => 'S', 'price' => 1, 'price_type' => 'fixed', 'is_delete' => '1'],
                ['value_id' => 11, 'title' => 'M', 'price' => 2, 'price_type' => 'fixed'],
                ['option_type_id' => 12, 'title' => 'L', 'price' => 3, 'price_type' => 'fixed'],
            ],
        ], 3],
        'text option with option_id in additional_fields' => [[
            'title' => 'Engraving',
            'type' => 'field',
            'additional_fields' => [
                ['option_id' => 7, 'price' => 1, 'price_type' => 'fixed', 'max_characters' => 10],
            ],
        ], 0],
        'text option with nested values rows in additional_fields' => [[
            'title' => 'Engraving',
            'type' => 'field',
            'additional_fields' => [
                ['price' => 1, 'price_type' => 'fixed', 'values' => [['option_type_id' => 14, 'value_id' => 14, 'title' => 'X']]],
            ],
        ], 0],
        'date option with option_id and values in additional_fields' => [[
            'title' => 'Delivery date',
            'type' => 'date',
            'additional_fields' => [
                ['option_id' => 7, 'price' => 0, 'values' => [['value_id' => 11, 'option_type_id' => 12, 'option_id' => 7]]],
            ],
        ], 0],
        'select option with values rows' => [[
            'title' => 'Color',
            'type' => 'drop_down',
            'additional_fields' => [['title' => 'Red', 'price' => 0, 'price_type' => 'fixed']],
            'values' => [['option_type_id' => 13, 'title' => 'Blue', 'is_delete' => '1']],
        ], 2],
    ];

    it('drops the IDs of existing options and values', function (array $data, int $expectedRows): void {
        expect(($this->subject)(Mage_Catalog_Model_Product_Option_Api::class)->add('1', $data))->toBeTrue()
            ->and(productOptionApiIdKeys($this->saved))->toBe([])
            ->and($this->saved['values'] ?? [])->toHaveCount($expectedRows)
            ->and($this->saved['title'])->toBe($data['title']);
    })->with($options);

    it('takes only the known keys of additional_fields for a text option', function (): void {
        ($this->subject)(Mage_Catalog_Model_Product_Option_Api::class)->add('1', [
            'title' => 'Engraving',
            'type' => 'field',
            'additional_fields' => [[
                'price' => '1.5',
                'price_type' => 'fixed',
                'sku' => 'ENG',
                'max_characters' => '10',
                'title' => 'Renamed',
                'is_delete' => '1',
                'previous_type' => 'drop_down',
                'product_id' => '99',
            ]],
        ]);

        expect(array_diff_key($this->saved, ['additional_fields' => true]))->toBe([
            'title' => 'Engraving',
            'type' => 'field',
            'price' => '1.5',
            'price_type' => 'fixed',
            'sku' => 'ENG',
            'max_characters' => '10',
        ]);
    });

    it('drops the IDs of existing options and values in SOAP v2', function (array $data, int $expectedRows): void {
        expect(($this->subject)(Mage_Catalog_Model_Product_Option_Api_V2::class)->add('1', productOptionApiToObjects($data)))->toBeTrue()
            ->and(productOptionApiIdKeys($this->saved))->toBe([])
            ->and($this->saved['values'] ?? [])->toHaveCount($expectedRows);
    })->with($options);
});

describe('Mage_Catalog_Model_Product_Option_Value_Api::add()', function () {
    it('saves the rows without the IDs of existing values', function (): void {
        $rows = [['option_type_id' => 12, 'title' => 'M', 'is_delete' => '1']];

        $subject = $this->createPartialMock(Mage_Catalog_Model_Product_Option_Value_Api::class, ['_prepareOption', '_removeExistingIds']);
        $subject->method('_prepareOption')->willReturn($this->createMock(Mage_Catalog_Model_Product_Option::class));
        $subject->expects($this->once())->method('_removeExistingIds')->with($rows)->willReturn([]);

        expect($subject->add('3', $rows))->toBeTrue();
    });

    it('removes option_type_id and value_id from each row', function (mixed $rows, mixed $expected): void {
        $subject = new Mage_Catalog_Model_Product_Option_Value_Api();
        expect((new ReflectionMethod($subject, '_removeExistingIds'))->invoke($subject, $rows))->toBe($expected);
    })->with([
        'rows with IDs' => [
            [
                ['option_type_id' => 12, 'title' => 'M', 'is_delete' => '1'],
                ['value_id' => 13, 'title' => 'L', 'price' => 1],
                ['title' => 'XL'],
            ],
            [
                ['title' => 'M', 'is_delete' => '1'],
                ['title' => 'L', 'price' => 1],
                ['title' => 'XL'],
            ],
        ],
        'input that is not an array' => ['x', 'x'],
    ]);
});
