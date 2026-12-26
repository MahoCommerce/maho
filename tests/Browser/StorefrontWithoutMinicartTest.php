<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\Browser\MahoServer;
use Tests\MahoBrowserTestCase;

uses(MahoBrowserTestCase::class)->group('browser');

/** A catalog-only store removes the mini-cart from the header with a layout update. */
it('opens the mobile menu when the header has no mini-cart', function () {
    $identifier = 'no-minicart-' . uniqid();
    $cmsPage = Mage::getModel('cms/page')
        ->setTitle('No Mini Cart')
        ->setIdentifier($identifier)
        ->setIsActive()
        ->setRootTemplate('one_column')
        ->setStores([0])
        ->setLayoutUpdateXml('<remove name="minicart_head"/>')
        ->setContent('<p>No mini-cart here</p>')
        ->save();
    Mage::app()->cleanCache();

    try {
        $page = visit(MahoServer::baseUrl() . '/' . $identifier)->on()->mobile();
        waitForPageLoad($page, '.skip-nav:visible');

        $page->assertMissing('#header-cart')
            ->click('.skip-nav')
            ->assertVisible('#offcanvas #nav');
    } finally {
        $cmsPage->delete();
    }
});
