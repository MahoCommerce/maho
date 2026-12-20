<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\MahoBackendTestCase;

uses(MahoBackendTestCase::class);

it('skips cached EAV attributes without an attribute_code', function () {
    $storeId = 999999;
    $cacheId = Mage_Eav_Model_Config::ENTITIES_CACHE_ID . '_' . $storeId;
    $cacheData = [
        '_entityTypes' => [
            1 => [
                'entity_type_id' => 1,
                'entity_type_code' => 'catalog_product',
                'entity_model' => 'catalog/product',
            ],
        ],
        '_entityTypeAttributes' => [
            1 => [
                ['attribute_id' => 101, 'attribute_code' => 'name'],
                ['attribute_id' => 102],
                ['attribute_id' => 103, 'attribute_code' => ''],
            ],
        ],
        '_attributeSetInfo' => [],
    ];
    Mage::app()->saveCache(serialize($cacheData), $cacheId, ['eav']);
    try {
        $config = new class extends Mage_Eav_Model_Config {
            public function loadFromCacheForStore(int $storeId): bool
            {
                return $this->_loadFromCache($storeId);
            }

            /**
             * @return array<int, array<string, mixed>>
             */
            public function loadedEntityAttributes(int $storeId, int $entityTypeId): array
            {
                return $this->_entityTypeAttributes[$storeId][$entityTypeId] ?? [];
            }

            /**
             * @return array<string, int>
             */
            public function loadedAttributeIdsByCode(int $storeId, int $entityTypeId): array
            {
                return $this->_entityTypeAttributeIdByCode[$storeId][$entityTypeId] ?? [];
            }
        };

        expect($config->loadFromCacheForStore($storeId))->toBeTrue()
            ->and(array_keys($config->loadedEntityAttributes($storeId, 1)))->toBe([101])
            ->and($config->loadedAttributeIdsByCode($storeId, 1))->toBe(['name' => 101]);
    } finally {
        Mage::app()->removeCache($cacheId);
    }
});
