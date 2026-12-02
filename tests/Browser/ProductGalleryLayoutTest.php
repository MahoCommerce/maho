<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\Browser\MahoServer;
use Tests\MahoBrowserTestCase;

uses(MahoBrowserTestCase::class)->group('browser');

const GALLERY_IMAGE_COUNT = 4;

afterEach(function () {
    $config = Mage::getModel('core/config');
    $config->deleteConfig(Mage_Catalog_Block_Product_View_Media::XML_PATH_GALLERY_LAYOUT);
    $config->deleteConfig(Mage_Catalog_Block_Product_View_Media::XML_PATH_GALLERY_GRID_COLUMNS);
    $config->deleteConfig(Mage_Catalog_Block_Product_View_Media::XML_PATH_GALLERY_PHONE_LAYOUT);
    Mage::app()->getStore()->resetConfig();
    Mage::app()->cleanCache();
});

function setGalleryLayout(string $layout, int $columns = 2, string $phoneLayout = 'carousel'): void
{
    $config = Mage::getModel('core/config');
    $config->saveConfig(Mage_Catalog_Block_Product_View_Media::XML_PATH_GALLERY_LAYOUT, $layout);
    $config->saveConfig(Mage_Catalog_Block_Product_View_Media::XML_PATH_GALLERY_GRID_COLUMNS, (string) $columns);
    $config->saveConfig(Mage_Catalog_Block_Product_View_Media::XML_PATH_GALLERY_PHONE_LAYOUT, $phoneLayout);
    Mage::app()->getStore()->resetConfig();
    Mage::app()->cleanCache();
}

/**
 * The URL of a new simple product with GALLERY_IMAGE_COUNT gallery images. The sample
 * products have one image each.
 */
function galleryProductUrl(): string
{
    $dir = Mage::getBaseDir('var') . '/tmp/gallery-layout-test';
    @mkdir($dir, 0777, true);

    $product = Mage::getModel('catalog/product')
        ->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)
        ->setName('Gallery Layout Test')
        ->setSku('gallery-layout-' . uniqid())
        ->setPrice(10.00)
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)
        ->setAttributeSetId(4)
        ->setWebsiteIds([1]);

    for ($i = 0; $i < GALLERY_IMAGE_COUNT; $i++) {
        $image = imagecreatetruecolor(400, 400);
        imagefill($image, 0, 0, imagecolorallocate($image, 60 * $i, 120, 200 - 40 * $i));
        $file = "{$dir}/gallery-{$i}.png";
        imagepng($image, $file);
        $product->addImageToMediaGallery($file, $i === 0 ? ['image', 'small_image', 'thumbnail'] : null, false, false);
    }

    $product->save();

    return '/catalog/product/view/id/' . (int) $product->getId() . '/';
}

const VISIBLE_GALLERY_IMAGES = "[...document.querySelectorAll('.product-image-gallery img')].filter(i => i.checkVisibility()).length";

it('shows every gallery image in the grid layout', function () {
    setGalleryLayout('grid', 2);

    $page = visit(MahoServer::baseUrl() . galleryProductUrl());
    waitForPageLoad($page, '.product-image-gallery');

    expect($page->script(VISIBLE_GALLERY_IMAGES))->toBe(GALLERY_IMAGE_COUNT)
        ->and($page->script("getComputedStyle(document.querySelector('.more-views')).display"))->toBe('none')
        ->and($page->script("getComputedStyle(document.querySelector('.product-image-gallery')).gridTemplateColumns.split(' ').length"))->toBe(2);

    $page->click('.product-image-gallery img:nth-of-type(3)')
        ->assertPresent('.fullscreen-gallery');
    waitForScript($page, "document.querySelector('.fg-scroll').scrollLeft > 0");
});

it('shows one image and the thumbnails at its left in the left layout', function () {
    setGalleryLayout('left');

    $page = visit(MahoServer::baseUrl() . galleryProductUrl());
    waitForPageLoad($page, '.product-image-thumbs');

    expect($page->script(VISIBLE_GALLERY_IMAGES))->toBe(1)
        ->and($page->script(
            "document.querySelector('.more-views').getBoundingClientRect().right"
            . " <= document.querySelector('.product-image-gallery').getBoundingClientRect().left",
        ))->toBeTrue();
});

it('marks the thumbnail of the visible image as the current one', function () {
    setGalleryLayout('left');

    $page = visit(MahoServer::baseUrl() . galleryProductUrl());
    waitForPageLoad($page, '.product-image-thumbs');

    $current = "[...document.querySelectorAll('.thumb-link')].map(l => l.getAttribute('aria-current') ?? '-').join(',')";
    expect($page->script($current))->toBe('true,-,-,-');

    $page->click('.thumb-link[data-image-index="2"]');
    waitForScript($page, "{$current} === '-,-,true,-'");
});

