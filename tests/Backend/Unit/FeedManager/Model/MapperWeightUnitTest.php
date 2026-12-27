<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function weightFeed(string $platform = 'custom'): Maho_FeedManager_Model_Feed
{
    return Mage::getModel('feedmanager/feed')
        ->setPlatform($platform)
        ->setStoreId(1);
}

function weightProduct(): Mage_Catalog_Model_Product
{
    return Mage::getModel('catalog/product')
        ->setId(1)
        ->setTypeId('simple')
        ->setStoreId(1);
}

function weightUnit(string $unit): void
{
    Mage::app()->getStore(1)->setConfig('general/locale/weight_unit', $unit);
}

function resolveWeight(array $config, mixed $raw, string $platform = 'custom'): mixed
{
    $mapper = new Maho_FeedManager_Model_Mapper(weightFeed($platform));

    return $mapper->resolveFieldValue(
        ['source_type' => 'attribute', 'source_value' => 'weight'] + $config,
        ['weight' => $raw],
        weightProduct(),
    );
}

afterEach(function (): void {
    weightUnit('');
});

describe('Feed weight unit', function (): void {
    it('appends the store weight unit to a declared measure field', function (): void {
        weightUnit('kgs');

        expect(resolveWeight(['unit' => 'weight'], '2.5000'))->toBe('2.5 kg');
    });

    it('appends pounds when the store weighs in pounds', function (): void {
        weightUnit('lbs');

        expect(resolveWeight(['unit' => 'weight'], '2.5000'))->toBe('2.5 lb');
    });

    it('drops the trailing zeros of a whole weight', function (): void {
        weightUnit('kgs');

        expect(resolveWeight(['unit' => 'weight'], '3.0000'))->toBe('3 kg');
    });

    // A bare number is malformed, and Google reads a malformed value as missing. An empty
    // field reads as missing too, and it does not claim a unit the store never chose.
    it('exports nothing when the store declares no weight unit', function (): void {
        weightUnit('');

        expect(resolveWeight(['unit' => 'weight'], '2.5000'))->toBe('');
    });

    it('exports nothing for a unit the platforms do not accept', function (): void {
        weightUnit('t');

        expect(resolveWeight(['unit' => 'weight'], '2.5000'))->toBe('');
    });

    it('leaves a field that declares no measure alone', function (): void {
        weightUnit('kgs');

        expect(resolveWeight([], '2.5000'))->toBe('2.5000');
    });

    it('leaves a non numeric value alone', function (): void {
        weightUnit('kgs');

        expect(resolveWeight(['unit' => 'weight'], 'heavy'))->toBe('heavy');
    });

    // A feed saved before the declaration existed carries no unit key in its XML structure.
    it('falls back to the platform definition through the element tag', function (): void {
        weightUnit('kgs');

        expect(resolveWeight(['tag' => 'g:shipping_weight'], '2.5000', 'google'))->toBe('2.5 kg');
    });

    it('falls back through an unprefixed element tag', function (): void {
        weightUnit('kgs');

        expect(resolveWeight(['tag' => 'product_weight'], '2.5000', 'google'))->toBe('2.5 kg');
    });

    it('does not invent a measure for an unrelated tag', function (): void {
        weightUnit('kgs');

        expect(resolveWeight(['tag' => 'g:title'], '2.5000', 'google'))->toBe('2.5000');
    });
});

describe('Feed weight conversion', function (): void {
    it('converts to the only unit the platform accepts', function (): void {
        weightUnit('lbs');

        expect(resolveWeight(['tag' => 'Weight'], '2.5000', 'trovaprezzi'))->toBe('1.134');
    });

    it('exports a bare number, not a suffixed one', function (): void {
        weightUnit('kgs');

        expect(resolveWeight(['tag' => 'Weight'], '2.5000', 'trovaprezzi'))->toBe('2.5');
    });

    it('exports nothing when the store declares no unit to convert from', function (): void {
        weightUnit('');

        expect(resolveWeight(['tag' => 'Weight'], '2.5000', 'trovaprezzi'))->toBe('');
    });

    // Tons are not in the list the Google family accepts, but they convert to kilograms.
    it('converts a unit the suffix mode would reject', function (): void {
        weightUnit('t');

        expect(resolveWeight(['tag' => 'Weight'], '2.0000', 'trovaprezzi'))->toBe('2000');
        expect(resolveWeight(['unit' => 'weight'], '2.0000', 'google'))->toBe('');
    });
});

describe('Platform weight declarations', function (): void {
    it('declares the weight fields that need a unit', function (): void {
        $expected = [
            'google' => ['product_weight', 'shipping_weight'],
            'bing' => ['shipping_weight'],
            'facebook' => ['shipping_weight'],
            'pinterest' => ['shipping_weight'],
            'openai' => ['shipping_weight'],
        ];

        foreach ($expected as $platform => $fields) {
            $adapter = Maho_FeedManager_Model_Platform::getAdapter($platform);
            expect($adapter)->not->toBeNull();

            foreach ($fields as $field) {
                expect(Maho_FeedManager_Model_Mapper::unitTypeOf($adapter, $field))
                    ->toBe(Maho_FeedManager_Model_Mapper::UNIT_TYPE_WEIGHT, "$platform/$field");
            }
        }
    });

    it('declares kilograms as the only unit Trovaprezzi accepts', function (): void {
        $adapter = Maho_FeedManager_Model_Platform::getAdapter('trovaprezzi');

        expect(Maho_FeedManager_Model_Mapper::unitTypeOf($adapter, 'Weight'))->toBe(Maho_FeedManager_Model_Mapper::UNIT_TYPE_WEIGHT);
        expect(Maho_FeedManager_Model_Mapper::unitTargetOf($adapter, 'Weight'))->toBe('kg');
    });

    it('leaves the Google family free to use any accepted unit', function (): void {
        $adapter = Maho_FeedManager_Model_Platform::getAdapter('google');

        expect(Maho_FeedManager_Model_Mapper::unitTargetOf($adapter, 'shipping_weight'))->toBe('');
    });

    it('carries the declaration into the default XML structure', function (): void {
        $rows = Maho_FeedManager_Model_Platform::getAdapter('google')->getDefaultXmlStructure();
        $weighted = array_filter($rows, static fn(array $r): bool => ($r['unit'] ?? '') === 'weight');

        $tags = array_map(static fn(array $r): string => $r['tag'], $weighted);
        sort($tags);

        expect($tags)->toBe(['g:product_weight', 'g:shipping_weight']);
    });
});
