<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\Browser\MahoServer;
use Tests\MahoBrowserTestCase;

uses(MahoBrowserTestCase::class)->group('browser');

/**
 * A CMS page with the layout update $layoutUpdateXml.
 */
function minicartTestPage(string $layoutUpdateXml): Mage_Cms_Model_Page
{
    $cmsPage = Mage::getModel('cms/page')
        ->setTitle('No Mini Cart')
        ->setIdentifier('no-minicart-' . uniqid())
        ->setIsActive()
        ->setRootTemplate('one_column')
        ->setStores([0])
        ->setLayoutUpdateXml($layoutUpdateXml)
        ->setContent('<p>No mini-cart here</p>')
        ->save();
    Mage::app()->cleanCache();

    return $cmsPage;
}

/** A catalog-only store removes the mini-cart from the header with a layout update. */
it('opens the mobile menu when the header has no mini-cart', function (): void {
    $cmsPage = minicartTestPage('<remove name="minicart_head"/>');

    try {
        $page = visit(MahoServer::baseUrl() . '/' . $cmsPage->getIdentifier())->on()->mobile();
        waitForPageLoad($page, '.skip-nav:visible');

        $page->assertNotPresent('#header-cart')
            ->click('.skip-nav')
            ->assertVisible('#offcanvas #nav');
    } finally {
        $cmsPage->delete();
    }
});

/** A theme can override the header or the mini-cart template and leave out a target of the move. */
it('opens the mobile menu when a target of the mini-cart is missing', function (string $selector, bool $loadOnPhone): void {
    // The script runs before app.js handles DOMContentLoaded
    $cmsPage = minicartTestPage(<<<XML
        <reference name="before_body_end">
            <block type="core/text" name="remove_minicart_target">
                <action method="setText"><text><![CDATA[<script>document.querySelector('{$selector}').remove()</script>]]></text></action>
            </block>
        </reference>
        XML);

    try {
        $page = visit(MahoServer::baseUrl() . '/' . $cmsPage->getIdentifier());
        if ($loadOnPhone) {
            $page = $page->on()->mobile();
        }
        waitForPageLoad($page, '#header-nav');

        // A desktop page moves the mini-cart next to .skip-cart, then the menu needs a phone width
        $page->resize(375, 800)
            ->assertNotPresent($selector)
            ->assertPresent('#header-cart')
            ->click('.skip-nav')
            ->assertVisible('#offcanvas #nav');
    } finally {
        $cmsPage->delete();
    }
})->with([
    'the mobile container' => ['#minicart-container-mobile', true],
    'the cart link' => ['.skip-cart', false],
]);

/**
 * A product page without window.minicart, as when the layout removes the mini-cart.
 */
function minicartTestProductPage(): object
{
    $products = Mage::getResourceModel('catalog/product_collection')
        ->addAttributeToFilter('type_id', 'simple')
        ->addAttributeToFilter('status', 1)
        ->addAttributeToFilter('visibility', ['in' => [3, 4]])
        ->addAttributeToFilter('has_options', 0)
        ->addAttributeToFilter('price', ['gt' => 0])
        ->setPageSize(1);
    Mage::getSingleton('cataloginventory/stock')->addInStockFilterToCollection($products);

    $page = visit(MahoServer::baseUrl() . '/catalog/product/view/id/' . (int) $products->getFirstItem()->getId() . '/');
    waitForPageLoad($page, '.btn-cart');
    $page->script('delete window.minicart');

    return $page;
}

it('adds a product to the cart from its page when there is no mini-cart', function (): void {
    minicartTestProductPage()
        ->click('.btn-cart')
        ->assertSee('was added to your shopping cart');
});

it('sends the add to cart form one time on a double click', function (): void {
    // The script counts the posts and moves the clock, so that the page does not change
    $sent = minicartTestProductPage()->script(<<<'JS'
        (() => {
            let now = Date.now();
            Date.now = () => now;
            let sent = 0;
            productAddToCartForm.form.submit = () => sent++;
            const button = document.querySelector('.btn-cart');
            button.click();
            button.click();
            const afterDoubleClick = sent;
            now += 2000;
            button.click();
            return [afterDoubleClick, sent];
        })()
        JS);

    expect($sent)->toBe([1, 2]);
});
