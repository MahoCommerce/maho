<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The observers of catalog_product_prepare_save read the fields of the admin product form. The custom option API
 * gives them an empty request, so the body of the API call cannot write the links or the bundle options.
 */
it('gives the observers of the product save a request without the POST fields of the API call', function (): void {
    Mage::app()->addEventArea('adminhtml');
    $_POST['downloadable'] = ['link' => [['link_id' => '12', 'is_delete' => '1']]];
    $_POST['bundle_options'] = [['option_id' => '12', 'delete' => '1']];
    $product = $this->createPartialMock(Mage_Catalog_Model_Product::class, ['save']);
    $api = new class extends Mage_Catalog_Model_Product_Option_Api {
        public function saveOption(Mage_Catalog_Model_Product $product, array $data): void
        {
            $this->_saveProductCustomOption($product, $data);
        }
    };

    try {
        $api->saveOption($product, ['title' => 'Engraving', 'type' => 'field']);
    } finally {
        unset($_POST['downloadable'], $_POST['bundle_options']);
    }

    expect($product->getDownloadableData())->toBeNull()
        ->and($product->getBundleOptionsData())->toBeNull();
});
