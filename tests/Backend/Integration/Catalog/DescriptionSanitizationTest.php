<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * WYSIWYG-enabled catalog attributes (product description/short_description, category
 * description) are rendered through the template processor, so they may hold template
 * directives. They are sanitized on save without those directives being mangled.
 */
describe('product description sanitization', function (): void {
    beforeEach(function (): void {
        $this->product = Mage::getModel('catalog/product');
        $this->product->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)
            ->setSku('desc-sanitization-' . uniqid())
            ->setName('Description Sanitization')
            ->setPrice(10.00)
            ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
            ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
            ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)
            ->setAttributeSetId(4)
            ->setWebsiteIds([1]);
    });

    afterEach(function (): void {
        if ($this->product->getId()) {
            $this->product->delete();
        }
    });

    it('preserves template directives through save', function (): void {
        $this->product->setDescription('<p><img src="{{media url="wysiwyg/a.webp"}}" alt=""></p>')
            ->setShortDescription('<p>{{store url="checkout/cart"}}</p>')
            ->save();

        $loaded = Mage::getModel('catalog/product')
            ->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)
            ->load($this->product->getId());

        expect($loaded->getDescription())->toContain('{{media url="wysiwyg/a.webp"}}')
            ->and($loaded->getDescription())->not->toContain('%7B%7B')
            ->and($loaded->getShortDescription())->toContain('{{store url="checkout/cart"}}');
    });

    it('strips malicious markup in a mass update of attributes', function (): void {
        $this->product->setDescription('<p>before</p>')->save();

        Mage::getSingleton('catalog/product_action')->updateAttributes(
            [(int) $this->product->getId()],
            ['description' => '<p>after</p><img src="x" onerror="alert(1)">', 'status' => Mage_Catalog_Model_Product_Status::STATUS_ENABLED],
            Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID,
        );

        $loaded = Mage::getModel('catalog/product')
            ->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)
            ->load($this->product->getId());

        expect($loaded->getDescription())->toContain('after')
            ->and($loaded->getDescription())->not->toContain('onerror')
            ->and((int) $loaded->getStatus())->toBe(Mage_Catalog_Model_Product_Status::STATUS_ENABLED);
    });

    it('gives the product of a fast update the values that the mass update wrote', function (): void {
        $this->product->setDescription('<p>before</p>')->save();

        Mage::getService('catalog/product')->updateWithoutSave(
            $this->product,
            ['description' => '<p>after</p><img src="x" onerror="alert(1)">'],
        );

        expect($this->product->getDescription())->toContain('after')
            ->and($this->product->getDescription())->not->toContain('onerror');
    });

    it('strips malicious markup on save', function (): void {
        $this->product->setDescription('<p onclick="alert(1)">hi</p><script>alert(document.cookie)</script>')
            ->setShortDescription('{{a<script>alert(2)</script>}}')
            ->save();

        $loaded = Mage::getModel('catalog/product')
            ->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)
            ->load($this->product->getId());

        expect($loaded->getDescription())->not->toContain('<script')
            ->and($loaded->getDescription())->not->toContain('onclick')
            ->and($loaded->getShortDescription())->not->toContain('<script');
    });

    it('does not force description links into a new tab', function (): void {
        $this->product->setDescription('<a href="/checkout/cart">Cart</a>')->save();

        $loaded = Mage::getModel('catalog/product')
            ->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)
            ->load($this->product->getId());

        expect($loaded->getDescription())->not->toContain('target="_blank"');
    });

    it('leaves non-WYSIWYG attributes untouched', function (): void {
        // Only attributes the frontend renders through the template processor are filtered;
        // purifying a plain-text attribute would entity-encode it and then double-escape on output.
        $this->product->setName('Tools & Hardware <3')->save();

        $loaded = Mage::getModel('catalog/product')
            ->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)
            ->load($this->product->getId());

        expect($loaded->getName())->toBe('Tools & Hardware <3');
    });
});

