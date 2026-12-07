<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The category product indexer keeps the store list in memory. A failed read must not keep an empty list, because
 * a full reindex with no stores empties the index.
 */
it('reads the stores again after a failed read of the stores', function (): void {
    $indexer = new class extends Mage_Catalog_Model_Resource_Category_Indexer_Product {
        public bool $failStoreTable = false;

        #[\Override]
        public function getTable($entityName): string
        {
            if ($entityName === 'core/store' && $this->failStoreTable) {
                $this->failStoreTable = false;
                return 'category_index_missing_store_table';
            }
            return parent::getTable($entityName);
        }

        /**
         * @return list<array{store_id: int, website_id: int, root_path: string, root_id: int}>
         */
        public function readStoresInfo(): array
        {
            return $this->_getStoresInfo();
        }
    };

    // The constructor reads the table name too, so the failure starts after it
    $indexer->failStoreTable = true;
    expect(fn() => $indexer->readStoresInfo())->toThrow(Exception::class);
    expect($indexer->readStoresInfo())->not->toBeEmpty();
});
