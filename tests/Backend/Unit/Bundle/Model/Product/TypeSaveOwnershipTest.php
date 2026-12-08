<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * A save of a bundle takes an option_id or a selection_id only when it is a row of the bundle. Any other ID makes a
 * new row, and a delete of it does nothing.
 */
class BundleSaveOwnershipOption extends Mage_Bundle_Model_Option
{
    /** @var list<array{int|null, bool}> */
    public static array $saved = [];

    #[\Override]
    public function save(): static
    {
        self::$saved[] = [$this->getOptionId(), $this->isDeleted()];
        if ($this->getOptionId() === null) {
            $this->setData('option_id', 900 + count(self::$saved));
        }
        return $this;
    }
}

class BundleSaveOwnershipSelection extends Mage_Bundle_Model_Selection
{
    /** @var list<array{int|null, int|null, bool}> */
    public static array $saved = [];

    #[\Override]
    public function save(): static
    {
        self::$saved[] = [$this->getSelectionId(), $this->getOptionId(), $this->isDeleted()];
        return $this;
    }
}

class BundleSaveOwnershipOptionCollection extends Mage_Bundle_Model_Resource_Option_Collection
{
    #[\Override]
    public function setProductIdFilter($productId): static
    {
        return $this;
    }

    #[\Override]
    public function getAllIds(): array
    {
        return ['9'];
    }
}

class BundleSaveOwnershipSelectionResource extends Mage_Bundle_Model_Resource_Selection
{
    #[\Override]
    public function getSelectionIds(int $parentId): array
    {
        return [31];
    }
}

class BundleSaveOwnershipBundleResource extends Mage_Bundle_Model_Resource_Bundle
{
    #[\Override]
    public function dropAllUnneededSelections(int $productId, array $ids): void {}

    #[\Override]
    public function saveProductRelations(int $parentId, array $childIds): static
    {
        return $this;
    }
}

beforeEach(function (): void {
    BundleSaveOwnershipOption::$saved = [];
    BundleSaveOwnershipSelection::$saved = [];
    $config = Mage::getConfig();
    $config->setNode('global/models/bundle/rewrite/option', BundleSaveOwnershipOption::class);
    $config->setNode('global/models/bundle/rewrite/selection', BundleSaveOwnershipSelection::class);
    $config->setNode('global/models/bundle_resource/rewrite/option_collection', BundleSaveOwnershipOptionCollection::class);
    $config->setNode('global/models/bundle_resource/rewrite/selection', BundleSaveOwnershipSelectionResource::class);
    $config->setNode('global/models/bundle_resource/rewrite/bundle', BundleSaveOwnershipBundleResource::class);
});

it('updates the own rows and makes a new row for any other ID', function (): void {
    $product = Mage::getModel('catalog/product')->setIdFieldName('entity_id')
        ->setId(5)->setStoreId(0)->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_BUNDLE);
    $product->setBundleOptionsData([
        ['option_id' => '9', 'title' => 'Own', 'type' => 'radio', 'delete' => ''],
        ['option_id' => '12', 'title' => 'Option of another bundle', 'type' => 'radio', 'delete' => ''],
        ['option_id' => '12', 'title' => 'Option of another bundle', 'type' => 'radio', 'delete' => '1'],
    ]);
    $product->setBundleSelectionsData([
        [['selection_id' => '31', 'product_id' => 20, 'delete' => '']],
        [['selection_id' => '44', 'product_id' => 20, 'delete' => ''], ['selection_id' => '44', 'product_id' => 20, 'delete' => '1']],
    ]);

    Mage::getModel('bundle/product_type')->save($product);

    expect(BundleSaveOwnershipOption::$saved)->toBe([[9, false], [null, false], [null, true]])
        ->and(BundleSaveOwnershipSelection::$saved)->toBe([[31, 9, false], [null, 902, false], [null, 902, true]]);
});
