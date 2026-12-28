<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Coverage for issue #1078: a category with no image of its own borrows the image of its
 * first product, resolved at runtime so it follows the catalog instead of going stale.
 */
function cifCreateProduct(string $sku, ?string $image): int
{
    $product = Mage::getModel('catalog/product');
    // Save in default scope, otherwise the values land on the current store view only and the
    // collection's default-scope join drops the product
    $product->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID);
    $product->setName($sku);
    $product->setSku($sku);
    $product->setPrice(10.00);
    $product->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED);
    $product->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH);
    $product->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE);
    $product->setAttributeSetId(4);
    $product->setWebsiteIds([1]);
    if ($image !== null) {
        $product->setData('image', $image);
    }
    $product->save();
    return (int) $product->getId();
}

/**
 * @param array<int, int> $productPositions productId => position
 */
function cifCreateCategory(
    string $name,
    array $productPositions,
    ?string $image = null,
    ?string $parentPath = null,
    bool $isAnchor = false,
): Mage_Catalog_Model_Category {
    $parentPath ??= '1/' . Mage::app()->getStore(1)->getRootCategoryId();
    $category = Mage::getModel('catalog/category');
    $category->setName($name);
    $category->setPath($parentPath);
    $category->setIsActive(1);
    $category->setIncludeInMenu(0);
    $category->setIsAnchor($isAnchor ? 1 : 0);
    $category->setDisplayMode(Mage_Catalog_Model_Category::DM_PRODUCT);
    $category->setAttributeSetId($category->getDefaultAttributeSetId());
    if ($image !== null) {
        $category->setData('image', $image);
    }
    $category->setPostedProducts($productPositions);
    $category->save();

    cifReindex();

    return Mage::getModel('catalog/category')->load($category->getId());
}

/**
 * The fallback reads catalog_category_product_index, which the test store leaves stale.
 */
function cifReindex(): void
{
    Mage::getSingleton('index/indexer')->getProcessByCode('catalog_category_product')->reindexEverything();
}

function cifSetFallback(string $value): void
{
    Mage::app()->getStore(0)->setConfig(Mage_Catalog_Model_Category::XML_PATH_IMAGE_FALLBACK, $value);
    foreach (Mage::app()->getStores() as $store) {
        $store->setConfig(Mage_Catalog_Model_Category::XML_PATH_IMAGE_FALLBACK, $value);
    }
}

beforeEach(function (): void {
    cifSetFallback('1');
});

it('borrows the image of the first product by position, lowest entity id breaking ties', function (): void {
    $first = cifCreateProduct('cif-a-' . uniqid(), '/c/i/cif-a.jpg');
    $second = cifCreateProduct('cif-b-' . uniqid(), '/c/i/cif-b.jpg');
    $third = cifCreateProduct('cif-c-' . uniqid(), '/c/i/cif-c.jpg');

    // $second and $third tie on position; $second has the lower entity id and must win,
    // even though $first was created earliest.
    $category = cifCreateCategory('CIF Ordering', [$first => 2, $second => 1, $third => 1]);

    expect($category->getFallbackImage())->toBe('/c/i/cif-b.jpg');
});

it('exposes the borrowed image through getImageUrl() and getImagePath()', function (): void {
    $product = cifCreateProduct('cif-url-' . uniqid(), '/c/i/cif-url.jpg');
    $category = cifCreateCategory('CIF Url', [$product => 0]);

    $mediaConfig = Mage::getSingleton('catalog/product_media_config');

    expect($category->getImageUrl())->toBe((string) $mediaConfig->getMediaUrl('/c/i/cif-url.jpg'))
        ->and(withoutDeprecations(fn(): string => $category->getImagePath()))->toBe((string) $mediaConfig->getMediaPath('/c/i/cif-url.jpg'));
});

