<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

// The product save gives its options to the option singleton. A list that stays there goes into the next product
// save of the same process, as in an API worker, a CLI import or a test run.

/**
 * The ID of the first enabled product of $typeId in the sample data.
 */
function optionDeleteSampleProductId(string $typeId): int
{
    $id = (int) Mage::getResourceModel('catalog/product_collection')
        ->addAttributeToFilter('type_id', $typeId)
        ->addAttributeToFilter('status', Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setOrder('entity_id', 'ASC')
        ->setPageSize(1)
        ->getFirstItem()
        ->getId();
    if ($id === 0) {
        test()->markTestSkipped("The store has no {$typeId} product");
    }
    return $id;
}

/**
 * @return list<int> the IDs of the custom options of product $productId in the database
 */
function optionDeleteStoredIds(int $productId): array
{
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');
    return array_map(intval(...), $adapter->fetchCol(
        $adapter->select()
            ->from(Mage::getSingleton('core/resource')->getTableName('catalog/product_option'), ['option_id'])
            ->where('product_id = ?', $productId),
    ));
}

function optionDeleteNewOption(): Mage_Catalog_Model_Product_Option
{
    return Mage::getModel('catalog/product_option')
        ->setTitle('Pest delete ' . uniqid())
        ->setType(Mage_Catalog_Model_Product_Option::OPTION_TYPE_FIELD)
        ->setIsRequire(false)
        ->setSortOrder(0);
}

/**
 * @return array{has_options: int, required_options: int} the option flags of product $productId in the database
 */
function optionDeleteFlags(int $productId): array
{
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');
    return array_map(intval(...), $adapter->fetchRow(
        $adapter->select()
            ->from(Mage::getSingleton('core/resource')->getTableName('catalog/product'), ['has_options', 'required_options'])
            ->where('entity_id = ?', $productId),
    ));
}

/**
 * Delete the options of product $productId that are not in $keep, and write back the option flags $flags.
 *
 * @param list<int> $keep
 * @param array{has_options: int, required_options: int} $flags
 */
function optionDeleteRestore(int $productId, array $keep, array $flags): void
{
    foreach (array_diff(optionDeleteStoredIds($productId), $keep) as $optionId) {
        Mage::getModel('catalog/product_option')->load($optionId)->delete();
    }
    Mage::getSingleton('core/resource')->getConnection('core_write')->update(
        Mage::getSingleton('core/resource')->getTableName('catalog/product'),
        $flags,
        ['entity_id = ?' => $productId],
    );
}

dataset('option delete product types', [
    'simple' => [Mage_Catalog_Model_Product_Type::TYPE_SIMPLE],
    'configurable' => [Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE],
]);

it('deletes a custom option through the service', function (string $typeId): void {
    $productId = optionDeleteSampleProductId($typeId);
    $before = optionDeleteStoredIds($productId);
    $flags = optionDeleteFlags($productId);
    $service = Mage::getService('catalog/product_option');
    $product = Mage::getModel('catalog/product')->load($productId);

    try {
        $optionId = (int) $service->save($product, optionDeleteNewOption())->getId();
        expect(optionDeleteStoredIds($productId))->toContain($optionId);

        $service->delete($product, $service->getById($product, $optionId));

        expect(optionDeleteStoredIds($productId))->toBe($before);
    } finally {
        optionDeleteRestore($productId, $before, $flags);
    }
})->with('option delete product types');

it('does not copy an option into the next product save', function (): void {
    $productId = optionDeleteSampleProductId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE);
    $otherId = optionDeleteSampleProductId(Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE);
    $before = optionDeleteStoredIds($productId);
    $flags = optionDeleteFlags($productId);
    $otherBefore = optionDeleteStoredIds($otherId);
    $otherFlags = optionDeleteFlags($otherId);

    try {
        Mage::getService('catalog/product_option')->save(Mage::getModel('catalog/product')->load($productId), optionDeleteNewOption());
        Mage::getModel('catalog/product')->setStoreId(0)->load($otherId)->setDataChanges(true)->save();

        expect(optionDeleteStoredIds($otherId))->toBe($otherBefore)
            ->and(optionDeleteStoredIds($productId))->toHaveCount(count($before) + 1);
    } finally {
        optionDeleteRestore($productId, $before, $flags);
        optionDeleteRestore($otherId, $otherBefore, $otherFlags);
    }
});

it('does not save a refused option with the next option', function (): void {
    $productId = optionDeleteSampleProductId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE);
    $before = optionDeleteStoredIds($productId);
    $flags = optionDeleteFlags($productId);
    $service = Mage::getService('catalog/product_option');
    $product = Mage::getModel('catalog/product')->load($productId);
    $refused = optionDeleteNewOption()
        ->setType(Mage_Catalog_Model_Product_Option::OPTION_TYPE_DROP_DOWN)
        ->setData('values', []);

    try {
        expect(fn() => $service->save($product, $refused))->toThrow(Mage_Core_Exception_Input::class);
        $service->save($product, optionDeleteNewOption());

        expect(optionDeleteStoredIds($productId))->toHaveCount(count($before) + 1);
    } finally {
        optionDeleteRestore($productId, $before, $flags);
    }
});

it('refuses a negative price of an option that has no values', function (): void {
    $productId = optionDeleteSampleProductId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE);
    $before = optionDeleteStoredIds($productId);
    $flags = optionDeleteFlags($productId);
    $product = Mage::getModel('catalog/product')->load($productId);
    $option = optionDeleteNewOption()->setData('price', -1.0)->setData('price_type', 'fixed');

    try {
        $errors = [];
        try {
            Mage::getService('catalog/product_option')->save($product, $option);
        } catch (Mage_Core_Exception_Input $e) {
            $errors = $e->getErrors();
        }

        expect($errors)->toBe([['field' => 'price', 'message' => 'Price must not be negative']])
            ->and(optionDeleteStoredIds($productId))->toBe($before);
    } finally {
        optionDeleteRestore($productId, $before, $flags);
    }
});

it('clears the required options flag when the last required option is deleted', function (): void {
    $productId = optionDeleteSampleProductId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE);
    $before = optionDeleteStoredIds($productId);
    $flags = optionDeleteFlags($productId);
    $service = Mage::getService('catalog/product_option');
    $product = Mage::getModel('catalog/product')->load($productId);

    if ($before !== []) {
        test()->markTestSkipped('The sample product already has custom options');
    }

    try {
        $service->save($product, optionDeleteNewOption());
        $requiredId = (int) $service->save($product, optionDeleteNewOption()->setIsRequire(true))->getId();
        expect(optionDeleteFlags($productId))->toBe(['has_options' => 1, 'required_options' => 1]);

        $service->delete($product, $service->getById($product, $requiredId));

        expect(optionDeleteFlags($productId))->toBe(['has_options' => 1, 'required_options' => 0]);
    } finally {
        optionDeleteRestore($productId, $before, $flags);
    }
});