it('shows the thumbnails at the right of the image in the right layout', function () {
    setGalleryLayout('right');

    $page = visit(MahoServer::baseUrl() . galleryProductUrl());
    waitForPageLoad($page, '.product-image-thumbs');

    expect($page->script(
        "document.querySelector('.more-views').getBoundingClientRect().left"
        . " >= document.querySelector('.product-image-gallery').getBoundingClientRect().right",
    ))->toBeTrue();
});

it('shows one image and the thumbnails below it on a phone in the below phone layout', function (string $layout) {
    setGalleryLayout($layout, phoneLayout: 'below');

    $page = visit(MahoServer::baseUrl() . galleryProductUrl())->on()->mobile()->assertPresent('.product-image-gallery');
    waitForPageLoad($page, '.product-image-thumbs');

    expect($page->script(VISIBLE_GALLERY_IMAGES))->toBe(1)
        ->and($page->script("document.querySelector('.more-views').checkVisibility()"))->toBeTrue()
        ->and($page->script("document.querySelector('.gallery-counter')"))->toBeNull();
})->with(['below', 'grid']);

it('shows a swipe carousel with a counter on a phone', function (string $layout) {
    setGalleryLayout($layout);

    $page = visit(MahoServer::baseUrl() . galleryProductUrl())->on()->mobile()->assertPresent('.product-image-gallery');
    waitForPageLoad($page, '.gallery-counter');

    $gallery = "document.querySelector('.product-image-gallery')";
    expect($page->script("{$gallery}.scrollWidth > {$gallery}.clientWidth"))->toBeTrue()
        ->and($page->script("getComputedStyle(document.querySelector('.more-views')).display"))->toBe('none')
        ->and($page->text('.gallery-counter'))->toBe('1 / ' . GALLERY_IMAGE_COUNT);

    $page->script("{$gallery}.scrollTo({left: {$gallery}.clientWidth})");
    waitForScript($page, "document.querySelector('.gallery-counter').textContent === '2 / " . GALLERY_IMAGE_COUNT . "'");

    $page->click('.product-image-gallery img:nth-of-type(3)')
        ->assertPresent('.fullscreen-gallery');
    waitForScript($page, "document.querySelector('.fg-scroll').scrollLeft > 0");
})->with(['below', 'grid']);

function swatchScriptPage(): mixed
{
    $page = visit(MahoServer::baseUrl() . galleryProductUrl());
    waitForPageLoad($page, '.product-image-gallery');

    $code = file_get_contents(dirname(__DIR__, 2) . '/public/skin/frontend/base/default/js/configurableswatches/product-media.js');
    $page->script('window.eval(' . json_encode($code) . ')');
    waitForScript($page, "typeof ConfigurableMediaImages === 'object'");

    return $page;
}

it('keeps the image of the last swatch call when an earlier image loads late', function () {
    $page = swatchScriptPage();

    $result = $page->script("(() => {
        const late = document.createElement('img');
        late.src = '/media/swatch-race-' + Date.now() + '.png';
        const fast = document.createElement('img');
        ConfigurableMediaImages.swapImage(late);
        ConfigurableMediaImages.swapImage(fast);
        late.dispatchEvent(new Event('load'));
        return [fast.classList.contains('visible'), late.classList.contains('visible')].join();
    })()");

    expect($result)->toBe('true,false');
});

it('keeps the clicked thumbnail when a swatch image loads late', function () {
    $page = swatchScriptPage();

    $result = $page->script("(() => {
        const late = document.createElement('img');
        late.src = '/media/swatch-race-' + Date.now() + '.png';
        ConfigurableMediaImages.swapImage(late);
        ProductMediaManager.swapImage(document.querySelector('#image-2'));
        late.dispatchEvent(new Event('load'));
        return late.classList.contains('visible');
    })()");

    expect($result)->toBeFalse();
});

it('removes the gallery spinner when a swatch image fails to load', function () {
    $page = swatchScriptPage();

    $result = $page->script("(() => {
        const bad = document.createElement('img');
        bad.src = '/media/swatch-missing-' + Date.now() + '.png';
        ConfigurableMediaImages.swapImage(bad);
        bad.dispatchEvent(new Event('error'));
        return [
            document.querySelector('.product-image-gallery').classList.contains('loading'),
            bad.classList.contains('visible'),
            document.querySelectorAll('.product-image-gallery .visible').length,
        ].join();
    })()");

    expect($result)->toBe('false,false,1');
});

