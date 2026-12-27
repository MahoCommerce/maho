<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\MahoBrowserTestCase;

uses(MahoBrowserTestCase::class)->group('browser');

const FEED_ADMIN_USER = 'browser_feed_admin';
const FEED_ADMIN_PASSWORD = 'BrowserTest12345!';

beforeEach(function (): void {
    createBrowserAdmin(FEED_ADMIN_USER, FEED_ADMIN_PASSWORD);
});

afterEach(function (): void {
    deleteBrowserAdmin(FEED_ADMIN_USER);
});

it('starts the numbers of the rule cases at 1', function (): void {
    $page = adminLoginAndVisit(FEED_ADMIN_USER, FEED_ADMIN_PASSWORD, '/admin/feedmanager_dynamicrule/new?active_tab=cases', '#add-case-btn:visible');

    $page->click('#add-case-btn');

    waitForScript($page, "document.querySelector('.case-card:not(.case-default) .case-title')?.textContent.trim() === 'Case 1'");
});

it('opens the preview of a JSONL feed', function (): void {
    $feed = Mage::getModel('feedmanager/feed')
        ->setName('Browser JSONL feed')
        ->setFilename('browser-jsonl-' . uniqid())
        ->setPlatform('custom')
        ->setStoreId(1)
        ->setFileFormat('jsonl')
        ->save();

    try {
        $page = adminLoginAndVisit(FEED_ADMIN_USER, FEED_ADMIN_PASSWORD, '/admin/feedmanager_feed/edit/id/' . $feed->getId(), '#edit_form');
        $page->script('showFeedPreview()');

        waitForScript($page, "document.getElementById('json-preview-content')?.dataset.format === 'jsonl'");
    } finally {
        $feed->delete();
    }
});
