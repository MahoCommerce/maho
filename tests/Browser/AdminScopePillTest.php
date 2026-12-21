<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\MahoBrowserTestCase;

uses(MahoBrowserTestCase::class)->group('browser');

const SCOPE_PILL_SKU_PREFIX = 'pest-scope-pill-';
const SCOPE_PILL_NAME_PREFIX = 'Pest Scope Pill ';
const SCOPE_PILL_ADMIN_USERNAME = 'pest_scope_pill';
const SCOPE_PILL_ADMIN_PASSWORD = 'PestScopePill2026!';

beforeEach(function () {
    deleteScopePillFixtures();
});

afterEach(function () {
    deleteScopePillFixtures();
});

function deleteScopePillFixtures(): void
{
    Mage::register('isSecureArea', true, true);
    try {
        /** @var Mage_Catalog_Model_Resource_Product_Collection $products */
        $products = Mage::getResourceModel('catalog/product_collection');
        $products->addAttributeToFilter('sku', ['like' => SCOPE_PILL_SKU_PREFIX . '%']);
        foreach ($products as $product) {
            $product->delete();
        }

        /** @var Mage_Catalog_Model_Resource_Category_Collection $categories */
        $categories = Mage::getResourceModel('catalog/category_collection');
        $categories->addAttributeToFilter('name', ['like' => SCOPE_PILL_NAME_PREFIX . '%']);
        foreach ($categories as $category) {
            $category->delete();
        }
    } finally {
        Mage::unregister('isSecureArea');
    }

    $user = Mage::getModel('admin/user')->loadByUsername(SCOPE_PILL_ADMIN_USERNAME);
    if ($user->getId()) {
        $roleId = (int) $user->getRole()->getRoleId();
        $user->delete();
        if ($roleId) {
            Mage::getModel('admin/roles')->load($roleId)->delete();
        }
    }
}

function createScopePillAdminUser(): void
{
    $role = Mage::getModel('admin/roles')
        ->setName('Pest Scope Pill')
        ->setRoleType('G')
        ->setParentId(0)
        ->save();

    Mage::getModel('admin/rules')
        ->setRoleId($role->getId())
        ->setResources(['all'])
        ->saveRel();

    $user = Mage::getModel('admin/user');
    $user->setData([
        'username' => SCOPE_PILL_ADMIN_USERNAME,
        'firstname' => 'Pest',
        'lastname' => 'Scope Pill',
        'email' => SCOPE_PILL_ADMIN_USERNAME . '@example.test',
        'password' => SCOPE_PILL_ADMIN_PASSWORD,
        'is_active' => 1,
    ])->save();

    Mage::getModel('admin/user')->load($user->getId())
        ->setRoleIds([$role->getId()])
        ->saveRelations();
}

function createScopePillProduct(): int
{
    $product = Mage::getModel('catalog/product');
    $product->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)
        ->setSku(SCOPE_PILL_SKU_PREFIX . uniqid())
        ->setName(SCOPE_PILL_NAME_PREFIX . 'Product')
        ->setDescription('Pest scope pill description')
        ->setShortDescription('Pest scope pill short description')
        ->setPrice(19.99)
        ->setWeight(1)
        ->setTaxClassId(0)
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)
        ->setAttributeSetId(4)
        ->setWebsiteIds([1])
        ->save();

    return (int) $product->getId();
}

function createScopePillCategory(): int
{
    $root = Mage::getModel('catalog/category')
        ->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)
        ->load((int) Mage::app()->getStore(scopePillStoreId())->getRootCategoryId());

    $category = Mage::getModel('catalog/category');
    $category->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)
        ->setPath((string) $root->getPath())
        ->setName(SCOPE_PILL_NAME_PREFIX . 'Category')
        ->setUrlKey('pest-scope-pill-' . uniqid())
        ->setIsActive(1)
        ->setDisplayMode(Mage_Catalog_Model_Category::DM_PRODUCT)
        ->save();

    return (int) $category->getId();
}

function scopePillStoreId(): int
{
    return (int) array_key_first(Mage::app()->getStores());
}

