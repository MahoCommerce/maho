<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The link and sample rows of the product edit page go into a JavaScript template that puts each value into an HTML
 * attribute as it is, so the blocks escape the URLs.
 */
beforeEach(function (): void {
    $url = 'https://example.com/a"><img src=x onerror=alert(1)>';
    $type = $this->getMockBuilder(Mage_Downloadable_Model_Product_Type::class)
        ->onlyMethods(['getLinks', 'getSamples'])
        ->getMock();
    $type->method('getLinks')->willReturn([
        Mage::getModel('downloadable/link')->setData(['link_id' => 9, 'title' => 'Link', 'link_url' => $url, 'sample_url' => $url]),
    ]);
    $samples = Mage::getResourceModel('downloadable/sample_collection');
    $samples->addItem(Mage::getModel('downloadable/sample')->setData(['sample_id' => 3, 'title' => 'Sample', 'sample_url' => $url]));
    (fn() => $this->_setIsLoaded())->call($samples);
    $type->method('getSamples')->willReturn($samples);
    $product = Mage::getModel('catalog/product')->setStoreId(0);
    $product->setTypeInstance($type, true);
    Mage::register('product', $product);
    Mage::register('current_product', $product);
    $this->escaped = 'https://example.com/a&quot;&gt;&lt;img src=x onerror=alert(1)&gt;';
});

it('escapes the URLs of a link', function (): void {
    $row = Mage::app()->getLayout()->createBlock('downloadable/adminhtml_catalog_product_edit_tab_downloadable_links')->getLinkData()[0];

    expect($row->getLinkUrl())->toBe($this->escaped)
        ->and($row->getSampleUrl())->toBe($this->escaped);
});

it('escapes the URL of a sample', function (): void {
    $row = Mage::app()->getLayout()->createBlock('downloadable/adminhtml_catalog_product_edit_tab_downloadable_samples')->getSampleData()[0];

    expect($row->getSampleUrl())->toBe($this->escaped);
});
