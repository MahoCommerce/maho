<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function layerFilterAttributeNew(string $code): Mage_Catalog_Model_Resource_Eav_Attribute
{
    /** @var Mage_Catalog_Model_Resource_Eav_Attribute $attribute */
    $attribute = Mage::getService('eav/attribute')->newAttribute(Mage_Catalog_Model_Product::ENTITY);

    return $attribute->addData([
        'attribute_code' => $code,
        'frontend_input' => 'select',
        'backend_type' => 'int',
        'source_model' => 'eav/entity_attribute_source_table',
        'is_user_defined' => 1,
        'is_filterable' => 1,
        'is_filterable_multiple' => 1,
        'filter_operation' => 'and',
        'filter_reverse' => 0,
        'filter_sort' => 'name',
        'filter_display' => 'checkbox',
    ]);
}

function layerFilterAttributeCleanup(): void
{
    $attributes = Mage::getResourceModel('catalog/product_attribute_collection')
        ->addFieldToFilter('attribute_code', ['like' => 'pest_layer_%']);
    foreach ($attributes as $attribute) {
        $attribute->delete();
    }
}

function layerFilterMessages(Mage_Catalog_Model_Resource_Eav_Attribute $attribute): array
{
    return array_column($attribute->getValidationErrors()->getErrors(), 'message');
}

beforeEach(function (): void {
    layerFilterAttributeCleanup();
});

afterEach(function (): void {
    layerFilterAttributeCleanup();
});

it('saves and reloads the layered navigation settings', function (): void {
    $attribute = layerFilterAttributeNew('pest_layer_Save');
    $attribute->save();

    $loaded = Mage::getModel('catalog/resource_eav_attribute')->load($attribute->getId());

    expect($loaded->getFilterOperation())->toBe('and')
        ->and($loaded->getFilterReverse())->toBeFalse()
        ->and($loaded->getFilterSort())->toBe('name')
        ->and($loaded->getFilterDisplay())->toBe('checkbox');
});

it('refuses an unknown filter logic', function (): void {
    $attribute = layerFilterAttributeNew('pest_layer_Operation')->setFilterOperation('xor');

    expect(layerFilterMessages($attribute))->toContain('The filter logic must be "or" or "and".');
});

it('refuses AND without the multiple selection flag', function (): void {
    $attribute = layerFilterAttributeNew('pest_layer_And')
        ->setFilterOperation('and')
        ->setIsFilterableMultiple(0);

    expect(layerFilterMessages($attribute))
        ->toContain('Logical AND requires Allow Multiple Selections in Layered Navigation.');
});

it('refuses checkboxes without the multiple selection flag', function (): void {
    $attribute = layerFilterAttributeNew('pest_layer_Checkbox')
        ->setFilterDisplay('checkbox')
        ->setIsFilterableMultiple(0);

    expect(layerFilterMessages($attribute))
        ->toContain('Checkboxes require Allow Multiple Selections in Layered Navigation.');
});

it('refuses excluding and AND together', function (): void {
    $attribute = layerFilterAttributeNew('pest_layer_Reverse')
        ->setFilterReverse(true)
        ->setFilterOperation('and');

    expect(layerFilterMessages($attribute))
        ->toContain('You cannot use Exclude Selected Values with Logical AND.');
});

it('resets Filter Logic and Filter Display when only the multiple selection flag turns off', function (): void {
    $attribute = layerFilterAttributeNew('pest_layer_Reset');
    $attribute->save();

    $loaded = Mage::getModel('catalog/resource_eav_attribute')->load($attribute->getId());
    $loaded->setIsFilterableMultiple(0);

    expect(layerFilterMessages($loaded))->toBe([]);

    $loaded->save();
    $reloaded = Mage::getModel('catalog/resource_eav_attribute')->load($attribute->getId());

    expect($reloaded->getFilterOperation())->toBe('or')
        ->and($reloaded->getFilterDisplay())->toBe('list');
});