it('keeps the image of the last swatch call in a product list', function () {
    $page = swatchScriptPage();

    $result = $page->script("(() => {
        const wrapper = document.createElement('div');
        const original = document.createElement('img');
        original.id = 'product-collection-image-999999';
        wrapper.append(original);
        document.body.append(wrapper);
        const late = document.createElement('img');
        late.className = 'product-collection-image-999999';
        late.src = '/media/list-race-' + Date.now() + '.png';
        const fast = document.createElement('img');
        fast.className = 'product-collection-image-999999';
        ConfigurableMediaImages.swapListImage(999999, late);
        ConfigurableMediaImages.swapListImage(999999, fast);
        const spinner = wrapper.classList.contains('loading');
        late.dispatchEvent(new Event('load'));
        return [spinner, fast.isConnected, late.isConnected].join();
    })()");

    expect($result)->toBe('false,true,false');
});

it('keeps the swatch image when a thumbnail loads late', function () {
    $page = swatchScriptPage();

    $result = $page->script("(() => {
        const thumb = document.querySelector('#image-2');
        const hidden = thumb.cloneNode();
        hidden.id = 'image-late';
        hidden.src = '/media/thumb-race-' + Date.now() + '.png';
        document.querySelector('.product-image-gallery').append(hidden);
        ProductMediaManager.swapImage(hidden);
        const swatch = document.createElement('img');
        ConfigurableMediaImages.swapImage(swatch);
        hidden.dispatchEvent(new Event('load'));
        return [swatch.classList.contains('visible'), hidden.classList.contains('visible')].join();
    })()");

    expect($result)->toBe('true,false');
});

/**
 * A fallback where the top color and the frame color both have the option "Antracite". Child 12
 * is the only child with size 120x80, top Antracite and frame Antracite. The label list of
 * "antracite" holds the children of both attributes.
 */
const SHARED_LABEL_FALLBACK = "ConfigurableMediaImages.setImageFallback(999999, {
    option_labels: {
        antracite: {configurable_product: {small_image: null, base_image: null}, products: [11, 12, 14, 13]},
        bianco: {configurable_product: {small_image: null, base_image: null}, products: [13, 11]},
    },
    option_products: {101: [11, 12, 14], 102: [13], 201: [12, 13, 14], 202: [11]},
    small_image: {11: '/c11.jpg', 12: '/c12.jpg', 13: '/c13.jpg', 14: '/c14.jpg'},
    base_image: {11: '/c11.jpg', 12: '/c12.jpg', 13: '/c13.jpg', 14: '/c14.jpg'},
});";

it('shows the image of the child that matches every selected option when two attributes share a label', function () {
    $page = swatchScriptPage();

    $result = $page->script('(() => {
        ' . SHARED_LABEL_FALLBACK . "
        ConfigurableMediaImages.imageType = 'base_image';
        window.optionsPrice = {productId: 999999};
        const options = document.createElement('div');
        options.className = 'product-options';
        const selects = [
            {label: '120x80', id: 301, products: [11, 12, 13]},
            {label: 'antracite', id: 101, products: [11, 12, 14]},
            {label: 'antracite', id: 201, products: [12, 13, 14]},
        ].map((selected) => {
            const select = document.createElement('select');
            select.className = 'super-attribute-select';
            select.add(new Option('', ''));
            const option = new Option(selected.label, selected.id, true, true);
            option.setAttribute('data-label', selected.label);
            option.config = {id: selected.id, products: selected.products};
            select.add(option);
            options.append(select);
            return select;
        });
        document.body.append(options);
        let shown = null;
        ConfigurableMediaImages.swapImage = (image) => { shown = image.getAttribute('src'); };
        ConfigurableMediaImages.updateImage(selects[2]);
        return shown;
    })()");

    expect($result)->toBe('/c12.jpg');
});

it('shows the image of a child with the clicked option in a product list when two attributes share a label', function () {
    $page = swatchScriptPage();

    $result = $page->script('(() => {
        ' . SHARED_LABEL_FALLBACK . "
        ConfigurableMediaImages.imageType = 'small_image';
        let shown = null;
        ConfigurableMediaImages.swapListImage = (productId, image) => { shown = image.getAttribute('src'); };
        ConfigurableMediaImages.swapListImageByOption(999999, 'antracite', '201');
        return shown;
    })()");

    expect($result)->toBe('/c12.jpg');
});
