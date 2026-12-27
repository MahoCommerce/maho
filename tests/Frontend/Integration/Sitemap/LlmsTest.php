<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

function llmsModel(): Mage_Sitemap_Model_Llms
{
    /** @var Mage_Sitemap_Model_Llms $model */
    $model = Mage::getSingleton('sitemap/llms');
    return $model;
}

function configureLlms(array $values = []): void
{
    $store = Mage::app()->getStore();
    $defaults = [
        Mage_Sitemap_Model_Llms::XML_PATH_ENABLED => '1',
        Mage_Sitemap_Model_Llms::XML_PATH_DESCRIPTION => '',
        Mage_Sitemap_Model_Llms::XML_PATH_CUSTOM => '',
        Mage_Core_Model_Store::XML_PATH_STORE_STORE_NAME => '',
        'design/head/default_description' => '',
        'apiplatform/protocols/rest_v2' => '0',
        'apiplatform/protocols/graphql' => '0',
        'apiplatform/protocols/mcp' => '0',
    ];
    foreach ([...$defaults, ...$values] as $path => $value) {
        $store->setConfig($path, $value);
    }
}

beforeEach(function (): void {
    configureLlms();
});

describe('generated file', function (): void {
    test('the heading uses the configured store name', function (): void {
        configureLlms([Mage_Core_Model_Store::XML_PATH_STORE_STORE_NAME => "Maho  Demo\nStore"]);

        expect(llmsModel()->generate())->toStartWith("# Maho Demo Store\n");
    });

    test('the heading falls back to the store group name', function (): void {
        $expected = trim((string) preg_replace('/\s+/', ' ', (string) Mage::app()->getStore()->getGroup()->getName()));

        expect(llmsModel()->generate())->toStartWith("# {$expected}\n");
    });

    test('announces the markdown versions and links to them when content negotiation is enabled', function (): void {
        $store = Mage::app()->getStore();
        configureLlms([Maho_ContentNegotiation_Helper_Data::XML_PATH_ENABLED => '1']);
        $llms = llmsModel()->generate();
        expect($llms)->toContain("\n- Markdown: ")
            ->toContain('the home page is ' . llmsModel()->getFileUrl($store, 'index.md'));
        $categories = llmsModel()->getCategoryLinks($store);
        expect($categories)->not->toBeEmpty();
        expect($categories[0])->toMatch('/\]\([^)]+\.md\)/');

        configureLlms([Maho_ContentNegotiation_Helper_Data::XML_PATH_ENABLED => '0']);
        $llms = llmsModel()->generate();
        expect($llms)->not->toContain("\n- Markdown: ")->not->toContain('.md)');
    });

    test('lists the other store views of the same website and none of another website', function (): void {
        $store = Mage::app()->getStore();
        $website = $store->getWebsite();
        Mage::app()->setCurrentStore(Mage_Core_Model_Store::ADMIN_CODE);
        $sibling = Mage::getModel('core/store')
            ->setCode('llms_sibling')
            ->setWebsiteId((int) $website->getId())
            ->setGroupId((int) $store->getGroupId())
            ->setName('Llms Sibling')
            ->setIsActive()
            ->save();
        createPriceWebsite('llms_other');
        Mage::app()->reinitStores();
        Mage::app()->setCurrentStore($store->getCode());

        try {
            foreach (['llms_sibling', 'llms_other'] as $code) {
                $other = Mage::app()->getStore($code);
                $other->setConfig(Mage_Sitemap_Model_Llms::XML_PATH_ENABLED, '1');
                // The store list pre-computes the link URLs, so a base URL alone never reaches getBaseUrl()
                foreach (['web/unsecure/base_url', 'web/secure/base_url', 'web/unsecure/base_link_url', 'web/secure/base_link_url'] as $path) {
                    $other->setConfig($path, "https://{$code}.example/");
                }
                $other->setConfig(Mage_Core_Model_Store::XML_PATH_STORE_IN_URL, '0');
            }
            $links = implode("\n", llmsModel()->getStoreViewLinks(Mage::app()->getStore($store->getId())));

            expect($links)->toContain('https://llms_sibling.example/llms.txt');
            expect($links)->not->toContain('llms_other');
        } finally {
            Mage::app()->setCurrentStore(Mage_Core_Model_Store::ADMIN_CODE);
            Mage::getModel('core/store')->load($sibling->getId())->delete();
            deletePriceWebsite('llms_other');
            Mage::app()->setCurrentStore($store->getCode());
        }
    });

    test('the description renders as a blockquote', function (): void {
        configureLlms([Mage_Sitemap_Model_Llms::XML_PATH_DESCRIPTION => "Fine goods.\nShipped fast."]);

        expect(llmsModel()->generate())->toContain("> Fine goods.\n> Shipped fast.");
    });

    test('the description falls back to the default meta description', function (): void {
        configureLlms(['design/head/default_description' => 'Meta fallback.']);

        expect(llmsModel()->generate())->toContain('> Meta fallback.');
    });

    test('no blockquote appears when no description exists', function (): void {
        expect(llmsModel()->generate())->not->toContain('> ');
    });

    test('locale and currency are listed', function (): void {
        $store = Mage::app()->getStore();
        $locale = str_replace('_', '-', (string) Mage::getStoreConfig('general/locale/code', $store->getId()));

        expect(llmsModel()->generate())
            ->toContain('- Locale: ' . $locale)
            ->toContain('- Currency: ' . $store->getDefaultCurrencyCode());
    });

    test('the structured data surface is announced only when enabled', function (): void {
        if (!Mage::helper('core')->isModuleEnabled('Maho_StructuredData')) {
            $this->markTestSkipped('Maho_StructuredData module is not enabled.');
        }
        $store = Mage::app()->getStore();

        $store->setConfig('catalog/structured_data/enabled', '1');
        expect(llmsModel()->generate())->toContain('- Structured data: ');

        $store->setConfig('catalog/structured_data/enabled', '0');
        expect(llmsModel()->generate())->not->toContain('- Structured data: ');
    });

    test('sitemaps are listed with absolute store URLs', function (): void {
        $store = Mage::app()->getStore();

        $sitemap = Mage::getModel('sitemap/sitemap');
        $sitemap->setSitemapPath('/')
            ->setSitemapFilename('llms_test_sitemap.xml')
            ->setStoreId($store->getId())
            ->save();

        try {
            $url = $store->getBaseUrl(Mage_Core_Model_Store::URL_TYPE_WEB) . 'llms_test_sitemap.xml';
            expect(llmsModel()->generate())
                ->toContain('## Sitemaps')
                ->toContain("[llms_test_sitemap.xml]({$url})");
        } finally {
            $sitemap->delete();
        }
    });

    test('the sitemaps section is omitted when no sitemap exists for the store', function (): void {
        expect(llmsModel()->generate())->not->toContain('## Sitemaps');
    });

    test('extra content is appended verbatim', function (): void {
        configureLlms([
            Mage_Sitemap_Model_Llms::XML_PATH_CUSTOM => "## Support\n\n- [Contact](https://example.com/contacts)",
        ]);

        expect(llmsModel()->generate())->toEndWith("## Support\n\n- [Contact](https://example.com/contacts)\n");
    });

    test('the sitemap gate on robots.txt does not hide sitemaps from llms.txt', function (): void {
        Mage::app()->getStore()->setConfig(Mage_Sitemap_Model_Robots::XML_PATH_INCLUDE_SITEMAPS, '0');
        $store = Mage::app()->getStore();

        $sitemap = Mage::getModel('sitemap/sitemap');
        $sitemap->setSitemapPath('/')
            ->setSitemapFilename('llms_gate_sitemap.xml')
            ->setStoreId($store->getId())
            ->save();

        try {
            expect(llmsModel()->generate())->toContain('llms_gate_sitemap.xml');
        } finally {
            $sitemap->delete();
        }
    });
});

