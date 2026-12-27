<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

/** Return the hreflang links of the page at $requestPath, or of a page without a request path of its own. */
function hreflangLinks(?string $requestPath, string $pathInfo = '/some/page'): string
{
    $request = Mage::app()->getRequest()->setPathInfo($pathInfo);
    if ($requestPath !== null) {
        $request->setAlias(Mage_Core_Model_Url_Rewrite::REWRITE_REQUEST_PATH_ALIAS, $requestPath);
    }
    return Mage::app()->getLayout()->createBlock('page/html_head')->getHreflang();
}

function hreflangHref(Mage_Core_Model_Store $store, string $path): string
{
    return 'href="' . htmlspecialchars($store->getUrl('', ['_direct' => $path, '_secure' => false])) . '"';
}

beforeEach(function (): void {
    $this->connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    $this->connection->beginTransaction();

    $current = Mage::app()->getDefaultStoreView();
    Mage::app()->setCurrentStore($current->getId());
    $this->currentId = (int) $current->getId();
    $this->other = array_find(
        Mage::app()->getWebsite()->getStores(),
        fn(Mage_Core_Model_Store $store): bool => $store->getIsActive() && (int) $store->getId() !== $this->currentId,
    );
    if (!$this->other) {
        $this->markTestSkipped('Needs a second store view');
    }
});

afterEach(function (): void {
    $this->connection->rollBack();
});

describe('a product page', function (): void {
    beforeEach(function (): void {
        $product = Mage::getResourceModel('catalog/product_collection')
            ->setStoreId($this->other->getId())
            ->addStoreFilter($this->other)
            ->addAttributeToFilter('status', Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
            ->addAttributeToFilter('visibility', Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
            ->setPageSize(1)
            ->getFirstItem();
        $this->product = Mage::getModel('catalog/product')->setStoreId($this->other->getId())->load($product->getId());

        $this->connection->delete('core_url_rewrite', ['product_id = ?' => $product->getId()]);
        foreach ([$this->currentId => 'pest-english-key', (int) $this->other->getId() => 'pest-translated-key'] as $storeId => $path) {
            $this->connection->insert('core_url_rewrite', [
                'store_id' => $storeId,
                'id_path' => 'product/' . $product->getId(),
                'request_path' => $path,
                'target_path' => 'catalog/product/view/id/' . $product->getId(),
                'is_system' => 1,
                'product_id' => $product->getId(),
            ]);
        }
    });

    it('links to the URL key of the other store view', function (): void {
        expect(hreflangLinks('pest-english-key'))->toContain(hreflangHref($this->other, 'pest-translated-key'));
    });

    it('has no link to a store view where the product is not visible', function (): void {
        $this->product->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_NOT_VISIBLE);
        $this->product->getResource()->saveAttribute($this->product, 'visibility');

        expect(hreflangLinks('pest-english-key'))->toBe('');
    });
});

it('gives a CMS page links only to the store views that have a page with the same identifier', function (): void {
    Mage::app()->getRequest()->setModuleName('cms');
    $save = fn(int $storeId) => Mage::getModel('cms/page')
        ->setTitle('Pest')->setIdentifier('pest-hreflang')->setIsActive()->setStores([$storeId])->setContent('Pest')->save();
    $save($this->currentId);

    expect(hreflangLinks('pest-hreflang'))->toBe('');

    $save((int) $this->other->getId());

    expect(hreflangLinks('pest-hreflang'))->toContain(hreflangHref($this->other, 'pest-hreflang'));
});

it('gives a blog post links only to the store views that show the post', function (): void {
    Mage::app()->getRequest()->setModuleName('blog');
    $post = Mage::getModel('blog/post')
        ->setTitle('Pest')->setUrlKey('pest-hreflang')->setIsActive(1)->setStores([$this->currentId])->setContent('Pest')->save();
    Mage::register('current_blog_post', $post);
    $path = Mage::helper('blog')->getBlogUrlPrefix((int) $this->other->getId()) . '/pest-hreflang';

    expect(hreflangLinks('blog/pest-hreflang'))->toBe('');

    $post->setStores([$this->currentId, (int) $this->other->getId()])->save();

    expect(hreflangLinks('blog/pest-hreflang'))->toContain(hreflangHref($this->other, $path));
});

it('gives no link to a page without a request path of its own', function (): void {
    expect(hreflangLinks(null, '/checkout/cart'))->toBe('');
});
