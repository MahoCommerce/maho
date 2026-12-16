<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Blog
 */

/**
 * @deprecated since 26.7 Use Maho_ApiPlatform instead.
 */
class Maho_Blog_Model_Api2_Post extends Mage_Api2_Model_Resource
{
    protected function _retrieve(): array
    {
        if ($this->isAdminUser()) {
            return $this->_loadPostById((int) $this->getRequest()->getParam('id'))->getData();
        }

        $storeId = (int) $this->_getStore()->getId();
        $post = $this->_loadPostById((int) $this->getRequest()->getParam('id'));
        if (!Mage::helper('blog')->isEnabled($storeId) || !$this->isVisibleInStore($post, $storeId)) {
            $this->_critical(self::RESOURCE_NOT_FOUND);
        }
        return $post->getData();
    }

    protected function _retrieveCollection(): array
    {
        /** @var Maho_Blog_Model_Resource_Post_Collection $collection */
        $collection = Mage::getResourceModel('blog/post_collection');
        $collection->addAttributeToSelect('*');

        // A guest or a customer reads only the posts that the storefront of the store view shows
        if (!$this->isAdminUser()) {
            $storeId = (int) $this->_getStore()->getId();
            if (!Mage::helper('blog')->isEnabled($storeId)) {
                $this->_critical(self::RESOURCE_NOT_FOUND);
            }
            $collection->addStoreFilter($storeId)->addPublishedFilter($storeId);
        }

        $this->_applyCollectionModifiers($collection);

        $posts = [];
        foreach ($collection as $post) {
            $posts[] = $post->getData();
        }

        return $posts;
    }

    protected function _create(array $data): string
    {
        $post = Mage::getModel('blog/post');
        $post->setData($data);

        try {
            $post->save();
        } catch (Exception) {
            $this->_critical(self::RESOURCE_INTERNAL_ERROR);
        }

        return $this->_getLocation($post);
    }

    protected function _update(array $data): void
    {
        $post = $this->_loadPostById((int) $this->getRequest()->getParam('id'));

        try {
            $post->addData($data);
            $post->save();
        } catch (Exception) {
            $this->_critical(self::RESOURCE_INTERNAL_ERROR);
        }
    }

    protected function _delete(): void
    {
        $post = $this->_loadPostById((int) $this->getRequest()->getParam('id'));

        try {
            $post->delete();
        } catch (Exception) {
            $this->_critical(self::RESOURCE_INTERNAL_ERROR);
        }
    }

    protected function _loadPostById(int $postId): Maho_Blog_Model_Post
    {
        /** @var Maho_Blog_Model_Post $post */
        $post = Mage::getModel('blog/post')->load($postId);

        if (!$post->getId()) {
            $this->_critical(self::RESOURCE_NOT_FOUND);
        }

        return $post;
    }

    /**
     * A visitor of the store view $storeId reads $post when it is active, published and in that store view.
     * publish_date is a date of the store view, so a post published today shows from 00:00 in the time zone of the store.
     */
    private function isVisibleInStore(Maho_Blog_Model_Post $post, int $storeId): bool
    {
        $publishDate = $post->getPublishDate();
        $today = Mage::app()->getLocale()->utcToStore($storeId)->format(Mage_Core_Model_Locale::DATE_FORMAT);
        return $post->getIsActive()
            && (empty($publishDate) || $publishDate <= $today)
            && array_intersect([Mage_Core_Model_App::ADMIN_STORE_ID, $storeId], array_map(intval(...), $post->getStores())) !== [];
    }

    private function isAdminUser(): bool
    {
        return $this->getUserType() === Mage_Api2_Model_Auth_User_Admin::USER_TYPE;
    }

    #[\Override]
    protected function _getLocation($resource): string
    {
        return parent::_getLocation($resource);
    }
}
