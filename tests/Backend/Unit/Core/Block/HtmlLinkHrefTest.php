<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function htmlLinkHref(string $href): string
{
    $block = Mage::app()->getLayout()->createBlock('core/html_link');
    $block->setData('href', $href);
    return $block->getLinkAttributes();
}

describe('Mage_Core_Block_Html_Link::getLinkAttributes()', function (): void {
    it('removes a script scheme from the href', function (string $href): void {
        expect(htmlLinkHref($href))->toBe('href=":alert(1)"');
    })->with([
        'plain' => 'javascript:alert(1)',
        'mixed case' => 'JaVaScRiPt:alert(1)',
        'named entity' => 'javascript&colon;alert(1)',
        'numeric entity' => '&#106;avascript:alert(1)',
    ]);

    it('keeps an ordinary href', function (string $href, string $expected): void {
        expect(htmlLinkHref($href))->toBe('href="' . $expected . '"');
    })->with([
        'relative with a query' => ['/size-guide.html?a=1&b=2', '/size-guide.html?a=1&amp;b=2'],
        'query already encoded' => ['/size-guide.html?a=1&amp;b=2', '/size-guide.html?a=1&amp;b=2'],
        'absolute' => ['https://example.com/page', 'https://example.com/page'],
        'mailto' => ['mailto:info@example.com', 'mailto:info@example.com'],
        'anchor' => ['#top', '#top'],
    ]);
});
