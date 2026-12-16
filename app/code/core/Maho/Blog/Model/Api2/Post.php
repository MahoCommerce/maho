<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Blog
 */

declare(strict_types=1);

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

        try {
            $post = Mage::getService('blog/post')->getVisibleById((int) $this->getRequest()->getParam('id'), (int) $this->_getStore()->getId());
        } catch (Mage_Core_Exception_NoSuchEntity) {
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
            try {
                Mage::getService('blog/post')->addVisibleFilter($collection->addStoreFilter($storeId), $storeId);
            } catch (Mage_Core_Exception_NoSuchEntity) {
                $this->_critical(self::RESOURCE_NOT_FOUND);
            }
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

    private function isAdminUser(): bool
    {
        return $this->getUserType() === Mage_Api2_Model_Auth_User_Admin::USER_TYPE;
    }

    #[\Override]
    protected function _getLocation(Mage_Core_Model_Abstract $resource): string
    {
        return parent::_getLocation($resource);
    }
}