describe('API section', function (): void {
    test('nothing is listed while every protocol is off', function (): void {
        expect(llmsModel()->generate())->not->toContain('## API');
    });

    test('the REST API is listed with its OpenAPI description and token endpoint', function (): void {
        configureLlms(['apiplatform/protocols/rest_v2' => '1']);
        $root = rtrim(Mage::app()->getStore()->getBaseUrl(Mage_Core_Model_Store::URL_TYPE_WEB), '/') . '/';
        $output = llmsModel()->generate();

        expect($output)->toContain('## API');
        expect($output)->toContain("[REST API]({$root}api/rest/v2)");
        expect($output)->toContain("{$root}api/docs");
        expect($output)->toContain("{$root}api/rest/v2/auth/token");
        expect($output)->not->toContain('[GraphQL API]');
    });

    test('GraphQL is listed on its own', function (): void {
        configureLlms(['apiplatform/protocols/graphql' => '1']);
        $output = llmsModel()->generate();

        expect($output)->toContain('[GraphQL API]');
        expect($output)->not->toContain('[REST API]');
    });

    test('the MCP server is listed once both the toggle and the bundle are there', function (): void {
        /** @var Maho_ApiPlatform_Helper_Data $api */
        $api = Mage::helper('apiplatform');
        if (!$api->isMcpAvailable()) {
            $this->markTestSkipped('symfony/mcp-bundle is not installed.');
        }
        configureLlms(['apiplatform/protocols/mcp' => '1']);

        expect(llmsModel()->generate())->toContain('[MCP server]');
    });

    test('the API catalog closes the section', function (): void {
        configureLlms(['apiplatform/protocols/rest_v2' => '1']);

        expect(llmsModel()->generate())->toContain('[API catalog]');
    });
});

describe('controller', function (): void {
    test('serves the file as markdown', function (): void {
        $response = new Mage_Core_Controller_Response_Http();
        (new Mage_Sitemap_LlmsController(Mage::app()->getRequest(), $response))->indexAction();

        expect($response->getHttpResponseCode())->toBe(200);
        expect($response->getBody())->toStartWith('# ');
        expect($response->getBody())->not->toContain('<html');

        $headers = [];
        foreach ($response->getHeaders() as $header) {
            $headers[strtolower($header['name'])] = $header['value'];
        }
        expect($headers['content-type'])->toBe('text/markdown; charset=UTF-8');
        // The header bag reorders the directives, so compare the set instead of the string.
        $directives = array_map(trim(...), explode(',', $headers['cache-control']));
        sort($directives);
        expect($directives)->toBe(['max-age=3600', 'public']);
    });

    test('answers 404 when generation is turned off', function (): void {
        configureLlms([Mage_Sitemap_Model_Llms::XML_PATH_ENABLED => '0']);

        $response = new Mage_Core_Controller_Response_Http();
        (new Mage_Sitemap_LlmsController(Mage::app()->getRequest(), $response))->indexAction();

        expect($response->getHttpResponseCode())->toBe(404);
        expect($response->getBody())->toBe('');
    });
});