it('keeps a manually uploaded category image ahead of the product one', function (): void {
    $product = cifCreateProduct('cif-manual-' . uniqid(), '/c/i/cif-product.jpg');
    $category = cifCreateCategory('CIF Manual', [$product => 0], 'cif-category.jpg');

    expect($category->getImageUrl())->toBe(Mage::getBaseUrl('media') . 'catalog/category/cif-category.jpg')
        ->and(withoutDeprecations(fn(): string => $category->getImagePath()))->toBe(Mage::getBaseDir('media') . '/catalog/category/cif-category.jpg');
});

it('skips products that are disabled, not visible in catalog, or have no image', function (): void {
    $noImage = cifCreateProduct('cif-noimg-' . uniqid(), null);

    $placeholder = cifCreateProduct('cif-placeholder-' . uniqid(), 'no_selection');

    $disabled = cifCreateProduct('cif-disabled-' . uniqid(), '/c/i/cif-disabled.jpg');
    Mage::getModel('catalog/product')->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)->load($disabled)
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_DISABLED)->save();

    $hidden = cifCreateProduct('cif-hidden-' . uniqid(), '/c/i/cif-hidden.jpg');
    Mage::getModel('catalog/product')->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)->load($hidden)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_NOT_VISIBLE)->save();

    $good = cifCreateProduct('cif-good-' . uniqid(), '/c/i/cif-good.jpg');

    $category = cifCreateCategory('CIF Skipping', [
        $noImage => 1,
        $placeholder => 2,
        $disabled => 3,
        $hidden => 4,
        $good => 5,
    ]);

    expect($category->getFallbackImage())->toBe('/c/i/cif-good.jpg');
});

it('reaches into child categories for an anchor category holding no products of its own', function (): void {
    $childProduct = cifCreateProduct('cif-anchor-child-' . uniqid(), '/c/i/cif-anchor-child.jpg');

    $anchor = cifCreateCategory('CIF Anchor', [], null, null, true);
    cifCreateCategory('CIF Anchor Child', [$childProduct => 0], null, $anchor->getPath());

    // Reload: the indexer only writes the anchor's descendant rows once the child exists
    $anchor = Mage::getModel('catalog/category')->load($anchor->getId());

    expect($anchor->getFallbackImage())->toBe('/c/i/cif-anchor-child.jpg');
});

it('prefers a product assigned directly to an anchor category over one inherited from a child', function (): void {
    $childProduct = cifCreateProduct('cif-anchor-inh-' . uniqid(), '/c/i/cif-anchor-inherited.jpg');
    $directProduct = cifCreateProduct('cif-anchor-dir-' . uniqid(), '/c/i/cif-anchor-direct.jpg');

    // The indexer adds 10000 to an inherited position, so a directly assigned product sorts first
    $anchor = cifCreateCategory('CIF Anchor Direct', [$directProduct => 99], null, null, true);
    cifCreateCategory('CIF Anchor Direct Child', [$childProduct => 0], null, $anchor->getPath());

    $anchor = Mage::getModel('catalog/category')->load($anchor->getId());

    expect($anchor->getFallbackImage())->toBe('/c/i/cif-anchor-direct.jpg');
});

it('resolves an anchor category in the scope it was loaded in', function (): void {
    $childProduct = cifCreateProduct('cif-anchor-scope-' . uniqid(), '/c/i/cif-anchor-scope.jpg');

    $anchor = cifCreateCategory('CIF Anchor Scope', [], null, null, true);
    cifCreateCategory('CIF Anchor Scope Child', [$childProduct => 0], null, $anchor->getPath());

    // Anchor traversal exists only in catalog_category_product_index, which is per store view. The
    // default scope joins catalog_category_product, which holds no inherited rows, so an anchor
    // holding nothing directly reports no image there rather than guessing at a store to borrow.
    $inDefaultScope = Mage::getModel('catalog/category')
        ->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)
        ->load($anchor->getId());
    $inStoreView = Mage::getModel('catalog/category')->load($anchor->getId());

    expect($inStoreView->getFallbackImage())->toBe('/c/i/cif-anchor-scope.jpg')
        ->and($inDefaultScope->getFallbackImage())->toBeNull();
});

