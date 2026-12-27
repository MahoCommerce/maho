<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

/**
 * Integration coverage for the layered-navigation SEO crawl controls (PR #972).
 *
 * Unlike a logic-only test, these exercise the real moving parts: the real category
 * block and EAV category model, the live filterable-attribute collection queried from
 * the database, the real product-list toolbar, real store configuration, and the Page
 * head block's robots fallback chain. Full layout/template rendering is intentionally
 * avoided, and the category is built in-memory so the suite does not depend on any
 * sample-data row surviving cross-suite test ordering.
 */
describe('Layered Navigation SEO', function (): void {
    beforeEach(function (): void {
        $this->block = new Mage_Catalog_Block_Category_View();
        $this->helper = Mage::helper('catalog/category');
        $this->request = Mage::app()->getRequest();

        // A real catalog/category model, populated in memory. getForcedRobots() and
        // shouldUseCanonicalTag() only read getMetaRobots() off the current category, so
        // an unsaved instance exercises the same code paths without coupling the test to a
        // persisted sample-data row (which earlier suites in the run can mutate).
        $this->category = Mage::getModel('catalog/category');
        $this->block->setData('current_category', $this->category);
    });

    describe('filterable request vars (live attribute collection)', function (): void {
        test('the category filter plus real filterable attribute codes are discovered', function (): void {
            $vars = $this->block->getFilterableRequestVars();
            // 'cat' is always included; the rest come from the real product attribute
            // collection filtered by addIsFilterableFilter(), so known sample-data
            // filterables must appear.
            expect($vars)
                ->toContain('cat')
                ->toContain('color')
                ->toContain('price')
                ->toContain('manufacturer');
        });

        test('a non-filterable attribute code is not treated as a filter var', function (): void {
            // 'sku' is a product attribute but is not flagged filterable.
            expect($this->block->getFilterableRequestVars())->not->toContain('sku');
        });
    });

    describe('filter detection (live request)', function (): void {
        test('no active filters on a clean request', function (): void {
            expect($this->block->hasActiveFilters())->toBeFalse();
        });

        test('a real filterable attribute param is an active filter', function (): void {
            $this->request->setParam('color', '123');
            expect($this->block->hasActiveFilters())->toBeTrue();
        });

        test('toolbar params (pagination, sort, mode, limit) are not filters', function (): void {
            $this->request->setParam('p', '2');
            $this->request->setParam('order', 'price');
            $this->request->setParam('dir', 'asc');
            $this->request->setParam('mode', 'grid');
            $this->request->setParam('limit', '24');
            expect($this->block->hasActiveFilters())->toBeFalse();
        });

        test('an empty filter value does not count as active', function (): void {
            $this->request->setParam('color', '');
            expect($this->block->hasActiveFilters())->toBeFalse();
        });
    });

    describe('pagination detection (live toolbar)', function (): void {
        test('the first page is not paginated', function (): void {
            expect($this->block->isPaginated())->toBeFalse();
        });

        test('p=1 is not paginated', function (): void {
            $this->request->setParam('p', '1');
            expect($this->block->isPaginated())->toBeFalse();
        });

        test('p>1 is paginated, read through the toolbar page var', function (): void {
            // isPaginated() resolves the page var from catalog/product_list_toolbar,
            // falling back to the default 'p' when no toolbar block is in scope.
            $this->request->setParam('p', '3');
            expect($this->block->isPaginated())->toBeTrue();
        });
    });

    describe('forced robots on a real category', function (): void {
        test('a base category view forces no robots directive', function (): void {
            expect($this->block->getForcedRobots())->toBeNull();
        });

        test('a filtered view forces NOINDEX,FOLLOW', function (): void {
            $this->request->setParam('color', '123');
            expect($this->block->getForcedRobots())->toBe('NOINDEX,FOLLOW');
        });

        test('a cat-only filtered view forces NOINDEX,FOLLOW', function (): void {
            $this->request->setParam('cat', '5');
            expect($this->block->getForcedRobots())->toBe('NOINDEX,FOLLOW');
        });

        test('a paginated view forces NOINDEX,FOLLOW', function (): void {
            $this->request->setParam('p', '2');
            expect($this->block->getForcedRobots())->toBe('NOINDEX,FOLLOW');
        });

        test('an explicit category NOINDEX is preserved verbatim, not weakened to FOLLOW', function (): void {
            $this->category->setMetaRobots('NOINDEX,NOFOLLOW');
            $this->request->setParam('color', '123');
            expect($this->block->getForcedRobots())->toBe('NOINDEX,NOFOLLOW');
        });

        test('an explicit category INDEX is overridden to NOINDEX,FOLLOW on a paginated view', function (): void {
            $this->category->setMetaRobots('INDEX,FOLLOW');
            $this->request->setParam('p', '2');
            expect($this->block->getForcedRobots())->toBe('NOINDEX,FOLLOW');
        });

        test('an explicit category INDEX leaves the base view indexable', function (): void {
            $this->category->setMetaRobots('INDEX,FOLLOW');
            expect($this->block->getForcedRobots())->toBeNull();
        });

        test('an indexable facet landing page (#971) forces no robots even when filtered and paginated', function (): void {
            Mage::register(Mage_Catalog_Helper_Category::REGISTRY_LN_LANDING_PAGE, true);
            $this->request->setParam('color', '123');
            $this->request->setParam('p', '2');
            expect($this->block->getForcedRobots())->toBeNull();
        });
    });

    describe('canonical decision (real category)', function (): void {
        test('an indexable base category advertises a canonical', function (): void {
            expect($this->block->shouldUseCanonicalTag())->toBeTrue();
        });

        test('a filtered view suppresses the canonical (mutually exclusive with NOINDEX)', function (): void {
            $this->request->setParam('color', '123');
            expect($this->block->getForcedRobots())->toBe('NOINDEX,FOLLOW');
            expect($this->block->shouldUseCanonicalTag())->toBeFalse();
        });

        test('a paginated view suppresses the canonical', function (): void {
            $this->request->setParam('p', '2');
            expect($this->block->shouldUseCanonicalTag())->toBeFalse();
        });

        test('the canonical follows the category_canonical_tag flag', function (): void {
            Mage::app()->getStore()->setConfig(Mage_Catalog_Helper_Category::XML_PATH_USE_CATEGORY_CANONICAL_TAG, '0');
            expect($this->block->shouldUseCanonicalTag())->toBeFalse();
        });

        test('a category with its own NOINDEX also suppresses the canonical', function (): void {
            $this->category->setMetaRobots('NOINDEX,FOLLOW');
            expect($this->block->getForcedRobots())->toBe('NOINDEX,FOLLOW');
            expect($this->block->shouldUseCanonicalTag())->toBeFalse();
        });

        test('a facet landing page (#971) manages its own canonical', function (): void {
            Mage::register(Mage_Catalog_Helper_Category::REGISTRY_LN_LANDING_PAGE, true);
            expect($this->block->shouldUseCanonicalTag())->toBeFalse();
        });
    });

    describe('head block robots fallback (real Page head)', function (): void {
        test('a registered category meta_robots is surfaced by the head block', function (): void {
            $this->category->setMetaRobots('NOINDEX,FOLLOW');
            Mage::register('current_category', $this->category);
            $head = new Mage_Page_Block_Html_Head();
            expect($head->getRobots())->toBe('NOINDEX,FOLLOW');
        });

        test('with no entity robots the head falls back to the store default', function (): void {
            Mage::app()->getStore()->setConfig('design/head/default_robots', 'INDEX,FOLLOW');
            $head = new Mage_Page_Block_Html_Head();
            expect($head->getRobots())->toBe('INDEX,FOLLOW');
        });

        test('an explicitly set robots value wins over the fallback chain', function (): void {
            $head = new Mage_Page_Block_Html_Head();
            $head->setRobots('NOINDEX,NOFOLLOW');
            expect($head->getRobots())->toBe('NOINDEX,NOFOLLOW');
        });
    });

    describe('configuration defaults and toggles (real store config)', function (): void {
        test('the category canonical tag and all crawl controls are enabled by default', function (): void {
            expect($this->helper->canUseCanonicalTag())->toBeTrue();
            expect($this->helper->canUseNoindexForFilteredPages())->toBeTrue();
            expect($this->helper->canUseNoindexForPaginatedPages())->toBeTrue();
            expect($this->helper->canUseNofollowForFilterLinks())->toBeTrue();
        });

        test('disabling the filtered-page toggle stops forcing robots on a filtered view', function (): void {
            Mage::app()->getStore()->setConfig(Mage_Catalog_Helper_Category::XML_PATH_LN_NOINDEX_FILTERED, '0');
            $this->request->setParam('color', '123');
            expect($this->helper->canUseNoindexForFilteredPages())->toBeFalse();
            expect($this->block->getForcedRobots())->toBeNull();
        });

        test('disabling the paginated-page toggle stops forcing robots on a paginated view', function (): void {
            Mage::app()->getStore()->setConfig(Mage_Catalog_Helper_Category::XML_PATH_LN_NOINDEX_PAGINATED, '0');
            $this->request->setParam('p', '2');
            expect($this->helper->canUseNoindexForPaginatedPages())->toBeFalse();
            expect($this->block->getForcedRobots())->toBeNull();
        });

        test('the nofollow filter-links toggle honors store config', function (): void {
            Mage::app()->getStore()->setConfig(Mage_Catalog_Helper_Category::XML_PATH_LN_NOFOLLOW_FILTER_LINKS, '0');
            expect($this->helper->canUseNofollowForFilterLinks())->toBeFalse();
        });
    });

    describe('crawl control decisions (helper)', function (): void {
        test('every crawl control applies by default', function (): void {
            expect($this->helper->shouldAddNoindexToFilteredPages())->toBeTrue();
            expect($this->helper->shouldAddNoindexToPaginatedPages())->toBeTrue();
            expect($this->helper->shouldAddCanonicalTagToCategoryPages())->toBeTrue();
            expect($this->helper->shouldAddNofollowToFilterLinks())->toBeTrue();
        });

        test('each crawl control follows its own toggle', function (string $path, string $method): void {
            Mage::app()->getStore()->setConfig($path, '0');
            expect($this->helper->$method())->toBeFalse();
        })->with([
            'noindex filtered' => [Mage_Catalog_Helper_Category::XML_PATH_LN_NOINDEX_FILTERED, 'shouldAddNoindexToFilteredPages'],
            'noindex paginated' => [Mage_Catalog_Helper_Category::XML_PATH_LN_NOINDEX_PAGINATED, 'shouldAddNoindexToPaginatedPages'],
            'canonical' => [Mage_Catalog_Helper_Category::XML_PATH_USE_CATEGORY_CANONICAL_TAG, 'shouldAddCanonicalTagToCategoryPages'],
            'nofollow' => [Mage_Catalog_Helper_Category::XML_PATH_LN_NOFOLLOW_FILTER_LINKS, 'shouldAddNofollowToFilterLinks'],
        ]);

        test('no crawl control applies on a facet landing page (#971)', function (): void {
            Mage::register(Mage_Catalog_Helper_Category::REGISTRY_LN_LANDING_PAGE, true);
            expect($this->helper->shouldAddNoindexToFilteredPages())->toBeFalse();
            expect($this->helper->shouldAddNoindexToPaginatedPages())->toBeFalse();
            expect($this->helper->shouldAddCanonicalTagToCategoryPages())->toBeFalse();
            expect($this->helper->shouldAddNofollowToFilterLinks())->toBeFalse();
        });
    });

    describe('nofollow on rendered filter links', function (): void {
        beforeEach(function (): void {
            $attribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, 'color');
            $filter = Mage::getModel('catalog/layer_filter_attribute')->setAttributeModel($attribute);
            $item = new class extends Mage_Catalog_Model_Layer_Filter_Item {
                #[\Override]
                public function getUrl(): string
                {
                    return 'https://example.com/shoes.html?color=1';
                }
            };
            $item->setFilter($filter)->setValue('1')->setLabel('Red')->setCount(3);

            $this->filterHtml = function (string $template) use ($item): string {
                $block = new class extends Mage_Catalog_Block_Layer_Filter_Attribute {
                    public array $items = [];

                    #[\Override]
                    public function getItems(): array
                    {
                        return $this->items;
                    }
                };
                $block->items = [$item];
                return $block->setTemplate($template)->toHtml();
            };
        });

        test('text filter links carry nofollow when the toggle is on', function (): void {
            expect(($this->filterHtml)('catalog/layer/filter.phtml'))->toContain('rel="nofollow"');
        });

        test('text filter links carry no nofollow when the toggle is off', function (): void {
            Mage::app()->getStore()->setConfig(Mage_Catalog_Helper_Category::XML_PATH_LN_NOFOLLOW_FILTER_LINKS, '0');
            expect(($this->filterHtml)('catalog/layer/filter.phtml'))->not->toContain('nofollow');
        });

        test('color swatch filter links carry nofollow when the toggle is on', function (): void {
            $html = ($this->filterHtml)('configurableswatches/catalog/layer/filter/swatches.phtml');
            expect($html)->toContain('class="swatch-link"')->toContain('rel="nofollow"');
        });

        test('color swatch filter links carry no nofollow when the toggle is off', function (): void {
            Mage::app()->getStore()->setConfig(Mage_Catalog_Helper_Category::XML_PATH_LN_NOFOLLOW_FILTER_LINKS, '0');
            $html = ($this->filterHtml)('configurableswatches/catalog/layer/filter/swatches.phtml');
            expect($html)->toContain('class="swatch-link"')->not->toContain('nofollow');
        });
    });
});
