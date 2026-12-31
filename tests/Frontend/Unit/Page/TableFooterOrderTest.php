<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

/**
 * The Tab key follows the order of the HTML, and the browser draws a tfoot at the bottom of its table.
 * HTML standard, content model of the table element: a tfoot comes after every tbody.
 */
it('has no template that writes a tfoot before a tbody', function (): void {
    $designDir = Mage::getBaseDir('design');
    $files = new RegexIterator(
        new RecursiveIteratorIterator(new RecursiveDirectoryIterator($designDir, FilesystemIterator::SKIP_DOTS)),
        '/\.phtml$/',
    );

    $footers = 0;
    $wrong = [];
    foreach ($files as $file) {
        foreach (explode('</table>', (string) file_get_contents($file->getPathname())) as $table) {
            $footer = strpos($table, '<tfoot');
            if ($footer === false) {
                continue;
            }
            $footers++;
            if (strpos($table, '<tbody', $footer) !== false) {
                $wrong[] = substr($file->getPathname(), strlen($designDir) + 1);
            }
        }
    }

    expect($footers)->toBeGreaterThan(0);
    expect($wrong)->toBe([]);
});

it('prints the totals of the checkout review after the products', function (): void {
    $layout = Mage::app()->getLayout();
    $html = $layout->createBlock('checkout/onepage_review_info')
        ->setTemplate('checkout/onepage/review/info.phtml')
        ->setChild('totals', $layout->createBlock('core/text')->setText('<tfoot></tfoot>'))
        ->toHtml();

    expect($html)->toMatch('~</tbody>\s*<tfoot></tfoot>\s*</table>~');
});
