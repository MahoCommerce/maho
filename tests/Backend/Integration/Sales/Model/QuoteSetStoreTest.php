<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

beforeEach(function (): void {
    Mage::app()->setCurrentStore(1);
    $this->db = Mage::getSingleton('core/resource')->getConnection('core_write');
    $this->db->beginTransaction();
});

afterEach(function (): void {
    $this->db->rollBack();
});

it('saves the current store on a new quote', function (): void {
    $quote = Mage::getModel('sales/quote')->setStore(Mage::app()->getStore())->save();

    expect($quote->getId())->not->toBeNull();

    $storeId = $this->db->fetchOne(
        $this->db->select()
            ->from(Mage::getSingleton('core/resource')->getTableName('sales/quote'), ['store_id'])
            ->where('entity_id = ?', $quote->getId()),
    );
    expect((int) $storeId)->toBe(1);
});
