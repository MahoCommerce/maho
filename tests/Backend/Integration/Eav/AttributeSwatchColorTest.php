<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function swatchColorAttribute(): Mage_Catalog_Model_Resource_Eav_Attribute
{
    $attribute = Mage::getModel('catalog/resource_eav_attribute')->addData([
        'entity_type_id' => (int) Mage::getSingleton('eav/config')->getEntityType(Mage_Catalog_Model_Product::ENTITY)->getId(),
        'attribute_code' => 'pest_swatch_' . substr(uniqid(), -5),
        'backend_type' => 'int',
        'frontend_input' => 'select',
        'frontend_label' => 'Pest Swatch',
        'is_user_defined' => 1,
        'option' => ['value' => ['option_0' => [0 => 'Red']]],
    ]);
    return $attribute->save();
}

function swatchColorOptionId(Mage_Catalog_Model_Resource_Eav_Attribute $attribute): int
{
    return (int) Mage::getResourceModel('eav/entity_attribute_option_collection')
        ->setAttributeFilter((int) $attribute->getId())
        ->getFirstItem()
        ->getId();
}

function swatchColorSave(Mage_Catalog_Model_Resource_Eav_Attribute $attribute, int $optionId, string $swatch): void
{
    $attribute->setOption([
        'value' => [$optionId => [0 => 'Red']],
        'swatch' => [$optionId => $swatch],
    ])->save();
}

function swatchColorStored(int $optionId): ?string
{
    return Mage::getModel('eav/entity_attribute_option')->setId($optionId)->getSwatchValue();
}

function swatchColorCleanup(): void
{
    $collection = Mage::getResourceModel('catalog/product_attribute_collection')
        ->addFieldToFilter('main_table.attribute_code', ['like' => 'pest_swatch_%']);
    foreach ($collection as $attribute) {
        Mage::getModel('catalog/resource_eav_attribute')->load($attribute->getId())->delete();
    }
    Mage::getSingleton('eav/config')->clear();
}

beforeEach(function (): void {
    swatchColorCleanup();
});

afterEach(function (): void {
    swatchColorCleanup();
    Mage::unregister('entity_attribute');
});

it('stores a hex color as posted', function (string $posted): void {
    $attribute = swatchColorAttribute();
    $optionId = swatchColorOptionId($attribute);

    swatchColorSave($attribute, $optionId, $posted);

    expect(swatchColorStored($optionId))->toBe($posted);
})->with([
    '#ff0000',
    '#AbC',
    '#ff000080',
]);

it('stores nothing for a swatch that is not a hex color, and keeps the stored color', function (string $posted): void {
    $attribute = swatchColorAttribute();
    $optionId = swatchColorOptionId($attribute);
    swatchColorSave($attribute, $optionId, '#00ff00');

    swatchColorSave($attribute, $optionId, $posted);

    expect(swatchColorStored($optionId))->toBe('#00ff00');
})->with([
    '"><img src=x onerror=alert(1)>',
    'red',
    'ff0000',
    '#ff00001',
    "#ff0000\n",
]);

it('shows no swatch in the option editor for a stored value that is not a hex color', function (): void {
    $attribute = swatchColorAttribute();
    $optionId = swatchColorOptionId($attribute);
    $resource = Mage::getSingleton('core/resource');
    $resource->getConnection('core_write')->insert($resource->getTableName('eav/attribute_option_swatch'), [
        'option_id' => $optionId,
        'value' => '"><img src=x onerror=alert(1)>',
        'filename' => 'red.png',
    ]);
    Mage::register('entity_attribute', $attribute);

    $block = new class extends Mage_Adminhtml_Block_Catalog_Product_Attribute_Edit_Tab_Options {
        #[\Override]
        public function isConfigurableSwatchesEnabled(): bool
        {
            return true;
        }
    };

    expect($block->getOptionValues()[0]->getData('swatch'))->toBe('');
});
