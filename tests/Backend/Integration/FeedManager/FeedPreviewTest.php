<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

uses(Tests\MahoBackendTestCase::class);

const PREVIEW_COLUMNS = [
    ['name' => 'id', 'source_type' => 'attribute', 'source_value' => 'sku'],
    ['name' => 'stock', 'source_type' => 'attribute', 'source_value' => '_availability'],
];

function createPreviewProduct(string $sku, int $qty): void
{
    $product = Mage::getModel('catalog/product')->setData([
        'store_id' => 0,
        'type_id' => 'simple',
        'attribute_set_id' => (int) Mage::getModel('catalog/product')->getDefaultAttributeSetId(),
        'website_ids' => [1],
        'sku' => $sku,
        'name' => $sku,
        'price' => 10,
        'status' => 1,
        'visibility' => 4,
        'tax_class_id' => 0,
        'stock_data' => ['use_config_manage_stock' => 0, 'manage_stock' => 1, 'qty' => $qty, 'is_in_stock' => (int) ($qty > 0)],
    ])->save();
    Mage::getResourceModel('cataloginventory/indexer_stock')->reindexProducts([(int) $product->getId()]);
}

function createPreviewFeed(string $format, array $data): Maho_FeedManager_Model_Feed
{
    $feed = Mage::getModel('feedmanager/feed')
        ->setName('Preview feed')
        ->setFilename('preview-' . uniqid())
        ->setPlatform('custom')
        ->setStoreId(1)
        ->setIsEnabled(1)
        ->setExcludeOutOfStock(0)
        ->setFileFormat($format)
        ->addData($data);
    $feed->getConditions()->setConditions([])->loadArray([
        'type' => 'feedmanager/rule_condition_combine',
        'aggregator' => 'all',
        'value' => '1',
        'conditions' => [[
            'type' => 'feedmanager/rule_condition_product',
            'attribute' => 'sku',
            'operator' => '()',
            'value' => 'PREVIEW-IN,PREVIEW-OUT',
        ]],
    ]);

    return $feed->save();
}

function feedPreview(string $action, array $params): string
{
    $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create('/admin/feedmanager_feed/' . $action, 'POST', $params));
    $response = new Mage_Core_Controller_Response_Http();
    new Maho_FeedManager_Adminhtml_Feedmanager_FeedController($request, $response)->{$action . 'Action'}();
    $result = Mage::helper('core')->jsonDecode((string) $response->getBody());
    expect($result['success'] ?? $result)->toBeTrue();

    return $result['preview'];
}

beforeEach(function (): void {
    Mage::app()->setCurrentStore(Mage_Core_Model_App::ADMIN_STORE_ID);
    Mage::register('isSecureArea', true, true);
    createPreviewProduct('PREVIEW-IN', 5);
    createPreviewProduct('PREVIEW-OUT', 0);
    $this->feeds = [];
});

afterEach(function (): void {
    foreach ($this->feeds as $feed) {
        $feed->deleteFile();
        $feed->delete();
    }
    foreach (Mage::getResourceModel('catalog/product_collection')->addAttributeToFilter('sku', ['like' => 'PREVIEW-%']) as $product) {
        $product->delete();
    }
    Mage::unregister('isSecureArea');
});

describe('The preview of a feed', function (): void {
    it('shows the products of the feed with their stock in the feed store', function (): void {
        $columns = Mage::helper('core')->jsonEncode(PREVIEW_COLUMNS);
        $this->feeds[] = $feed = createPreviewFeed('csv', ['csv_columns' => $columns]);

        expect(explode("\n", trim(feedPreview('csvPreview', ['id' => $feed->getId(), 'columns' => $columns]))))
            ->toEqualCanonicalizing(['"id","stock"', '"PREVIEW-IN","in stock"', '"PREVIEW-OUT","out of stock"']);
    });

    it('leaves out a sold-out product when the feed leaves it out', function (): void {
        $structure = '[{"tag":"id","source_type":"attribute","source_value":"sku"}]';
        $this->feeds[] = $feed = createPreviewFeed('xml', ['xml_structure' => $structure, 'exclude_out_of_stock' => 1]);
        Mage::getResourceModel('catalog/product_indexer_price')->reindexAll();

        $preview = feedPreview('xmlPreview', ['id' => $feed->getId(), 'structure' => $structure]);

        expect($preview)->toContain('PREVIEW-IN')->not->toContain('PREVIEW-OUT');
    });
});

