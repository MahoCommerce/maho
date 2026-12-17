<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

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

it('uses a rewrite of feedmanager/mapper in field discovery and preview', function (): void {
    $feed = feedManagerMapperFactoryFeed();
    $cache = new ReflectionProperty(Mage_Core_Model_Config::class, '_classNameCache');
    $cache->setValue(Mage::getConfig(), []);
    Mage::getConfig()->setNode('global/models/feedmanager/rewrite/mapper', FeedManagerMapperFactoryTestMapper::class);
    FeedManagerMapperFactoryTestMapper::$created = 0;

    try {
        expect(Maho_FeedManager_Model_Feed_Fields::exported($feed))->toBe(['rewritten']);

        $createdBeforePreview = FeedManagerMapperFactoryTestMapper::$created;
        (new Maho_FeedManager_Model_Generator())->generatePreview($feed, 1);

        expect(FeedManagerMapperFactoryTestMapper::$created)->toBeGreaterThan($createdBeforePreview);
    } finally {
        Mage::getConfig()->setNode('global/models/feedmanager/rewrite/mapper', '');
        $cache->setValue(Mage::getConfig(), []);
    }
});
