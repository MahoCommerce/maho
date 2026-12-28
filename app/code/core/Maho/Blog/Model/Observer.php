<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Blog
 */

declare(strict_types=1);

use Maho\Storage\Url\StoreBaseUrlGenerator;

class Maho_Blog_Model_Observer
{
    #[Maho\Config\Observer('controller_action_predispatch_blog', id: 'blog_set_entity_key')]
    public function setBlogEntityKey(\Maho\Event\Observer $observer): void
    {
        $entityKey = 'blog_index';
        if ($post = Mage::registry('current_blog_post')) {
            $entityKey = 'blog_post_' . $post->getId();
        } elseif ($category = Mage::registry('current_blog_category')) {
            $entityKey = 'blog_category_' . $category->getId();
        }

        Mage::register('current_entity_key', $entityKey, true);
    }

    #[Maho\Config\Observer('page_block_html_topmenu_gethtml_before', id: 'blog_add_topmenu_items')]
    public function addBlogToTopmenuItems(\Maho\Event\Observer $observer): void
    {
        if (!Mage::helper('blog')->shouldShowInNavigation()) {
            return;
        }

        /** @var \Maho\Data\Tree\Node $menu */
        $menu = $observer->getMenu();
        $tree = $menu->getTree();

        $isBlogActive = Mage::app()->getRequest()->getModuleName() === 'blog';
        $helper = Mage::helper('blog');

        $blogNode = new \Maho\Data\Tree\Node([
            'name' => $helper->__('Blog'),
            'id' => 'blog-node',
            'url' => $helper->getBlogUrl(),
            'has_active' => $isBlogActive && $helper->areCategoriesEnabled(),
            'is_active' => $isBlogActive,
        ], 'id', $tree, $menu);

        $menu->addChild($blogNode);

        // Add category children under blog node when categories are enabled
        if ($helper->areCategoriesEnabled()) {
            $currentCategory = Mage::registry('current_blog_category');
            $categories = Mage::getResourceModel('blog/category_collection')
                ->addRootFilter()
                ->addActiveFilter()
                ->addStoreFilter(Mage::app()->getStore())
                ->addParentFilter(Maho_Blog_Model_Category::ROOT_PARENT_ID)
                ->setOrder('position', 'ASC');

            foreach ($categories as $category) {
                $isActive = $currentCategory && (int) $currentCategory->getId() === (int) $category->getId();
                $categoryNode = new \Maho\Data\Tree\Node([
                    'name' => $category->getName(),
                    'id' => 'blog-category-' . $category->getId(),
                    'url' => $category->getUrl(),
                    'has_active' => false,
                    'is_active' => $isActive,
                ], 'id', $tree, $blogNode);
                $blogNode->addChild($categoryNode);
            }
        }
    }

    /**
     * Give the path of the current blog page in another store view to the hreflang links
     */
    #[Maho\Config\Observer('page_html_head_hreflang_path', id: 'blog_set_hreflang_path')]
    public function setHreflangPath(\Maho\Event\Observer $observer): void
    {
        $storeId = (int) $observer->getEvent()->getStore()->getId();
        $helper = Mage::helper('blog');
        if (Mage::app()->getRequest()->getModuleName() !== 'blog' || !$helper->isEnabled($storeId)) {
            return;
        }

        $path = $helper->getBlogUrlPrefix($storeId);
        if ($post = Mage::registry('current_blog_post')) {
            // Another post can have the same URL key in the other store view
            $postId = $post->getPostIdByUrlKey((string) $post->getUrlKey(), $storeId);
            $target = $postId === (int) $post->getId() ? $post : Mage::getModel('blog/post')->load($postId);
            // The blog router sends the path of the category prefix to the main blog page
            if (!$postId || !$target->isVisibleInStore($storeId) || $post->getUrlKey() === $helper->getCategoryUrlPrefix($storeId)) {
                return;
            }
            $path .= '/' . $post->getUrlKey();
        } elseif ($category = Mage::registry('current_blog_category')) {
            $categoryPath = $helper->getCategoryUrlPath($category);
            if (!$helper->areCategoriesEnabled($storeId)
                || !Mage::getResourceSingleton('blog/category')->getCategoryIdByFullPath(explode('/', $categoryPath), $storeId)
            ) {
                return;
            }
            $path .= '/' . $helper->getCategoryUrlPrefix($storeId) . '/' . $categoryPath;
        }
        $observer->getEvent()->getTransport()->setData('path', $path);
    }

