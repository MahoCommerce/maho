<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

function breadcrumbUrlCategory(string $name, Mage_Catalog_Model_Category $parent): Mage_Catalog_Model_Category
{
    $category = Mage::getModel('catalog/category')->setStoreId(0)->setName($name)->setUrlKey($name)->setIsActive(1);
    $category->setAttributeSetId($category->getDefaultAttributeSetId())->setPath($parent->getPath())->save();
    return $category;
}

/**
 * Give $category one URL rewrite, or none when $requestPath is null.
 */
function breadcrumbUrlRewrite(Mage_Catalog_Model_Category $category, ?string $requestPath, bool $system = true): void
{
    $write = Mage::getSingleton('core/resource')->getConnection('core_write');
    $write->delete('core_url_rewrite', ['category_id = ?' => (int) $category->getId()]);
    if ($requestPath !== null) {
        $write->insert('core_url_rewrite', [
            'store_id' => (int) Mage::app()->getStore()->getId(),
            'category_id' => $system ? (int) $category->getId() : null,
            'id_path' => 'category/' . $category->getId(),
            'request_path' => $requestPath,
            'target_path' => 'catalog/category/view/id/' . $category->getId(),
            'is_system' => (int) $system,
        ]);
    }
}

beforeEach(function (): void {
    $store = Mage::app()->getDefaultStoreView();
    Mage::app()->setCurrentStore($store);
    $this->db = Mage::getSingleton('core/resource')->getConnection('core_write');
    $this->db->beginTransaction();
    $this->clothing = breadcrumbUrlCategory('bcurl-clothing', Mage::getModel('catalog/category')->load($store->getRootCategoryId()));
    $this->jackets = breadcrumbUrlCategory('bcurl-jackets', $this->clothing);
    $this->winter = breadcrumbUrlCategory('bcurl-winter', $this->jackets);
    breadcrumbUrlRewrite($this->clothing, 'bcurl-clothing');
    breadcrumbUrlRewrite($this->jackets, 'bcurl-clothing/jackets');
    breadcrumbUrlRewrite($this->winter, 'bcurl-clothing/jackets/winter');

    Mage::register('current_category', Mage::getModel('catalog/category')->load($this->winter->getId()));
    Mage::register('current_product', Mage::getModel('catalog/product')->setName('Parka'));
});

afterEach(function (): void {
    $this->db->rollBack();
});

it('reads the URLs of the breadcrumb categories in the query that loads the categories', function (): void {
    $counter = new class {
        public int $rewriteQueries = 0;

        public function record($sql, $bind): void
        {
            if (str_contains((string) $sql, 'id_path')) {
                $this->rewriteQueries++;
            }
        }
    };
    $previousHook = $this->db->setQueryHook(['object' => $counter, 'method' => 'record']);
    try {
        $path = Mage::helper('catalog')->getBreadcrumbPath();
    } finally {
        $this->db->setQueryHook($previousHook);
    }

    expect($counter->rewriteQueries)->toBe(1)
        ->and(array_column($path, 'link'))->toBe([
            Mage::getBaseUrl() . 'bcurl-clothing/',
            Mage::getBaseUrl() . 'bcurl-clothing/jackets/',
            Mage::getBaseUrl() . 'bcurl-clothing/jackets/winter/',
        ]);
});

it('keeps the breadcrumb URL of a category without a system rewrite', function (): void {
    breadcrumbUrlRewrite($this->clothing, null);
    breadcrumbUrlRewrite($this->jackets, 'bcurl-custom', system: false);

    $links = array_column(Mage::helper('catalog')->getBreadcrumbPath(), 'link');

    expect($links)->toHaveCount(3)
        ->and($links[0])->toBe($this->clothing->getCategoryIdUrl())
        ->and($links[1])->toBe(Mage::getBaseUrl() . 'bcurl-custom/')
        ->and($links[2])->toBe(Mage::getBaseUrl() . 'bcurl-clothing/jackets/winter/');
});
