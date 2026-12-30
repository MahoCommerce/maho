<?php

/**
 * Load, create, save, move and delete categories for the admin pages, the API and the importer.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

use Mage_Catalog_Model_Category as Category;

class Mage_Catalog_Service_Category
{
    /** The attributes that take the value of the configuration when they hold null. */
    public const array USE_CONFIG_CODES = ['available_sort_by', 'default_sort_by', 'filter_price_range'];

    /** The attribute values of a new category. Each other attribute has its own default value. */
    public const array NEW_VALUES = ['is_active' => 1, 'include_in_menu' => 1];

    /**
     * Load the category $id with the values of the store view $storeId.
     *
     * @throws Mage_Core_Exception_NoSuchEntity
     */
    public function getById(int $id, int $storeId = Mage_Core_Model_App::ADMIN_STORE_ID): Category
    {
        /** @var Category $category */
        $category = Mage::getModel('catalog/category');
        $category->setStoreId($storeId);
        $category->load($id);
        if (!$category->getId()) {
            throw new Mage_Core_Exception_NoSuchEntity(Mage::helper('catalog')->__('Category not found'));
        }
        return $category;
    }

    /**
     * Load the category $id for the storefront of the store view $storeId.
     *
     * @throws Mage_Core_Exception_NoSuchEntity when the store view does not show the category
     */
    public function getVisibleById(int $id, int $storeId): Category
    {
        $category = $this->getById($id, $storeId);
        if (!$this->isVisibleInStore($category, $storeId)) {
            throw new Mage_Core_Exception_NoSuchEntity(Mage::helper('catalog')->__('Category not found'));
        }
        return $category;
    }

    /**
     * Tell whether the storefront of the store view $storeId shows $category: the category is active, and it is the
     * root category of the store or a category below it.
     */
    public function isVisibleInStore(Category $category, int $storeId): bool
    {
        return $category->getId() && $category->getIsActive()
            && $this->isInTrees($category, [Mage::app()->getStore($storeId)->getRootCategoryId()]);
    }

    /**
     * Return a new category under $parentId, with the values of the admin scope and the attribute set of the parent.
     *
     * @param list<int>|null $storeIds with a list, the parent must be in the tree of one of these store views
     * @throws Mage_Core_Exception when the parent does not exist
     * @throws Mage_Core_Exception_Forbidden when the parent is outside the trees of $storeIds
     */
    public function newCategory(int $parentId, ?array $storeIds = null): Category
    {
        $parent = $this->getParent($parentId);
        if (!$parent->getId()) {
            throw new Mage_Core_Exception(Mage::helper('catalog')->__('Parent category not found'));
        }
        $this->assertInStores($parent, $storeIds);

        /** @var Category $category */
        $category = Mage::getModel('catalog/category');
        return $category->addData(self::NEW_VALUES)
            ->setStoreId(Mage_Core_Model_App::ADMIN_STORE_ID)
            ->setAttributeSetId($parent->getAttributeSetId() ?: (int) $category->getDefaultAttributeSetId())
            ->setParentId((int) $parent->getId())
            ->setPath($parent->getPath());
    }

    /**
     * Return the root categories of the store views $storeIds, or null when $storeIds is null. A store view
     * that does not exist gives no root.
     *
     * @param list<int>|null $storeIds
     * @return list<int>|null
     */
    public function getRootIds(?array $storeIds): ?array
    {
        if ($storeIds === null) {
            return null;
        }
        $rootIds = [];
        foreach (Mage::app()->getStores(true) as $store) {
            if (in_array((int) $store->getId(), $storeIds, true)) {
                $rootIds[] = (int) $store->getRootCategoryId();
            }
        }
        return array_values(array_unique($rootIds));
    }

    /**
     * Tell whether $category is one of the root categories $rootIds, or a category below one of them.
     *
     * @param list<int> $rootIds
     */
    public function isInTrees(Category $category, array $rootIds): bool
    {
        return array_intersect($rootIds, array_map(intval(...), explode('/', (string) $category->getPath()))) !== [];
    }

    /**
     * @param list<int>|null $storeIds
     * @throws Mage_Core_Exception_Forbidden when $category is outside the trees of the store views $storeIds
     */
    public function assertInStores(Category $category, ?array $storeIds): void
    {
        $rootIds = $this->getRootIds($storeIds);
        if ($rootIds !== null && !$this->isInTrees($category, $rootIds)) {
            throw new Mage_Core_Exception_Forbidden(Mage::helper('catalog')->__("Access denied for this category's store"));
        }
    }

    /**
     * Remove the store view value of each attribute in $codes, so that the store view shows the default value.
     *
     * @param list<string> $codes
     * @throws Mage_Core_Exception_Input for the admin scope, an unknown attribute and a global attribute
     */
    public function useDefault(Category $category, array $codes): void
    {
        // A form field can also fill use_default, so the list keeps only the codes that pass the check
        $category->setUseDefault(null);
        foreach (Mage::helper('catalog')->getStoreScopeAttributes(Category::ENTITY, $codes, (int) $category->getStoreId()) as $attribute) {
            $category->useDefaultValue($attribute->getAttributeCode());
        }
    }

    /**
     * Set the position of each product of $positions, by product ID. A product that is not in the category is skipped:
     * the product decides its categories.
     *
     * @param array<int|string, int> $positions
     * @throws Mage_Core_Exception_Input for a new category, which has no products yet
     */
    public function setProductPositions(Category $category, array $positions): void
    {
        if (!$category->getId()) {
            throw new Mage_Core_Exception_Input()->addError('product_positions', Mage::helper('catalog')->__(
                'productPositions applies to products already assigned to the category: create it first, assign products, then set their positions.',
            ));
        }
        $existing = $category->getProductsPosition();
        $assigned = array_intersect_key($positions, $existing);
        if ($assigned !== []) {
            $category->setPostedProducts(array_replace($existing, $assigned));
        }
    }

    /**
     * Check and save $category. The transport puts its input into the category first. An attribute of
     * USE_CONFIG_CODES that holds null takes the value of the configuration. Each error of a user-defined
     * attribute names the attribute code after $customAttributePrefix, for example customAttributes. for the API.
     *
     * @param list<string>|null $writtenCodes with a list, a store view keeps the default value of each attribute that
     *     the list does not name and that did not change. Without it, the "use_default" list of the category decides
     * @throws Mage_Core_Exception_Input with one error for each invalid attribute
     * @throws Mage_Core_Exception when the default sort order is not one of the available sort orders
     */
    public function save(Category $category, string $customAttributePrefix = '', ?array $writtenCodes = null): Category
    {
        if ($writtenCodes !== null) {
            $category->getResource()->keepInheritedValues($category, $writtenCodes);
        }
        $availableSortBy = $category->getData('available_sort_by');
        if (is_string($availableSortBy) && $availableSortBy !== '') {
            $category->setData('available_sort_by', explode(',', $availableSortBy));
        }
        $this->validate($category, $customAttributePrefix);
        $category->save();
        return $category;
    }

    /**
     * Move $category under $parentId, after the category $afterId or first. A URL that changes keeps a redirect
     * when the configuration asks for it.
     *
     * @param list<int>|null $storeIds with a list, the new parent must be in the tree of one of these store views
     * @throws Mage_Core_Exception when the parent does not exist or is in the category
     * @throws Mage_Core_Exception_Forbidden when the new parent is outside the trees of $storeIds
     * @throws Mage_Core_Exception_Conflict for a root category
     */
    public function move(Category $category, int $parentId, ?int $afterId = null, ?array $storeIds = null): Category
    {
        $parent = $this->getParent($parentId);
        if ($parent->getId()) {
            $this->assertInStores($parent, $storeIds);
        }
        if (!$category->hasData('save_rewrites_history')) {
            $category->setData('save_rewrites_history', Mage::helper('catalog')->shouldSaveUrlRewritesHistory());
        }
        return $category->move($parentId, $afterId);
    }

    /**
     * @throws Mage_Core_Exception_Conflict for the tree root and the root category of a store
     */
    public function delete(Category $category): void
    {
        Mage::dispatchEvent('catalog_controller_category_delete', ['category' => $category]);
        Mage::helper('catalog')->deleteInSecureArea($category);
    }

    private function getParent(int $parentId): Category
    {
        /** @var Category $parent */
        $parent = Mage::getModel('catalog/category');
        $parent->load($parentId);
        return $parent;
    }

    /**
     * Check each value that changed, then each attribute of the set of the category: a required value, a unique value
     * and the check of its backend.
     *
     * @throws Mage_Core_Exception_Input
     */
    private function validate(Category $category, string $customAttributePrefix): void
    {
        $errors = new Mage_Core_Exception_Input();
        foreach ($this->getValueErrors($category) as $code => $message) {
            $errors->addError($code, $message);
        }
        $errors->throwIfErrors();

        // The save gives a new category the default values, but the check runs before the save
        if (!$category->getId()) {
            foreach ($category->getAttributes() as $code => $attribute) {
                $default = $attribute->getBackend()->getDefaultValue();
                if (!$category->hasData($code) && $default) {
                    $category->setData($code, $default);
                }
            }
        }

        $useConfig = array_values(array_filter(
            self::USE_CONFIG_CODES,
            fn(string $code): bool => $category->getData($code) === null,
        ));
        $isAdminScope = (int) $category->getStoreId() === Mage_Core_Model_App::ADMIN_STORE_ID;
        $category->setData('use_post_data_config', $useConfig);
        try {
            foreach ($category->getAttributes() as $code => $attribute) {
                $value = $category->getData($code);
                // A store view on the default value has no value of its own
                if (!$isAdminScope && ($value === false || $category->usesDefaultValue((string) $code))) {
                    continue;
                }
                $field = $attribute->getIsUserDefined() ? $customAttributePrefix . $code : (string) $code;
                $required = Mage::helper('catalog')->__('Attribute "%s" is required.', (string) $attribute->getFrontend()->getLabel());
                // The catalog takes only false as an empty value, so the backend accepts a blank text
                if ($attribute->getIsRequired() && is_string($value) && trim($value) === '' && !in_array($code, $useConfig, true)) {
                    $errors->addError($field, $required);
                    continue;
                }
                try {
                    $result = $attribute->getBackend()->validate($category);
                } catch (Mage_Core_Exception $e) {
                    $errors->addError($field, $e->getMessage());
                    continue;
                }
                if ($result === false) {
                    $errors->addError($field, $required);
                } elseif (is_string($result)) {
                    $errors->addError($field, $result);
                }
            }
        } finally {
            $category->unsetData('use_post_data_config');
        }
        $errors->throwIfErrors();
    }

    /**
     * Check that each code of the available sort orders $available and the default sort order $default is an
     * attribute that a product listing can sort by.
     *
     * @param array<array-key, mixed> $available
     * @return array<string, string> the message for available_sort_by and for default_sort_by, when it is invalid
     */
    public function getSortByErrors(array $available, ?string $default): array
    {
        $errors = [];
        $sortBy = array_keys(Mage::getSingleton('catalog/config')->getAttributeUsedForSortByArray());
        foreach (['available_sort_by' => $available, 'default_sort_by' => $default !== null && $default !== '' ? [$default] : []] as $field => $values) {
            foreach ($values as $value) {
                if (!is_string($value) || !in_array($value, $sortBy, true)) {
                    $errors[$field] = Mage::helper('catalog')->__('Invalid sort-by code "%s". Valid: %s', is_scalar($value) ? (string) $value : gettype($value), implode(', ', $sortBy));
                    break;
                }
            }
        }
        return $errors;
    }

    /**
     * Check the sort orders, the landing page and the image name, when they changed.
     *
     * @return array<string, string> the message for each invalid attribute
     */
    private function getValueErrors(Category $category): array
    {
        $codes = match (true) {
            !$category->dataHasChangedFor('available_sort_by') => [],
            is_array($category->getData('available_sort_by')) => $category->getData('available_sort_by'),
            default => [],
        };
        $default = $category->dataHasChangedFor('default_sort_by') ? $category->getData('default_sort_by') : null;
        $errors = $this->getSortByErrors($codes, is_string($default) ? $default : null);

        $landingPage = $category->getData('landing_page');
        if ($category->dataHasChangedFor('landing_page') && is_numeric($landingPage) && (int) $landingPage > 0
            && !Mage::getModel('cms/block')->load((int) $landingPage)->getId()
        ) {
            $errors['landing_page'] = Mage::helper('catalog')->__('CMS block %s not found', (int) $landingPage);
        }

        $image = $category->getData('image');
        if ($category->dataHasChangedFor('image') && is_string($image) && $image !== '') {
            if (str_contains($image, '/') || str_contains($image, '\\') || str_contains($image, '..') || preg_match('#^[a-z][a-z0-9+.-]*:#i', $image)) {
                $errors['image'] = Mage::helper('catalog')->__('image must be a bare filename (stored under media/catalog/category), with no path, no ".." and no scheme');
            } elseif (!in_array(strtolower(pathinfo($image, PATHINFO_EXTENSION)), \Maho\Io\File::ALLOWED_IMAGES_EXTENSIONS, true)) {
                $errors['image'] = Mage::helper('catalog')->__('image must have a valid image file extension');
            }
        }
        return $errors;
    }
}