describe('A JSONL feed', function (): void {
    it('writes the fields of the JSON builder', function (): void {
        $this->feeds[] = $feed = createPreviewFeed('jsonl', ['json_structure' => Mage::helper('core')->jsonEncode([
            'my_id' => ['type' => 'string', 'source_type' => 'attribute', 'source_value' => 'sku'],
            'offer' => ['type' => 'object', 'properties' => [
                'stock' => ['type' => 'string', 'source_type' => 'attribute', 'source_value' => '_availability'],
            ]],
        ])]);

        $log = Mage::getService('feedmanager/feed')->generate($feed);
        expect($log->getStatus())->toBe(Maho_FeedManager_Model_Log::STATUS_COMPLETED);

        $lines = file($feed->getOutputFilePath(), FILE_IGNORE_NEW_LINES);
        expect($lines)->toEqualCanonicalizing([
            '{"my_id":"PREVIEW-IN","offer":{"stock":"in stock"}}',
            '{"my_id":"PREVIEW-OUT","offer":{"stock":"out of stock"}}',
        ])->and(Maho_FeedManager_Model_Feed_Fields::exported($feed))->toBe(['my_id', 'stock']);
    });

    it('writes the same OpenAI product from the loaded preset as from the default fields', function (): void {
        $structure = [];
        $adapter = Maho_FeedManager_Model_Platform::getAdapter('openai');
        foreach (array_keys($adapter->getAllAttributes()) as $key) {
            $structure[$key] = ['type' => 'string'] + ($adapter->getDefaultMappings()[$key] ?? ['source_type' => 'attribute', 'source_value' => '']);
        }
        $products = [];
        foreach (['{}', Mage::helper('core')->jsonEncode($structure)] as $definition) {
            $this->feeds[] = $feed = createPreviewFeed('jsonl', ['platform' => 'openai', 'json_structure' => $definition]);
            Mage::getService('feedmanager/feed')->generate($feed);
            $products[] = array_map(Mage::helper('core')->jsonDecode(...), file($feed->getOutputFilePath(), FILE_IGNORE_NEW_LINES));
        }

        expect($products[0])->toHaveCount(2)
            ->and($products[1])->toEqual($products[0])
            ->and($products[1][0]['gender'])->toBeNull();
    });

    it('keeps the default fields of the platform when the builder is empty', function (): void {
        $this->feeds[] = $feed = createPreviewFeed('jsonl', ['platform' => 'openai', 'json_structure' => '{}']);

        Mage::getService('feedmanager/feed')->generate($feed);

        $product = Mage::helper('core')->jsonDecode(file($feed->getOutputFilePath(), FILE_IGNORE_NEW_LINES)[0]);
        expect($product)->toHaveKeys(['item_id', 'availability', 'price']);
    });
});

describe('The preview of a JSONL feed', function (): void {
    it('shows one line for each product, with the value types of the builder', function (): void {
        $structure = Mage::helper('core')->jsonEncode([
            'item_id' => ['type' => 'number', 'source_type' => 'static', 'source_value' => '12'],
            'is_eligible_checkout' => ['type' => 'boolean', 'source_type' => 'static', 'source_value' => 'false'],
            'sale_price' => ['type' => 'number', 'source_type' => 'attribute', 'source_value' => '_sale_price'],
        ]);
        $this->feeds[] = $feed = createPreviewFeed('jsonl', ['platform' => 'openai', 'json_structure' => $structure]);

        $lines = explode("\n", feedPreview('jsonPreview', ['id' => $feed->getId(), 'structure' => $structure]));

        expect($lines)->toBe(array_fill(0, 2, '{"item_id":"12","is_eligible_checkout":false,"sale_price":null}'));
    });

    it('uses the format that the form shows, before the feed is saved', function (string $saved, string $selected, int $lines): void {
        $structure = '{"id":{"type":"string","source_type":"static","source_value":"1"}}';
        $this->feeds[] = $feed = createPreviewFeed($saved, ['json_structure' => $structure]);

        $preview = feedPreview('jsonPreview', ['id' => $feed->getId(), 'structure' => $structure, 'file_format' => $selected]);

        expect(substr_count($preview, '{"id":"1"}'))->toBe($lines)
            ->and(str_contains($preview, '"products"'))->toBe($selected === 'json');
    })->with([['json', 'jsonl', 2], ['jsonl', 'json', 0]]);

    it('shows the default fields when the builder is empty', function (): void {
        $this->feeds[] = $feed = createPreviewFeed('jsonl', ['platform' => 'openai', 'json_structure' => '{}']);

        $lines = explode("\n", feedPreview('jsonPreview', ['id' => $feed->getId(), 'structure' => '{}']));

        expect($lines)->toHaveCount(2)
            ->and(Mage::helper('core')->jsonDecode($lines[0]))->toHaveKeys(['item_id', 'availability', 'price']);
    });
});
