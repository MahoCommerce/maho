<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

const DEPRECATION_TEST_SKU = 'deprecation-test-two-rows';
const DEPRECATION_TEST_EMAIL = 'deprecation-test@example.com';

function deprecationTestExport(string $entity, array $filter): string
{
    $result = Mage::getModel('importexport/export')
        ->setData(['entity' => $entity, 'file_format' => 'csv', 'export_filter' => $filter])
        ->exportFile();

    return (string) file_get_contents($result['value']);
}

beforeEach(function (): void {
    // Developer mode stops on a PHP deprecation, but PHPUnit replaces the error handler of Maho
    set_error_handler(static fn(int $level, string $message): never => throw new ErrorException($message, 0, $level), E_DEPRECATED);
});

afterEach(function (): void {
    restore_error_handler();
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    $adapter->delete($adapter->getTableName('catalog_product_entity'), ['sku = ?' => DEPRECATION_TEST_SKU]);
    $adapter->delete($adapter->getTableName('customer_entity'), ['email = ?' => DEPRECATION_TEST_EMAIL]);
});

it('imports and exports a product with a second row that has no SKU', function (): void {
    $validation = Mage::getModel('importexport/import')->setData([
        'entity' => 'catalog_product',
        'behavior' => Mage_ImportExport_Model_Import::BEHAVIOR_APPEND,
    ]);
    $isValid = $validation->validateSource([
        [
            'sku' => DEPRECATION_TEST_SKU,
            '_attribute_set' => 'Default',
            '_type' => 'simple',
            '_product_websites' => 'base',
            'name' => 'Two rows',
            'description' => 'Description',
            'short_description' => 'Short description',
            'price' => '10',
            'weight' => '1',
            'status' => '1',
            'visibility' => '4',
            'tax_class_id' => '0',
        ],
        ['sku' => '', '_product_websites' => 'base'],
    ]);
    expect($isValid)->toBeTrue();

    // The admin imports in a second request, so a new model reads the stored rows
    expect(Mage::getModel('importexport/import')->importSource())->toBeTrue();
    expect((int) Mage::getModel('catalog/product')->getIdBySku(DEPRECATION_TEST_SKU))->toBeGreaterThan(0);

    expect(deprecationTestExport('catalog_product', ['sku' => DEPRECATION_TEST_SKU]))->toContain(DEPRECATION_TEST_SKU);
});

it('exports a customer without a gender', function (): void {
    Mage::getModel('customer/customer')
        ->setWebsiteId((int) Mage::app()->getWebsite('base')->getId())
        ->setFirstname('Deprecation')
        ->setLastname('Test')
        ->setEmail(DEPRECATION_TEST_EMAIL)
        ->save();

    expect(deprecationTestExport('customer', ['email' => DEPRECATION_TEST_EMAIL]))->toContain(DEPRECATION_TEST_EMAIL);
});