/**
 * The REST and GraphQL providers load categories through a fixed attribute list rather than a full
 * load. addCategoryFilter() reads is_anchor as absent-means-false, so dropping it from one of those
 * lists would quietly confine an anchor category to its directly assigned products and lose the
 * derived image. Each list is exercised against a real anchor to keep that from regressing.
 */
dataset('lean category attribute lists', [
    'REST provider' => [['name', 'url_key', 'url_path', 'image', 'is_active', 'is_anchor', 'include_in_menu', 'position', 'level', 'description', 'display_mode', 'landing_page', 'page_layout']],
    'GraphQL provider' => [['name', 'is_active', 'is_anchor', 'position', 'level', 'children_count', 'image']],
]);

it('reaches into child categories for an anchor loaded through an API attribute list', function (array $attributes): void {
    $childProduct = cifCreateProduct('cif-anchor-lean-' . uniqid(), '/c/i/cif-anchor-lean.jpg');

    $anchor = cifCreateCategory('CIF Anchor Lean', [], null, null, true);
    cifCreateCategory('CIF Anchor Lean Child', [$childProduct => 0], null, $anchor->getPath());

    $lean = Mage::getResourceModel('catalog/category_collection')
        ->addAttributeToSelect($attributes)
        ->addFieldToFilter('entity_id', $anchor->getId())
        ->getFirstItem();

    expect($lean->hasData('is_anchor'))->toBeTrue()
        ->and($lean->getFallbackImage())->toBe('/c/i/cif-anchor-lean.jpg');
})->with('lean category attribute lists');

it('ignores child category products when the category is not an anchor', function (): void {
    $childProduct = cifCreateProduct('cif-noanchor-' . uniqid(), '/c/i/cif-noanchor.jpg');

    $parent = cifCreateCategory('CIF No Anchor', [], null, null, false);
    cifCreateCategory('CIF No Anchor Child', [$childProduct => 0], null, $parent->getPath());

    $parent = Mage::getModel('catalog/category')->load($parent->getId());

    expect($parent->getFallbackImage())->toBeNull();
});

it('returns nothing when the category holds no usable product', function (): void {
    $category = cifCreateCategory('CIF Empty', []);

    expect($category->getFallbackImage())->toBeNull()
        ->and($category->getImageUrl())->toBe('')
        ->and(withoutDeprecations(fn(): string => $category->getImagePath()))->toBe('');
});

it('ships switched off so an upgrade does not change how existing categories render', function (): void {
    // beforeEach() turns the flag on for the other cases, so assert against the shipped default
    // node rather than the runtime store config
    $default = Mage::getConfig()->getNode('default/' . Mage_Catalog_Model_Category::XML_PATH_IMAGE_FALLBACK);

    expect((string) $default)->toBe('0');
});

it('does nothing when the fallback is switched off', function (): void {
    $product = cifCreateProduct('cif-off-' . uniqid(), '/c/i/cif-off.jpg');
    $category = cifCreateCategory('CIF Off', [$product => 0]);

    cifSetFallback('0');

    expect($category->getFallbackImage())->toBeNull()
        ->and($category->getImageUrl())->toBe('');
});

it('follows the catalog instead of caching a stale image across model loads', function (): void {
    $first = cifCreateProduct('cif-stale-a-' . uniqid(), '/c/i/cif-stale-a.jpg');
    $category = cifCreateCategory('CIF Stale', [$first => 1]);

    expect($category->getFallbackImage())->toBe('/c/i/cif-stale-a.jpg');

    $second = cifCreateProduct('cif-stale-b-' . uniqid(), '/c/i/cif-stale-b.jpg');
    $category->setPostedProducts([$second => 0, $first => 1]);
    $category->save();
    cifReindex();

    $reloaded = Mage::getModel('catalog/category')->load($category->getId());
    expect($reloaded->getFallbackImage())->toBe('/c/i/cif-stale-b.jpg');
});
