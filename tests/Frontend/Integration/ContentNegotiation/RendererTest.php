<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

function rdRender(string $alias): ?string
{
    /** @var Maho_ContentNegotiation_Model_Renderer_RendererInterface $renderer */
    $renderer = Mage::getModel($alias);
    return $renderer->render();
}

function rdLoadProduct(string $typeId): ?Mage_Catalog_Model_Product
{
    $productId = Mage::getResourceModel('catalog/product_collection')
        ->addAttributeToFilter('type_id', $typeId)
        ->addAttributeToFilter('status', Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setPageSize(1)
        ->getFirstItem()
        ->getId();
    if (!$productId) {
        return null;
    }
    return Mage::getModel('catalog/product')->setStoreId(Mage::app()->getStore()->getId())->load($productId);
}

beforeEach(function () {
    Mage::app()->setCurrentStore(Mage::app()->getDefaultStoreView());
});

describe('converter', function () {
    test('decodes text entities but keeps angle brackets escaped', function () {
        $markdown = Mage::getSingleton('contentnegotiation/converter')
            ->toMarkdown('<p><a href="/x">Tops &amp; Blouses</a> &copy; &#8364; &lt;tag&gt;</p>');

        expect($markdown)->toBe('[Tops & Blouses](/x) © € &lt;tag&gt;');
    });

    test('converts a table instead of flattening it', function () {
        $markdown = Mage::getSingleton('contentnegotiation/converter')
            ->toMarkdown('<table><tr><th>Size</th><th>Fit</th></tr><tr><td>M</td><td>Regular</td></tr></table>');

        expect($markdown)->toBe("| Size | Fit |\n|---|---|\n| M | Regular |");
    });

    test('drops a layout wrapper but keeps its content', function () {
        $markdown = Mage::getSingleton('contentnegotiation/converter')
            ->toMarkdown('<div class="std"><p>Hello <span class="hl">world</span>.</p></div>');

        expect($markdown)->toBe('Hello world.');
    });
});

describe('text', function () {
    test('keeps angle brackets escaped and a link label safe in a table', function () {
        $renderer = new class extends Maho_ContentNegotiation_Model_Renderer_AbstractRenderer {
            #[\Override]
            public function render(): ?string
            {
                return null;
            }

            public function textOf(string $html): string
            {
                return $this->text($html);
            }

            public function linkTo(string $label, string $url): string
            {
                return $this->link($label, $url);
            }
        };

        expect($renderer->textOf('Use &lt;b&gt;only&lt;/b&gt; indoors'))->toBe('Use &lt;b&gt;only&lt;/b&gt; indoors');
        expect($renderer->linkTo('Shirt | Blue [XL]', '/shirt'))->toBe('[Shirt \\| Blue XL](/shirt)');
    });
});

function rdRegisterConfigurableProduct(): Mage_Catalog_Model_Product
{
    $product = rdLoadProduct(Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE);
    if ($product === null) {
        test()->markTestSkipped('No configurable product in the sample data.');
    }
    Mage::register('current_product', $product);
    Mage::register('product', $product);
    return $product;
}

function rdWithVariantsObserver(object $observer, callable $render): mixed
{
    $app = Mage::app();
    $property = new ReflectionProperty($app, '_events');
    $original = $property->getValue($app);
    $events = $original;
    $events['global']['contentnegotiation_product_variants_build'] = ['observers' => [
        'rd_variants_probe' => [
            'type' => 'singleton',
            'model' => 'rd_variants_probe',
            'method' => 'handle',
        ],
    ]];
    Mage::register('_singleton/rd_variants_probe', $observer, true);
    $property->setValue($app, $events);
    try {
        return $render();
    } finally {
        $property->setValue($app, $original);
        Mage::unregister('_singleton/rd_variants_probe');
    }
}

function rdMarkdownPrice(Mage_Catalog_Model_Product $product, float $price): string
{
    $display = Mage::helper('structureddata')->getDisplayPrice($product, $price);
    $formatted = (string) Mage::app()->getStore()->formatPrice($display, false);
    return str_replace(['<', '>'], ['&lt;', '&gt;'], Mage::helper('core/string')->htmlToText($formatted));
}

describe('product', function () {
    test('renders the facts and the description without html', function () {
        $product = loadSimplePricedProduct();
        Mage::register('current_product', $product);
        Mage::register('product', $product);

        $markdown = rdRender('contentnegotiation/renderer_product');

        expect($markdown)->toStartWith('# ' . $product->getName() . "\n")
            ->toContain('- SKU: ' . $product->getSku())
            ->toContain('- Price: ')
            ->toContain('- Availability: ')
            ->toContain('- URL: ' . $product->getProductUrl())
            ->not->toContain('<');
    });

    test('lists every enabled child of a configurable product', function () {
        $product = rdLoadProduct(Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE);
        if ($product === null) {
            $this->markTestSkipped('No configurable product in the sample data.');
        }
        Mage::register('current_product', $product);
        Mage::register('product', $product);

        /** @var Mage_Catalog_Model_Product_Type_Configurable $type */
        $type = $product->getTypeInstance(true);
        $children = array_filter(
            $type->getUsedProducts(null, $product),
            fn(Mage_Catalog_Model_Product $child): bool => (int) $child->getStatus() === Mage_Catalog_Model_Product_Status::STATUS_ENABLED,
        );
        if ($children === []) {
            $this->markTestSkipped('The configurable product has no enabled child.');
        }

        $markdown = rdRender('contentnegotiation/renderer_product');

        expect($markdown)->toContain('## Options');
        foreach ($children as $child) {
            expect($markdown)->toContain('| ' . $child->getSku() . ' |');
        }
    });

    test('returns null without a product', function () {
        expect(rdRender('contentnegotiation/renderer_product'))->toBeNull();
    });

    describe('product variants event', function () {
        test('dispatches the default variants with the product, attributes and renderer', function () {
            $product = rdRegisterConfigurableProduct();
            $observer = new class {
                /** @var list<array<string, mixed>> */
                public array $events = [];

                public function handle(Maho\Event\Observer $observer): void
                {
                    $event = $observer->getEvent();
                    $this->events[] = [
                        'product' => $event->getProduct(),
                        'attributes' => $event->getAttributes(),
                        'variants' => $event->getVariants(),
                        'renderer' => $event->getRenderer(),
                    ];
                }
            };

            rdWithVariantsObserver($observer, fn() => rdRender('contentnegotiation/renderer_product'));

            expect($observer->events)->toHaveCount(1);
            $event = $observer->events[0];
            /** @var Mage_Catalog_Model_Product_Type_Configurable $type */
            $type = $product->getTypeInstance(true);
            expect($event['product'])->toBe($product)
                ->and($event['attributes'])->toBe($type->getConfigurableAttributesAsArray($product))
                ->and($event['renderer'])->toBeInstanceOf(Maho_ContentNegotiation_Model_Renderer_Product::class)
                ->and($event['variants'])->toBeInstanceOf(Maho\DataObject::class);

            $variants = $event['variants']->getData('variants');
            expect($variants)->toBeArray()->not->toBeEmpty();
            $codes = array_map(
                static fn(array $attribute): string => (string) $attribute['attribute_code'],
                $event['attributes'],
            );
            foreach ($variants as $variant) {
                expect(array_keys($variant))->toContain('child', 'sku', 'attributes', 'price', 'availability')
                    ->and($variant['child'])->toBeInstanceOf(Mage_Catalog_Model_Product::class)
                    ->and($variant['sku'])->toBe((string) $variant['child']->getSku())
                    ->and(array_keys($variant['attributes']))->toBe($codes)
                    ->and($variant['price'])->toBeFloat()
                    ->and($variant['availability'])->toBeString()->not->toBe('');
            }
        });

        test('renders variants modified, added and removed by the event', function () {
            $product = rdRegisterConfigurableProduct();
            $observer = new class {
                /** @var list<string> */
                public array $originalSkus = [];

                public function handle(Maho\Event\Observer $observer): void
                {
                    $transport = $observer->getEvent()->getVariants();
                    $variants = $transport->getData('variants');
                    $this->originalSkus = array_column($variants, 'sku');
                    $first = $variants[0];
                    $first['attributes'] = array_map(static fn(): string => 'Observer label', $first['attributes']);
                    $first['sku'] = 'OBSERVER-SKU-1';
                    $first['price'] = 123.45;
                    $first['availability'] = 'Made | to order';
                    $first['extra'] = 'allowed';
                    $variants = [
                        $first,
                        [
                            'child' => null,
                            'sku' => 'OBSERVER-SKU-2',
                            'attributes' => array_map(static fn(): string => 'Synthetic', $first['attributes']),
                            'price' => 54.32,
                            'availability' => 'Preorder',
                        ],
                    ];
                    $transport->setData('variants', $variants);
                }
            };

            $markdown = rdWithVariantsObserver($observer, fn() => rdRender('contentnegotiation/renderer_product'));

            expect($markdown)
                ->toContain('Observer label')
                ->toContain('| OBSERVER-SKU-1 | ' . rdMarkdownPrice($product, 123.45) . ' | Made \\| to order |')
                ->toContain('| OBSERVER-SKU-2 | ' . rdMarkdownPrice($product, 54.32) . ' | Preorder |');
            foreach ($observer->originalSkus as $sku) {
                expect($markdown)->not->toContain('| ' . $sku . ' |');
            }
        });

        test('omits the Options section when the event leaves no variants', function () {
            rdRegisterConfigurableProduct();
            $observer = new class {
                public function handle(Maho\Event\Observer $observer): void
                {
                    $observer->getEvent()->getVariants()->setData('variants', []);
                }
            };

            $markdown = rdWithVariantsObserver($observer, fn() => rdRender('contentnegotiation/renderer_product'));

            expect($markdown)->not->toContain('## Options')->not->toContain('| SKU |');
        });

        test('rejects malformed variant data from the transport', function (mixed $invalid) {
            rdRegisterConfigurableProduct();
            $observer = new readonly class ($invalid) {
                public function __construct(private mixed $invalid) {}

                public function handle(Maho\Event\Observer $observer): void
                {
                    $observer->getEvent()->getVariants()->setData('variants', $this->invalid);
                }
            };

            expect(fn() => rdWithVariantsObserver($observer, fn() => rdRender('contentnegotiation/renderer_product')))
                ->toThrow(InvalidArgumentException::class);
        })->with([
            'not a list' => ['invalid'],
            'missing keys' => [[['sku' => 'X']]],
            'invalid child' => [[['child' => 'not-a-product', 'sku' => 'X', 'attributes' => [], 'price' => 10.0, 'availability' => 'In stock']]],
            'non numeric price' => [[['child' => null, 'sku' => 'X', 'attributes' => [], 'price' => 'free', 'availability' => 'In stock']]],
        ]);

        test('does not dispatch the event for a simple product', function () {
            $product = loadSimplePricedProduct();
            Mage::register('current_product', $product);
            Mage::register('product', $product);
            $observer = new class {
                public int $calls = 0;

                public function handle(Maho\Event\Observer $observer): void
                {
                    $this->calls++;
                }
            };

            rdWithVariantsObserver($observer, fn() => rdRender('contentnegotiation/renderer_product'));

            expect($observer->calls)->toBe(0);
        });
    });
});

describe('category', function () {
    test('renders the name and the subcategories', function () {
        $store = Mage::app()->getStore();
        $category = Mage::getResourceModel('catalog/category_collection')
            ->setStoreId($store->getId())
            ->addAttributeToSelect(['name', 'description'])
            ->addAttributeToFilter('parent_id', $store->getRootCategoryId())
            ->addAttributeToFilter('is_active', 1)
            ->setPageSize(1)
            ->getFirstItem();
        if (!$category->getId()) {
            $this->markTestSkipped('No active category in the sample data.');
        }
        Mage::register('current_category', $category);

        $markdown = rdRender('contentnegotiation/renderer_category');

        expect($markdown)->toStartWith('# ' . $category->getName() . "\n")
            ->not->toContain('<');
        if ($category->getChildrenCategories()->count() > 0) {
            expect($markdown)->toContain('## Subcategories');
        }
        if ($category->getDisplayMode() !== Mage_Catalog_Model_Category::DM_PAGE) {
            expect($markdown)->toContain('## Products')->not->toContain('Next page');
        }
        expect(Mage::getModel('contentnegotiation/renderer_category')->getCacheTags())
            ->toContain(Mage_Catalog_Model_Category::CACHE_TAG . '_' . $category->getId(), Mage_Catalog_Model_Product::CACHE_TAG);
    });
});

describe('cms page', function () {
    test('converts the page content to markdown', function () {
        $page = Mage::getModel('cms/page');
        $page->setTitle('Markdown Test Page')
            ->setIdentifier('markdown-test-' . uniqid())
            ->setIsActive()
            ->setRootTemplate('one_column')
            ->setStores([0])
            ->setContent('<h2>Hello</h2><p>Some <strong>bold</strong> text and a <a href="https://example.com/">link</a>.</p>')
            ->save();

        try {
            Mage::getSingleton('cms/page')->setStoreId(Mage::app()->getStore()->getId())->load($page->getId());

            $markdown = rdRender('contentnegotiation/renderer_page');

            expect($markdown)->toStartWith("# Markdown Test Page\n")
                ->toContain('## Hello')
                ->toContain('**bold**')
                ->toContain('[link](https://example.com/)')
                ->not->toContain('<p>');
        } finally {
            $page->delete();
        }
    });

    test('returns null without a page', function () {
        expect(rdRender('contentnegotiation/renderer_page'))->toBeNull();
    });
});

describe('category landing page', function () {
    test('renders the cms block of a category in static block mode', function () {
        $store = Mage::app()->getStore();
        $block = Mage::getModel('cms/block')
            ->setTitle('Landing page test')
            ->setIdentifier('cn_landing_' . uniqid())
            ->setIsActive()
            ->setStores([Mage_Core_Model_App::ADMIN_STORE_ID])
            ->setContent('<p>Landing text for agents.</p><ul><li>First point</li></ul>')
            ->save();
        $category = Mage::getModel('catalog/category')->setStoreId($store->getId())->load($store->getRootCategoryId());
        $category->setDisplayMode(Mage_Catalog_Model_Category::DM_PAGE)->setLandingPage($block->getId());
        Mage::register('current_category', $category);

        try {
            $markdown = rdRender('contentnegotiation/renderer_category');

            expect($markdown)->toContain('Landing text for agents.')
                ->toContain('- First point')
                ->not->toContain('## Products')
                ->not->toContain('<');
            expect(Mage::getModel('contentnegotiation/renderer_category')->getCacheTags())
                ->toContain(Mage_Cms_Model_Block::CACHE_TAG . '_' . $block->getId());
        } finally {
            $block->delete();
        }
    });
});

describe('blog list', function () {
    test('renders the posts in one document', function () {
        $markdown = rdRender('contentnegotiation/renderer_blogList');

        expect($markdown)->toStartWith("# Blog\n")->not->toContain('<');
        /** @var Maho_Blog_Helper_Data $blog */
        $blog = Mage::helper('blog');
        if ($blog->hasVisiblePosts()) {
            expect($markdown)->toContain("\n- [");
        } else {
            expect($markdown)->toContain('There are no posts yet.');
        }
    });

    test('renders a category with the posts of the category and its children', function () {
        $storeId = (int) Mage::app()->getStore()->getId();
        $suffix = uniqid();
        $parent = Mage::getModel('blog/category')
            ->setName('Markdown Parent ' . $suffix)
            ->setUrlKey('cn-parent-' . $suffix)
            ->setMetaDescription('Posts about markdown.')
            ->setIsActive(true)
            ->save();
        $child = Mage::getModel('blog/category')
            ->setName('Markdown Child ' . $suffix)
            ->setUrlKey('cn-child-' . $suffix)
            ->setParentId((int) $parent->getId())
            ->setIsActive(true)
            ->save();
        $inChild = Mage::getModel('blog/post')
            ->setTitle('Post In Child ' . $suffix)
            ->setUrlKey('cn-in-child-' . $suffix)
            ->setContent('<p>Use the &lt;b&gt; tag</p>')
            ->setIsActive(true)
            ->setPublishDate('2025-01-01')
            ->setStores([$storeId])
            ->setCategories([(int) $child->getId()])
            ->save();
        $elsewhere = Mage::getModel('blog/post')
            ->setTitle('Post Elsewhere ' . $suffix)
            ->setUrlKey('cn-elsewhere-' . $suffix)
            ->setContent('<p>Other content</p>')
            ->setIsActive(true)
            ->setPublishDate('2025-01-01')
            ->setStores([$storeId])
            ->save();

        try {
            $category = Mage::getModel('blog/category')->load($parent->getId());
            Mage::register('current_blog_category', $category);

            $markdown = rdRender('contentnegotiation/renderer_blogList');

            expect($markdown)->toStartWith('# Markdown Parent ' . $suffix . "\n\n> Posts about markdown.\n")
                ->toContain('[Post In Child ' . $suffix . ']')
                ->toContain(': Use the &lt;b&gt; tag')
                ->not->toContain('Post Elsewhere');
            expect(Mage::getModel('contentnegotiation/renderer_blogList')->getCacheTags())
                ->toContain('blog_category_' . $parent->getId(), 'blog_post');
        } finally {
            $inChild->delete();
            $elsewhere->delete();
            $child->delete();
            $parent->delete();
        }
    });
});

describe('blog excerpt', function () {
    test('cuts the content on a character, not a byte', function () {
        $post = Mage::getModel('blog/post')->setContent('<p>' . str_repeat('a', 199) . 'über alles</p>');
        $excerpt = Mage::helper('blog')->truncateContent($post, 200);

        expect($excerpt)->toBe(str_repeat('a', 199) . 'ü...');
        expect(Mage::helper('core/string')->htmlToText($excerpt))->toBe($excerpt);
    });

    test('turns the content into plain text', function () {
        $post = Mage::getModel('blog/post')->setContent('<p>Tom &amp; Jerry</p><style>p { color: red; }</style><p>Next</p>');

        expect(Mage::helper('blog')->truncateContent($post))->toBe('Tom & Jerry Next');
    });
});

describe('blog post', function () {
    test('renders the title, the facts and the content', function () {
        if (!Mage::helper('core')->isModuleEnabled('Maho_Blog')) {
            $this->markTestSkipped('The blog module is disabled.');
        }

        $post = Mage::getModel('blog/post');
        $post->setTitle('Markdown Test Post')
            ->setUrlKey('markdown-test-' . uniqid())
            ->setContent('<p>Hello <em>world</em></p>')
            ->setIsActive(true)
            ->setPublishDate('2025-01-01')
            ->setStores([Mage::app()->getStore()->getId()])
            ->save();

        try {
            Mage::register('current_blog_post', $post);

            $markdown = rdRender('contentnegotiation/renderer_blogPost');

            expect($markdown)->toStartWith("# Markdown Test Post\n")
                ->toContain('- Published: ')
                ->toContain('- URL: ' . $post->getUrl())
                ->toContain('Hello *world*')
                ->not->toContain('<p>');
            expect(Mage::getModel('contentnegotiation/renderer_blogPost')->getCacheTags())
                ->toContain('blog_post', 'blog_post_' . $post->getId());
        } finally {
            $post->delete();
        }
    });
});
