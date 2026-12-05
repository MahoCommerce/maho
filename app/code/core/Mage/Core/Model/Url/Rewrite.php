<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2018-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

/**
 * @method Mage_Core_Model_Resource_Url_Rewrite _getResource()
 * @method Mage_Core_Model_Resource_Url_Rewrite getResource()
 * @method Mage_Core_Model_Resource_Url_Rewrite_Collection getResourceCollection()
 *
 * @method bool hasCategoryId()
 */
class Mage_Core_Model_Url_Rewrite extends Mage_Core_Model_Abstract implements Mage_Core_Model_Url_Rewrite_Interface
{
    public const int TYPE_CATEGORY = 1;
    public const int TYPE_PRODUCT  = 2;
    public const int TYPE_CUSTOM   = 3;
    public const string REWRITE_REQUEST_PATH_ALIAS = 'rewrite_request_path';

    /** The redirect types: none (an internal rewrite), a 302 redirect, a 301 redirect. */
    public const array OPTIONS = ['', 'R', 'RP'];

    /**
     * Cache tag for clear cache in after save and after delete
     *
     * @var string|bool|list<string>
     */
    #[\Override]
    protected $_cacheTag = false;

    #[\Override]
    protected function _construct()
    {
        $this->_init('core/url_rewrite');
    }

    /**
     * Clean cache for front-end menu
     *
     * @return $this
     */
    #[\Override]
    protected function _afterSave()
    {
        if ($this->hasCategoryId()) {
            $this->_cacheTag = [Mage_Catalog_Model_Category::CACHE_TAG, Mage_Core_Model_Store_Group::CACHE_TAG];
        }

        parent::_afterSave();

        return $this;
    }

    /**
     * Load rewrite information for request
     * If $path is array - we must load possible records and choose one matching earlier record in array
     *
     * @param string|array<string> $path
     */
    #[\Override]
    public function loadByRequestPath(string|array $path): static
    {
        $this->setId(null);
        $this->_getResource()->loadByRequestPath($this, $path);
        $this->_afterLoad();
        $this->setOrigData();
        $this->_hasDataChanges = false;
        return $this;
    }

    /**
     * @param string $path
     * @return $this
     */
    public function loadByIdPath($path)
    {
        $this->setId(null)->load($path, 'id_path');
        return $this;
    }

    /**
     * Return the ID path of the system rewrite of the same product or category. The store switch and the hreflang
     * links use it to find the page in another store view. A custom rewrite has an ID path of its own, which no
     * other store view has.
     */
    public function getIdPathForOtherStores(): ?string
    {
        $productId = $this->getProductId();
        $categoryId = $this->getCategoryId();
        if ($this->getIsSystem() || ($productId === null && $categoryId === null)) {
            return $this->getIdPath();
        }
        if ($productId === null) {
            return 'category/' . $categoryId;
        }
        if ($categoryId === null) {
            return 'product/' . $productId;
        }
        // The catalog decides if the category is part of the ID path of a product.
        return Mage::getSingleton('catalog/url')->generatePath(
            'id',
            new Maho\DataObject(['id' => $productId]),
            Mage::getModel('catalog/category')->load($categoryId),
        );
    }

    /**
     * @param string|array<string> $tags
     */
    public function loadByTags(string|array $tags): static
    {
        $this->setId(null);

        $loadTags = is_array($tags) ? $tags : explode(',', $tags);

        $search = $this->getResourceCollection();
        foreach ($loadTags as $k => $t) {
            if (!is_numeric($k)) {
                $t = $k . '=' . $t;
            }
            $search->addTagsFilter($t);
        }
        if (!is_null($this->getStoreId())) {
            $search->addStoreFilter($this->getStoreId());
        }

        $search->setPageSize(1)->load();

        if ($search->getSize() > 0) {
            /** @var Mage_Core_Model_Url_Rewrite $rewrite */
            foreach ($search as $rewrite) {
                $this->setData($rewrite->getData());
            }
        }

        return $this;
    }

    /**
     * @param string $key
     * @return bool
     */
    public function hasOption($key)
    {
        $optArr = explode(',', (string) $this->getOptions());

        return in_array($key, $optArr);
    }

    /**
     * @param string|array<string> $tags
     */
    public function addTag(string|array $tags): static
    {
        $curTags = $this->getTags() ?? [];

        $addTags = is_array($tags) ? $tags : explode(',', $tags);

        foreach ($addTags as $k => $t) {
            if (!is_numeric($k)) {
                $t = $k . '=' . $t;
            }
            if (!in_array($t, $curTags)) {
                $curTags[] = $t;
            }
        }

        $this->setTags($curTags);

        return $this;
    }

    /**
     * @param string|array<string> $tags
     */
    public function removeTag(string|array $tags): static
    {
        $curTags = $this->getTags() ?? [];

        $removeTags = is_array($tags) ? $tags : explode(',', $tags);

        foreach ($removeTags as $k => $t) {
            if (!is_numeric($k)) {
                $t = $k . '=' . $t;
            }
            $key = array_search($t, $curTags);
            if ($key !== false) {
                unset($curTags[$key]);
            }
        }

        $this->setTags($curTags);

        return $this;
    }

    /**
     * @return int|null
     */
    public function getStoreId()
    {
        return $this->_getData('store_id');
    }

    public function getCategoryId(): ?int
    {
        $value = $this->getData('category_id');
        return $value === null ? null : (int) $value;
    }

    public function setCategoryId(?int $value): static
    {
        return $this->setData('category_id', $value);
    }

    public function getDescription(): ?string
    {
        $value = $this->getData('description');
        return $value === null ? null : (string) $value;
    }

    public function setDescription(?string $value): static
    {
        return $this->setData('description', $value);
    }

    public function getIdPath(): ?string
    {
        $value = $this->getData('id_path');
        return $value === null ? null : (string) $value;
    }

    public function setIdPath(?string $value): static
    {
        return $this->setData('id_path', $value);
    }

    public function getIsSystem(): ?bool
    {
        $value = $this->getData('is_system');
        return $value === null ? null : (bool) $value;
    }

    public function setIsSystem(?bool $value = true): static
    {
        return $this->setData('is_system', $value);
    }

    public function getOptions(): ?string
    {
        $value = $this->getData('options');
        return $value === null ? null : (string) $value;
    }

    public function setOptions(?string $value): static
    {
        return $this->setData('options', $value);
    }

    public function getProductId(): ?int
    {
        $value = $this->getData('product_id');
        return $value === null ? null : (int) $value;
    }

    public function setProductId(?int $value): static
    {
        return $this->setData('product_id', $value);
    }

    public function getRequestPath(): ?string
    {
        $value = $this->getData('request_path');
        return $value === null ? null : (string) $value;
    }

    public function setRequestPath(?string $value): static
    {
        return $this->setData('request_path', $value);
    }

    public function setStoreId(?int $value): static
    {
        return $this->setData('store_id', $value);
    }

    /**
     * @return array<int, string>|null
     */
    public function getTags(): ?array
    {
        return $this->getData('tags');
    }

    /**
     * @param array<int, string>|null $value
     */
    public function setTags(?array $value): static
    {
        return $this->setData('tags', $value);
    }

    public function getTargetPath(): ?string
    {
        $value = $this->getData('target_path');
        return $value === null ? null : (string) $value;
    }

    public function setTargetPath(?string $value): static
    {
        return $this->setData('target_path', $value);
    }

}
