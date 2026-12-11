<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function swatchColorService(): Mage_Eav_Service_Attribute
{
    /** @var Mage_Eav_Service_Attribute */
    return Mage::getService('eav/attribute');
}

function swatchColorAttribute(): Mage_Eav_Model_Entity_Attribute
{
    $service = swatchColorService();
    $attribute = $service->newAttribute(Mage_Catalog_Model_Product::ENTITY)->addData([
        'attribute_code' => 'pest_swatch_' . substr(uniqid(), -5),
        'frontend_input' => 'select',
        'frontend_label' => 'Pest Swatch',
    ]);
    $service->save($attribute);
    return $service->saveOptions($attribute, ['option_0' => ['labels' => [0 => 'Red']]]);
}

function swatchColorOptionId(Mage_Eav_Model_Entity_Attribute $attribute): int
{
    return (int) array_key_first(swatchColorService()->getOptions($attribute));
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

it('stores a hex color of 3, 6 or 8 digits as posted', function (string $posted): void {
    $attribute = swatchColorAttribute();
    $optionId = swatchColorOptionId($attribute);

    swatchColorService()->saveOptions($attribute, [$optionId => ['swatch' => $posted]]);

    expect(swatchColorStored($optionId))->toBe($posted);
})->with([
    '#ff0000',
    '#AbC',
    'ff0000',
    '#ff000080',
]);

it('removes the swatch for an empty value', function (): void {
    $attribute = swatchColorAttribute();
    $optionId = swatchColorOptionId($attribute);
    swatchColorService()->saveOptions($attribute, [$optionId => ['swatch' => '#00ff00']]);

    swatchColorService()->saveOptions($attribute, [$optionId => ['swatch' => '']]);

    expect(swatchColorStored($optionId))->toBeNull();
});

it('stores nothing for a swatch that is not a hex color, and keeps the stored color', function (string $posted): void {
    $attribute = swatchColorAttribute();
    $optionId = swatchColorOptionId($attribute);
    swatchColorService()->saveOptions($attribute, [$optionId => ['swatch' => '#00ff00']]);

    swatchColorService()->saveOptions($attribute, [$optionId => ['swatch' => $posted]]);

    expect(swatchColorStored($optionId))->toBe('#00ff00');
})->with([
    '"><img src=x onerror=alert(1)>',
    'red',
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

    $block = new class extends Mage_Eav_Block_Adminhtml_Attribute_Edit_Tab_Options {
        #[\Override]
        public function isConfigurableSwatchesEnabled(): bool
        {
            return true;
        }
    };

    expect($block->getOptionValues()[0]->getData('swatch'))->toBe('');
});
