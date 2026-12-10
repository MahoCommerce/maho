<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The storefront posts the selected links as links[], so a request can also send one value or a nested list.
 */
function downloadablePrepare(mixed $links): array|string
{
    $product = Mage::getModel('catalog/product')->setIdFieldName('entity_id')
        ->setId(30)->setTypeId(Mage_Downloadable_Model_Product_Type::TYPE_DOWNLOADABLE)->setStoreId(1)
        ->setLinksPurchasedSeparately(1)
        ->setDownloadableLinks([
            7 => Mage::getModel('downloadable/link')->setId(7),
            8 => Mage::getModel('downloadable/link')->setId(8),
        ]);

    $result = $product->getTypeInstance(true)->prepareForCartAdvanced(
        new \Maho\DataObject(['qty' => 1, 'links' => $links]),
        $product,
        Mage_Catalog_Model_Product_Type_Abstract::PROCESS_MODE_FULL,
    );

    return is_string($result) ? $result : (string) $product->getCustomOption('downloadable_link_ids')?->getValue();
}

describe('Mage_Downloadable_Model_Product_Type::prepareForCartAdvanced()', function () {
    it('adds the posted links of the product', function (array $links, string $expected): void {
        expect(downloadablePrepare($links))->toBe($expected);
    })->with([
        'one link' => [['8'], '8'],
        'two links' => [['7', '8'], '7,8'],
        'integer IDs' => [[7], '7'],
        'link of another product' => [['8', '99'], '8'],
    ]);

    it('asks for a link when the request sends no list of links', function (mixed $links): void {
        expect(downloadablePrepare($links))->toBe('Please specify product link(s).');
    })->with([
        'one value' => ['7'],
        'nested list' => [[['7']]],
        'link of another product' => [['99']],
    ]);
});
