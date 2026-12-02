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
describe('the Fixed Product Tax editor', function () {
    it('quotes each argument of addItem()', function (array $item, string $expected): void {
        $element = $this->createPartialMock(\Maho\Data\Form\Element\Text::class, ['getHtmlId']);
        $element->method('getHtmlId')->willReturn('fpt');
        $block = new Mage_Weee_Block_Renderer_Weee_Tax();
        $block->setElement($element);

        expect($block->getAddItemArguments($item))->toBe($expected);
    })->with([
        'stored row' => [
            ['website_id' => '1', 'country' => 'US', 'state' => '12', 'value' => '5'],
            "'fpt', '1', 'US', '12', '5.00'",
        ],
        'all regions' => [
            ['website_id' => '0', 'country' => 'DE', 'state' => '*', 'value' => '0.5'],
            "'fpt', '0', 'DE', '*', '0.50'",
        ],
        'quote in state' => [
            ['website_id' => '0', 'country' => 'US', 'state' => "'-alert(1)-'", 'value' => '5'],
            "'fpt', '0', 'US', '\\'-alert(1)-\\'', '5.00'",
        ],
        'script end tag in state' => [
            ['website_id' => '0', 'country' => 'US', 'state' => '</script><script>alert(1)</script>', 'value' => '5'],
            "'fpt', '0', 'US', '<\\/script><script>alert(1)<\\/script>', '5.00'",
        ],
        'quote in country and website ID' => [
            ['website_id' => "0'-alert(1)-'", 'country' => "U'S", 'state' => '*', 'value' => '5'],
            "'fpt', '0', 'U\\'S', '*', '5.00'",
        ],
        'missing values' => [[], "'fpt', '0', '', '', '0.00'"],
    ]);
});

describe('the Fixed Product Tax backend', function () {
    $row = ['website_id' => '0', 'country' => 'US', 'state' => '12', 'price' => '5.00', 'delete' => ''];

    beforeEach(function (): void {
        $attribute = Mage::getModel('catalog/resource_eav_attribute');
        $attribute->setAttributeCode('fpt');
        $this->backend = Mage::getModel('weee/attribute_backend_weee_tax');
        $this->backend->setAttribute($attribute);
        $this->product = fn(array $rows): Mage_Catalog_Model_Product => Mage::getModel('catalog/product')->setData('fpt', $rows);
    });

    it('accepts the rows that the editor posts', function (array $tax): void {
        $product = ($this->product)([$tax]);

        expect($this->backend->validate($product))->toBe($this->backend)
            ->and($this->backend->beforeSave($product))->toBe($this->backend);
    })->with([
        'region ID' => [$row],
        'all regions' => [['state' => '*'] + $row],
        'empty state' => [['state' => ''] + $row],
        'no state' => [array_diff_key($row, ['state' => true])],
        'state 0' => [['state' => '0'] + $row],
        'integers' => [['website_id' => 1, 'state' => 12] + $row],
        'deleted row' => [['state' => "'-alert(1)-'", 'delete' => '1'] + $row],
        'row without price' => [['state' => "'-alert(1)-'", 'price' => ''] + $row],
        'row without country' => [['state' => "'-alert(1)-'", 'country' => ''] + $row],
    ]);

    $invalid = [
        'script in state' => [['state' => "'-alert(1)-'"] + $row],
        'region code' => [['state' => 'CA'] + $row],
        'negative region ID' => [['state' => '-12'] + $row],
        'array state' => [['state' => ['12']] + $row],
        'script in website ID' => [['website_id' => "0'-alert(1)-'"] + $row],
        'missing website ID' => [array_diff_key($row, ['website_id' => true])],
        'array country' => [['country' => ['US']] + $row],
        'row that is not an array' => ['row'],
    ];

    it('refuses other rows in validate()', function (mixed $tax): void {
        expect(fn() => $this->backend->validate(($this->product)([$tax])))
            ->toThrow(Mage_Core_Exception::class, 'A Fixed Product Tax row has an invalid website, country or state.');
    })->with($invalid);

    it('refuses other rows in beforeSave(), for a save without validate()', function (mixed $tax): void {
        expect(fn() => $this->backend->beforeSave(($this->product)([$tax])))
            ->toThrow(Mage_Core_Exception::class, 'A Fixed Product Tax row has an invalid website, country or state.');
    })->with($invalid);

    it('does not check the rows that did not change after the load', function (): void {
        $rows = [['website_id' => '0', 'country' => 'US', 'state' => 'CA', 'price' => '5.00']];
        $product = $this->createPartialMock(Mage_Catalog_Model_Product::class, ['getOrigData']);
        $product->method('getOrigData')->willReturn($rows);
        $product->setData('fpt', $rows);

        expect($this->backend->validate($product))->toBe($this->backend)
            ->and($this->backend->beforeSave($product))->toBe($this->backend);
    });
});