describe('catalog description sanitization when directive parsing is disabled', function (): void {
    afterEach(function (): void {
        foreach (Mage::app()->getStores() as $store) {
            $store->setConfig(Mage_Catalog_Helper_Data::CONFIG_PARSE_URL_DIRECTIVES, 1);
        }
    });

    it('stores the directive intact rather than mangling it', function (): void {
        // Regression: saving used to run the plain filter whenever any store view had directive
        // parsing off, which rewrote a WYSIWYG-inserted {{media url="..."}} into a broken
        // %7B%7B… URL — permanently, for every store, over a per-store performance setting.
        // The storefront strips what it cannot resolve, so the stored value stays authoritative.
        foreach (Mage::app()->getStores() as $store) {
            $store->setConfig(Mage_Catalog_Helper_Data::CONFIG_PARSE_URL_DIRECTIVES, 0);
        }

        $product = Mage::getModel('catalog/product');
        $product->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)
            ->setSku('directive-parsing-off-' . uniqid())
            ->setName('Directive Parsing Off')
            ->setPrice(10.00)
            ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
            ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
            ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)
            ->setAttributeSetId(4)
            ->setWebsiteIds([1])
            ->setDescription('<img src="{{media url="wysiwyg/photo.jpg"}}" alt="Product photo">')
            ->save();

        $loaded = Mage::getModel('catalog/product')
            ->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)
            ->load($product->getId());

        expect($loaded->getDescription())->toContain('{{media url="wysiwyg/photo.jpg"}}')
            ->and($loaded->getDescription())->not->toContain('%7B%7B');

        $product->delete();
    });

    it('does not let an unresolvable directive reach the page', function (): void {
        // The storefront, not the save, is where a directive that will not resolve is neutralized.
        foreach (Mage::app()->getStores() as $store) {
            $store->setConfig(Mage_Catalog_Helper_Data::CONFIG_PARSE_URL_DIRECTIVES, 0);
        }

        $stored = Mage::getSingleton('core/input_filter_maliciousCode')->filterPreservingDirectives(
            '<img src="{{media url="a.jpg" onerror="alert(document.cookie)"}}">',
            false,
            Mage::helper('catalog')->getPageTemplateProcessor(),
        );

        expect(Mage_Core_Model_Input_Filter_MaliciousCode::stripDirectives($stored))
            ->not->toContain('onerror');
    });
});

describe('category description sanitization', function (): void {
    it('preserves directives and strips malicious markup on save', function (): void {
        $category = Mage::getModel('catalog/category');
        $category->setName('Description Sanitization ' . uniqid())
            ->setPath('1/2')
            ->setIsActive(1)
            ->setAttributeSetId($category->getDefaultAttributeSetId())
            ->setDescription('<p><img src="{{media url="wysiwyg/a.webp"}}" alt=""></p><script>alert(1)</script>')
            ->save();

        $loaded = Mage::getModel('catalog/category')->load($category->getId());

        expect($loaded->getDescription())->toContain('{{media url="wysiwyg/a.webp"}}')
            ->and($loaded->getDescription())->not->toContain('<script');

        $category->delete();
    });

    it('keeps and renders a widget directive in the description', function (): void {
        $directive = '{{widget type="cms/widget_youtube" video="dQw4w9WgXcQ" title="Demo"}}';
        $category = Mage::getModel('catalog/category');
        $category->setName('Widget Description ' . uniqid())
            ->setPath('1/2')
            ->setIsActive(1)
            ->setAttributeSetId($category->getDefaultAttributeSetId())
            ->setDescription('<p>Before</p>' . $directive . '<p>After</p>')
            ->save();

        try {
            $loaded = Mage::getModel('catalog/category')->load($category->getId());

            expect($loaded->getDescription())->toContain($directive);

            $html = Mage::app()->emulate(
                (int) Mage::app()->getDefaultStoreView()->getId(),
                fn(): string => (string) Mage::helper('catalog/output')->categoryAttribute(
                    $loaded,
                    (string) $loaded->getDescription(),
                    'description',
                ),
            );

            expect($html)->toContain('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ')
                ->and($html)->not->toContain('{{widget');
        } finally {
            $category->delete();
        }
    });
});
