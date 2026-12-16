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
        ->and($loaded->getFilterSort())->toBe('name')
        ->and($loaded->getFilterDisplay())->toBe('checkbox');
});

it('refuses an unknown filter logic', function (): void {
    $attribute = layerFilterAttributeNew('pest_layer_Operation')->setFilterOperation('xor');

    expect(layerFilterMessages($attribute))->toContain('The filter logic must be "or", "and" or "not".');
});

it('refuses Every Selected Value without the multiple selection flag', function (): void {
    $attribute = layerFilterAttributeNew('pest_layer_And')
        ->setFilterOperation('and')
        ->setIsFilterableMultiple(0);

    expect(layerFilterMessages($attribute))
        ->toContain('Every Selected Value requires Allow Multiple Selections in Layered Navigation.');
});

it('refuses checkboxes without the multiple selection flag', function (): void {
    $attribute = layerFilterAttributeNew('pest_layer_Checkbox')
        ->setFilterDisplay('checkbox')
        ->setIsFilterableMultiple(0);

    expect(layerFilterMessages($attribute))
        ->toContain('Checkboxes require Allow Multiple Selections in Layered Navigation.');
});

it('accepts Exclude Selected Values without the multiple selection flag', function (): void {
    $attribute = layerFilterAttributeNew('pest_layer_Reverse')
        ->setFilterOperation('not')
        ->setFilterDisplay('list')
        ->setIsFilterableMultiple(0);
    $fields = array_column($attribute->getValidationErrors()->getErrors(), 'field');

    expect($fields)->not->toContain('filter_operation')
        ->and($fields)->not->toContain('filter_display');
});

it('keeps Exclude Selected Values when only the multiple selection flag turns off', function (): void {
    $attribute = layerFilterAttributeNew('pest_layer_KeepNot')->setFilterOperation('not');
    $attribute->save();

    $loaded = Mage::getModel('catalog/resource_eav_attribute')->load($attribute->getId());
    $loaded->setIsFilterableMultiple(0)->save();
    $reloaded = Mage::getModel('catalog/resource_eav_attribute')->load($attribute->getId());

    expect($reloaded->getFilterOperation())->toBe('not');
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
