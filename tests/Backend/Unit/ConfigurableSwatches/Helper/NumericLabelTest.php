<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('a configurable product with images labeled 08 and 8', function (): void {
    beforeEach(function (): void {
        Mage::app()->setCurrentStore((int) Mage::app()->getDefaultStoreView()->getId());
        Mage::app()->getStore()->setConfig(Mage_ConfigurableSwatches_Helper_Data::CONFIG_PATH_ENABLED, '1');

        $images = [
            ['value_id' => 1, 'label' => '08', 'file' => '/0/8/08.jpg'],
            ['value_id' => 2, 'label' => '8', 'file' => '/8/_/8.jpg'],
        ];
        $galleryImages = new Maho\Data\Collection();
        foreach ($images as $image) {
            $galleryImages->addItem(new Maho\DataObject(['id' => $image['value_id'], ...$image]));
        }
        $this->product = Mage::getModel('catalog/product')->setId(900000)
            ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE)
            ->setData('media_gallery', ['images' => $images])
            ->setData('media_gallery_images', $galleryImages)
            ->setChildAttributeLabelMapping([
                '8' => ['product_ids' => [900001], 'label' => '8', 'default_label' => '8', 'labels' => ['8']],
            ]);
    });

    it('gives the option 8 the swatch image labeled 8', function (): void {
        $helper = new Mage_ConfigurableSwatches_Helper_Productimg();
        $helper->indexProductImages($this->product, ['8']);

        expect($helper->getProductImgByLabel('8', $this->product, 'standard')?->getFile())->toBe('/8/_/8.jpg');
    });

    it('swaps the main image of the option 8 to the image labeled 8', function (): void {
        $helper = new class extends Mage_ConfigurableSwatches_Helper_Mediafallback {
            #[\Override]
            protected function _resizeProductImage(
                Mage_Catalog_Model_Product $product,
                string $type,
                bool $keepFrame,
                ?string $image = null,
                bool $placeholder = false,
            ): string|false {
                return $image ?? false;
            }
        };

        $fallback = $helper->getConfigurableImagesFallbackArray($this->product, ['image']);

        expect($fallback['option_labels']['8']['configurable_product']['base_image'])->toBe('/8/_/8.jpg');
    });

    it('hides only the image labeled 8 from the gallery', function (): void {
        $helper = new Mage_ConfigurableSwatches_Helper_Productimg();
        $isShown = fn(string $label): bool => $helper->filterImageInGallery($this->product, new Maho\DataObject(['label' => $label]));

        expect($isShown('8'))->toBeFalse()
            ->and($isShown('08'))->toBeTrue();
    });
});
