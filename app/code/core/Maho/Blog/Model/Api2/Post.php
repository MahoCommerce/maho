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
        $post = $this->_loadPostById($this->getRequest()->getParam('id'));
        return $post->getData();
    }

    protected function _retrieveCollection(): array
    {
        /** @var Maho_Blog_Model_Resource_Post_Collection $collection */
        $collection = Mage::getResourceModel('blog/post_collection');
        $collection->addAttributeToSelect('*');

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
        $post = $this->_loadPostById($this->getRequest()->getParam('id'));

        try {
            $post->addData($data);
            $post->save();
        } catch (Exception) {
            $this->_critical(self::RESOURCE_INTERNAL_ERROR);
        }
    }

    protected function _delete(): void
    {
        $post = $this->_loadPostById($this->getRequest()->getParam('id'));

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

    #[\Override]
    protected function _getLocation(Mage_Core_Model_Abstract $resource): string
    {
        return parent::_getLocation($resource);
    }
}
