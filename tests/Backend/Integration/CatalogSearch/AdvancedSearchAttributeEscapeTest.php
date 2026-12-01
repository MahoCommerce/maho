<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The advanced search puts the code of a static attribute in SQL as a column name, and the code, the label and the
 * input validation class of each attribute in the form. Both escape them (GHSA-9qmw-3wvr-72c4).
 */

/**
 * Render the advanced search form of the base theme with $attribute as its only attribute.
 */
function advancedSearchFormHtml(Mage_Catalog_Model_Resource_Eav_Attribute $attribute): string
{
    $collection = Mage::getResourceModel('catalog/product_attribute_collection');
    new ReflectionMethod($collection, '_setIsLoaded')->invoke($collection, true);
    $collection->addItem($attribute);

    $design = Mage::getDesign();
    [$area, $package, $theme] = [$design->getArea(), $design->getPackageName(), $design->getTheme('skin')];
    $design->setArea(Mage_Core_Model_App_Area::AREA_FRONTEND)->setPackageName('base')->setTheme('default');
    try {
        $block = new class extends Mage_CatalogSearch_Block_Advanced_Form {
            public Mage_Catalog_Model_Resource_Product_Attribute_Collection $attributes;

            #[\Override]
            public function getSearchableAttributes(): Mage_Catalog_Model_Resource_Product_Attribute_Collection
            {
                return $this->attributes;
            }
        };
        $block->attributes = $collection;
        $block->setData('area', Mage_Core_Model_App_Area::AREA_FRONTEND);
        $block->setLayout(Mage::app()->getLayout());
        $block->setTemplate('catalogsearch/advanced/form.phtml');
        return $block->toHtml();
    } finally {
        $design->setArea($area)->setPackageName($package)->setTheme($theme);
    }
}

it('quotes the column of a static attribute in the advanced search filter', function (string $code): void {
    $collection = Mage::getResourceModel('catalogsearch/advanced_collection');
    $collection->addFieldsToFilter([
        Mage::getSingleton('core/resource')->getTableName('catalog/product') => [$code => ['like' => '%term%']],
    ]);

    $connection = $collection->getConnection();
    expect((string) $collection->getSelect())->toContain($connection->quoteIdentifier(['t1', $code]) . ' ');
})->with([
    'plain code' => ['sku'],
    'quote character' => ['sku` = 1 OR 1=1 OR `sku'],
    'double quote' => ['sku" = 1 OR 1=1 OR "sku'],
    'comment' => ['sku/**/OR/**/1=1'],
    'dot' => ['entity_id.sku'],
]);

it('escapes the code, the label and the input validation class in the advanced search form', function (string $input, string $backendType): void {
    $attribute = Mage::getModel('catalog/resource_eav_attribute')->setData([
        'attribute_code' => 'code" onfocus="alert(1)',
        'frontend_input' => $input,
        'backend_type' => $backendType,
        'store_label' => '<img src=x onerror=alert(2)>',
        'frontend_class' => 'validate-x" onfocus="alert(3)',
    ]);

    $html = advancedSearchFormHtml($attribute);

    expect($html)->toContain('id="code&quot; onfocus=&quot;alert(1)"')
        ->and($html)->toContain('&lt;img src=x onerror=alert(2)&gt;')
        ->and($html)->not->toContain('onfocus="alert(')
        ->and($html)->not->toContain('<img src=x');
})->with([
    'text' => ['text', 'varchar'],
    'number' => ['text', 'int'],
    'price' => ['price', 'decimal'],
]);

it('escapes the input validation class of a text attribute in the advanced search form', function (): void {
    $attribute = Mage::getModel('catalog/resource_eav_attribute')->setData([
        'attribute_code' => 'pest_text',
        'frontend_input' => 'text',
        'backend_type' => 'varchar',
        'store_label' => 'Pest',
        'frontend_class' => 'validate-x" onfocus="alert(3)',
    ]);

    expect(advancedSearchFormHtml($attribute))->toContain('class="input-text validate-x&quot; onfocus=&quot;alert(3)"');
});
