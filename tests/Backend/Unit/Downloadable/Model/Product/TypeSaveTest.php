<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * A save of a downloadable product takes a link_id or a sample_id only when it is a row of the product, and it writes
 * only the fields of the admin form. Any other ID makes a new row, and a delete of it does nothing.
 */
class DownloadableTypeSaveLink extends Mage_Downloadable_Model_Link
{
    /** @var list<array<string, mixed>> */
    public static array $saved = [];

    #[\Override]
    public function save(): static
    {
        self::$saved[] = $this->getData();
        return $this;
    }
}

class DownloadableTypeSaveSample extends Mage_Downloadable_Model_Sample
{
    /** @var list<array<string, mixed>> */
    public static array $saved = [];

    #[\Override]
    public function save(): static
    {
        self::$saved[] = $this->getData();
        return $this;
    }
}

class DownloadableTypeSaveLinkCollection extends Mage_Downloadable_Model_Resource_Link_Collection
{
    #[\Override]
    public function getAllIds(): array
    {
        return ['9'];
    }
}

class DownloadableTypeSaveSampleCollection extends Mage_Downloadable_Model_Resource_Sample_Collection
{
    #[\Override]
    public function getAllIds(): array
    {
        return ['3'];
    }
}

class DownloadableTypeSaveLinkResource extends Mage_Downloadable_Model_Resource_Link
{
    /** @var list<mixed> */
    public static array $deleted = [];

    #[\Override]
    public function deleteItems(array $items): static
    {
        self::$deleted[] = $items;
        return $this;
    }
}

class DownloadableTypeSaveSampleResource extends Mage_Downloadable_Model_Resource_Sample
{
    /** @var list<mixed> */
    public static array $deleted = [];

    #[\Override]
    public function deleteItems(array $items): static
    {
        self::$deleted[] = $items;
        return $this;
    }
}

beforeEach(function (): void {
    DownloadableTypeSaveLink::$saved = [];
    DownloadableTypeSaveSample::$saved = [];
    DownloadableTypeSaveLinkResource::$deleted = [];
    DownloadableTypeSaveSampleResource::$deleted = [];
    $config = Mage::getConfig();
    $config->setNode('global/models/downloadable/rewrite/link', DownloadableTypeSaveLink::class);
    $config->setNode('global/models/downloadable/rewrite/sample', DownloadableTypeSaveSample::class);
    $config->setNode('global/models/downloadable_resource/rewrite/link_collection', DownloadableTypeSaveLinkCollection::class);
    $config->setNode('global/models/downloadable_resource/rewrite/sample_collection', DownloadableTypeSaveSampleCollection::class);
    $config->setNode('global/models/downloadable_resource/rewrite/link', DownloadableTypeSaveLinkResource::class);
    $config->setNode('global/models/downloadable_resource/rewrite/sample', DownloadableTypeSaveSampleResource::class);

    $this->product = Mage::getModel('catalog/product')->setIdFieldName('entity_id')
        ->setId(5)->setStoreId(0)->setWebsiteIds([1])->setTypeId(Mage_Downloadable_Model_Product_Type::TYPE_DOWNLOADABLE);
});

it('updates and deletes only the own links and samples', function (): void {
    $this->product->setDownloadableData([
        'link' => [
            ['link_id' => '9', 'title' => 'Own', 'type' => 'url', 'link_url' => 'https://example.com/a', 'is_delete' => ''],
            ['link_id' => '12', 'title' => 'Link of another product', 'type' => 'url', 'link_url' => 'https://example.com/b', 'is_delete' => ''],
            ['link_id' => '12', 'is_delete' => '1'],
        ],
        'sample' => [
            ['sample_id' => '3', 'is_delete' => '1'],
            ['sample_id' => '4', 'is_delete' => '1'],
            ['sample_id' => '4', 'title' => 'Sample of another product', 'type' => 'url', 'sample_url' => 'https://example.com/c', 'is_delete' => ''],
        ],
    ]);

    Mage::getModel('downloadable/product_type')->save($this->product);

    expect(array_column(DownloadableTypeSaveLink::$saved, 'link_id'))->toBe([9])
        ->and(DownloadableTypeSaveLink::$saved)->toHaveCount(2)
        ->and(DownloadableTypeSaveLink::$saved[1])->not->toHaveKey('link_id')
        ->and(DownloadableTypeSaveLinkResource::$deleted)->toBe([])
        ->and(DownloadableTypeSaveSample::$saved)->toHaveCount(1)
        ->and(DownloadableTypeSaveSample::$saved[0])->not->toHaveKey('sample_id')
        ->and(DownloadableTypeSaveSampleResource::$deleted)->toBe([[3]]);
});

it('writes only the fields of a link, with each URL escaped', function (): void {
    $this->product->setDownloadableData([
        'link' => [[
            'link_id' => '', 'title' => 'Link', 'type' => 'url', 'link_url' => 'https://example.com/a', 'is_delete' => '',
            'sample' => ['type' => 'file', 'url' => '', 'file' => '[]'],
            'sample_url' => '"><script>alert(1)</script>', 'link_file' => '/../../etc/passwd', 'product_id' => '77',
        ]],
    ]);

    Mage::getModel('downloadable/product_type')->save($this->product);

    expect(DownloadableTypeSaveLink::$saved)->toHaveCount(1)
        ->and(DownloadableTypeSaveLink::$saved[0]['sample_url'])->toBe('&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;')
        ->and(DownloadableTypeSaveLink::$saved[0]['product_id'])->toBe(5)
        ->and(DownloadableTypeSaveLink::$saved[0]['link_file'] ?? null)->toBeNull();
});

it('saves a file link and a file sample whose file field is empty', function (): void {
    $this->product->setDownloadableData([
        'link' => [[
            'link_id' => '', 'title' => 'Link', 'type' => 'file', 'file' => '', 'is_delete' => '',
            'sample' => ['type' => 'file', 'url' => '', 'file' => ''],
        ]],
        'sample' => [[
            'sample_id' => '', 'title' => 'Sample', 'type' => 'file', 'file' => '', 'is_delete' => '',
        ]],
    ]);

    Mage::getModel('downloadable/product_type')->save($this->product);

    expect(DownloadableTypeSaveLink::$saved)->toHaveCount(1)
        ->and(DownloadableTypeSaveLink::$saved[0]['link_file'])->toBe('')
        ->and(DownloadableTypeSaveLink::$saved[0]['sample_file'])->toBe('')
        ->and(DownloadableTypeSaveSample::$saved)->toHaveCount(1)
        ->and(DownloadableTypeSaveSample::$saved[0]['sample_file'])->toBe('');
});