it('toggles a product field from its scope pill and posts use_default[]', function () {
    $productId = createScopePillProduct();
    createScopePillAdminUser();
    $storeId = scopePillStoreId();

    $page = adminLoginAndVisit(
        SCOPE_PILL_ADMIN_USERNAME,
        SCOPE_PILL_ADMIN_PASSWORD,
        '/admin/catalog_product/edit/id/' . $productId . '/store/' . $storeId,
        '#product_edit_form',
    );
    waitForScript($page, "document.querySelector('#name_default') !== null", 10);

    expect($page->script("document.querySelector('#name_default').closest('.scope-cell .scope-pill') !== null"))->toBeTrue()
        ->and($page->script("document.querySelector('#name_default').name"))->toBe('use_default[]')
        ->and($page->script("document.querySelector('#name_default').closest('.scope-pill').querySelector('.scope-pill-scope').textContent"))->toBe('Store View')
        ->and($page->script("document.querySelectorAll('td.use-default, td.value.use-default').length"))->toBe(0)
        ->and($page->script("document.querySelectorAll('#product_edit_form td.scope-label').length"))->toBe(0);

    if (!$page->script("document.getElementById('name_default').checked")) {
        $page->click('#name_default');
    }

    expect($page->script("document.getElementById('name_default').checked"))->toBeTrue()
        ->and($page->script("document.getElementById('name').disabled"))->toBeTrue()
        ->and($page->script("Array.from(new FormData(document.getElementById('product_edit_form')).getAll('use_default[]')).includes('name')"))->toBeTrue();

    $page->click('#name_default');

    expect($page->script("document.getElementById('name_default').checked"))->toBeFalse()
        ->and($page->script("document.getElementById('name').disabled"))->toBeFalse()
        ->and($page->script("Array.from(new FormData(document.getElementById('product_edit_form')).getAll('use_default[]')).includes('name')"))->toBeFalse();
});

it('toggles a category field from its scope pill and posts use_default[]', function () {
    $categoryId = createScopePillCategory();
    createScopePillAdminUser();
    $storeId = scopePillStoreId();

    $page = adminLoginAndVisit(
        SCOPE_PILL_ADMIN_USERNAME,
        SCOPE_PILL_ADMIN_PASSWORD,
        '/admin/catalog_category/edit/id/' . $categoryId . '/store/' . $storeId,
        '#category_edit_form',
    );
    $checkbox = "document.querySelector('input[name=\"use_default[]\"][value=\"name\"]')";
    $input = "document.querySelector('input[name=\"use_default[]\"][value=\"name\"]').closest('tr').querySelector('td.value input, td.value select, td.value textarea')";

    waitForScript($page, $checkbox . ' !== null', 10);

    expect($page->script($checkbox . ".closest('.scope-cell .scope-pill') !== null"))->toBeTrue()
        ->and($page->script($checkbox . '.name'))->toBe('use_default[]')
        ->and($page->script($checkbox . ".closest('.scope-pill').querySelector('.scope-pill-scope').textContent"))->toBe('Store View')
        ->and($page->script("document.querySelectorAll('td.use-default, td.value.use-default').length"))->toBe(0)
        ->and($page->script("document.querySelectorAll('#category_edit_form td.scope-label').length"))->toBe(0);

    if (!$page->script($checkbox . '.checked')) {
        $page->click('input[name="use_default[]"][value="name"]');
    }

    expect($page->script($checkbox . '.checked'))->toBeTrue()
        ->and($page->script($input . '.disabled'))->toBeTrue()
        ->and($page->script("Array.from(new FormData(document.getElementById('category_edit_form')).getAll('use_default[]')).includes('name')"))->toBeTrue();

    $page->click('input[name="use_default[]"][value="name"]');

    expect($page->script($checkbox . '.checked'))->toBeFalse()
        ->and($page->script($input . '.disabled'))->toBeFalse()
        ->and($page->script("Array.from(new FormData(document.getElementById('category_edit_form')).getAll('use_default[]')).includes('name')"))->toBeFalse();
});
