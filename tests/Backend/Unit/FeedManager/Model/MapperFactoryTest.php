<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

uses(Tests\MahoBackendTestCase::class);

class FeedManagerMapperFactoryTestMapper extends Maho_FeedManager_Model_Mapper
{
    public static int $created = 0;

    public function __construct(Maho_FeedManager_Model_Feed $feed)
    {
        self::$created++;
        parent::__construct($feed);
    }

    #[\Override]
    public function getMappedFieldNames(): array
    {
        return ['rewritten'];
    }
}

function feedManagerMapperFactoryFeed(): Maho_FeedManager_Model_Feed
{
    return Mage::getModel('feedmanager/feed')
        ->setPlatform('custom')
        ->setStoreId(1)
        ->setFileFormat('csv')
        ->setCsvColumns(json_encode([
            ['name' => 'id', 'source_type' => 'attribute', 'source_value' => 'sku'],
        ]));
}

function feedManagerMapperFactoryRewrite(Closure $test): void
{
    $cache = new ReflectionProperty(Mage_Core_Model_Config::class, '_classNameCache');
    $cache->setValue(Mage::getConfig(), []);
    Mage::getConfig()->setNode('global/models/feedmanager/rewrite/mapper', FeedManagerMapperFactoryTestMapper::class);
    FeedManagerMapperFactoryTestMapper::$created = 0;

    try {
        $test();
    } finally {
        Mage::getConfig()->setNode('global/models/feedmanager/rewrite/mapper', '');
        $cache->setValue(Mage::getConfig(), []);
    }
}

function feedManagerMapperFactoryPreview(string $action, array $params): void
{
    $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create('/index.php/admin/feedmanager_feed/' . $action, 'POST', $params));
    Mage::app()->setRequest($request);

    try {
        new Maho_FeedManager_Adminhtml_Feedmanager_FeedController($request, new Mage_Core_Controller_Response_Http())->{$action . 'Action'}();
    } catch (Throwable) {
        // Only the creation of the mapper matters here.
    }
}

it('uses a rewrite of feedmanager/mapper in field discovery and preview', function (): void {
    $feed = feedManagerMapperFactoryFeed();

    feedManagerMapperFactoryRewrite(function () use ($feed): void {
        expect(Maho_FeedManager_Model_Feed_Fields::exported($feed))->toBe(['rewritten']);

        $createdBeforePreview = FeedManagerMapperFactoryTestMapper::$created;
        new Maho_FeedManager_Model_Generator()->generatePreview($feed, 1);

        expect(FeedManagerMapperFactoryTestMapper::$created)->toBeGreaterThan($createdBeforePreview);
    });
});

it('uses a rewrite of feedmanager/mapper in generate', function (): void {
    $feed = feedManagerMapperFactoryFeed()->setName('Mapper rewrite generate')
        ->setFilename('mapper-rewrite-' . uniqid())->save();
    $log = null;

    try {
        feedManagerMapperFactoryRewrite(function () use ($feed, &$log): void {
            $log = new Maho_FeedManager_Model_Generator()->generate($feed);

            expect(FeedManagerMapperFactoryTestMapper::$created)->toBeGreaterThan(0);
        });
    } finally {
        $log?->delete();
        $feed->delete();
    }
});

it('uses a rewrite of feedmanager/mapper in the batch generator', function (): void {
    $feed = feedManagerMapperFactoryFeed()->setName('Mapper rewrite batch')
        ->setFilename('mapper-rewrite-' . uniqid())->save();
    $batch = new Maho_FeedManager_Model_Generator_Batch();
    $job = null;

    try {
        feedManagerMapperFactoryRewrite(function () use ($feed, $batch, &$job): void {
            $job = $batch->initBatch($feed);
            expect(FeedManagerMapperFactoryTestMapper::$created)->toBe(1);

            new Maho_FeedManager_Model_Generator_Batch()->processBatch($job['job_id']);
            expect(FeedManagerMapperFactoryTestMapper::$created)->toBe(2);
        });
    } finally {
        if ($job !== null) {
            $batch->cancel($job['job_id']);
            Mage::getModel('feedmanager/log')->load($job['log_id'])->delete();
        }
        $feed->delete();
    }
});

it('uses a rewrite of feedmanager/mapper in the CSV, JSON and XML previews of the admin', function (): void {
    feedManagerMapperFactoryRewrite(function (): void {
        feedManagerMapperFactoryPreview('csvPreview', ['columns' => '[{"name":"id","source_type":"attribute","source_value":"sku"}]']);
        expect(FeedManagerMapperFactoryTestMapper::$created)->toBe(1);

        feedManagerMapperFactoryPreview('jsonPreview', ['structure' => '{"id":"{{sku}}"}']);
        expect(FeedManagerMapperFactoryTestMapper::$created)->toBe(2);

        feedManagerMapperFactoryPreview('xmlPreview', ['structure' => '{"id":"{{sku}}"}']);
        expect(FeedManagerMapperFactoryTestMapper::$created)->toBe(3);
    });
});