    /**
     * Add blog content to sitemap generation
     */
    #[Maho\Config\Observer('sitemap_urlset_generating_before', id: 'blog_add_to_sitemap')]
    public function addBlogToSitemap(\Maho\Event\Observer $observer): void
    {
        /** @var Mage_Sitemap_Model_Sitemap $sitemap */
        $sitemap = $observer->getEvent()->getSitemap();
        $storeId = (int) $observer->getEvent()->getStoreId();
        $baseUrl = $observer->getEvent()->getBaseUrl();
        $date = $observer->getEvent()->getDate();
        $maxUrlsPerFile = (int) $observer->getEvent()->getMaxUrlsPerFile();

        // The storefront answers 404 for each blog URL of a store view where the blog is off
        if (!Mage::getService('blog/post')->isEnabled($storeId)) {
            return;
        }

        // Get blog posts collection for sitemap
        $posts = $this->getBlogPostsForSitemap($storeId);
        if ($posts === []) {
            return;
        }

        // Get blog sitemap configuration
        $changefreq = (string) Mage::getStoreConfig('blog/sitemap/changefreq', $storeId);
        $priority = (float) Mage::getStoreConfig('blog/sitemap/priority', $storeId);
        $lastmod = Mage::getStoreConfigFlag('blog/sitemap/lastmod', $storeId) ? $date : '';
        $includeBlogImages = Mage::getStoreConfigFlag('blog/sitemap/include_images', $storeId);

        // Prepare items including blog index
        $blogItems = [];

        // Add blog index as first item
        $blogIndex = new \Maho\DataObject();
        $blogIndex->setUrl(str_replace($baseUrl, '', Mage::helper('blog')->getBlogUrl($storeId)));
        $blogItems[] = $blogIndex;

        // Add all blog posts
        foreach ($posts as $post) {
            $blogPost = new \Maho\DataObject();
            $blogPost->setUrl(str_replace($baseUrl, '', $post->getUrl()));

            // Only set image data if the post has an image AND images are enabled in configuration
            if ($includeBlogImages && $post->hasImage()) {
                $blogPost->setImageUrl($post->getImageUrl([StoreBaseUrlGenerator::OPTION_STORE => $storeId, StoreBaseUrlGenerator::OPTION_SECURE => false]));
                $blogPost->setImageTitle($post->getTitle()); // Use post title as image title (same as frontend alt text)
            }
            $blogItems[] = $blogPost;
        }

        // Add category URLs when categories are enabled
        if (Mage::helper('blog')->areCategoriesEnabled()) {
            $categories = $this->getBlogCategoriesForSitemap($storeId);
            foreach ($categories as $category) {
                $blogCategory = new \Maho\DataObject();
                $blogCategory->setUrl(str_replace($baseUrl, '', $category->getUrl()));
                $blogItems[] = $blogCategory;
            }
        }

        foreach (array_chunk($blogItems, $maxUrlsPerFile) as $pageNumber => $chunk) {
            $sitemap->writeSingleSitemapFile('blog', $chunk, $baseUrl, $lastmod, $changefreq, $priority, $pageNumber + 1, count($blogItems), $maxUrlsPerFile);
        }
    }

    /**
     * @return array<Maho_Blog_Model_Category>
     */
    protected function getBlogCategoriesForSitemap(int $storeId): array
    {
        /** @var Maho_Blog_Model_Resource_Category_Collection $collection */
        $collection = Mage::getResourceModel('blog/category_collection')
            ->addRootFilter()
            ->addActiveFilter()
            ->addStoreFilter($storeId);

        return $collection->getItems();
    }

    /**
     * @return list<Maho_Blog_Model_Post>
     */
    protected function getBlogPostsForSitemap(int $storeId): array
    {
        /** @var Maho_Blog_Model_Resource_Post_Collection $collection */
        $collection = Mage::getResourceModel('blog/post_collection')
            ->addAttributeToSelect('image')
            ->addStoreFilter($storeId)
            ->addPublishedFilter($storeId);

        $posts = [];
        foreach ($collection as $post) {
            $posts[] = $post;
        }

        return $posts;
    }

    #[Maho\Config\Observer('catalogsearch_autocomplete_collect_content', id: 'blog_add_autocomplete_content')]
    public function addBlogAutocompleteContent(\Maho\Event\Observer $observer): void
    {
        $autocompleteData = $observer->getEvent()->getAutocompleteData();
        $layout = $autocompleteData->getLayout();

        $blogBlock = $layout->createBlock('blog/autocomplete');
        if ($blogBlock) {
            $blogHtml = $blogBlock->toHtml();

            // Append blog HTML to existing autocomplete content
            $currentHtml = $autocompleteData->getHtml();
            $autocompleteData->setHtml($currentHtml . $blogHtml);
        }
    }
}
