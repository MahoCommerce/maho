<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\ApiPlatform\CrudResource;

uses(Tests\MahoBackendTestCase::class);

describe('CrudResource::filterContent() and the {{block}} directive', function (): void {
    beforeEach(function (): void {
        $this->identifier = 'filter-content-' . substr(uniqid(), -8);
        $this->block = Mage::getModel('cms/block')
            ->setData([
                'identifier' => $this->identifier,
                'title' => 'Filter content probe',
                'content' => '<p>Legal terms</p>',
                'is_active' => 1,
                'stores' => [0],
            ])
            ->save();
        $this->storeId = (int) Mage::app()->getDefaultStoreView()->getId();
    });

    afterEach(function (): void {
        $this->block->delete();
    });

    it('resolves the shorthand with id and no type', function (): void {
        expect(CrudResource::filterContent('{{block id="' . $this->identifier . '"}}', $this->storeId))
            ->toBe('<p>Legal terms</p>');
    });

    it('resolves type="cms/block" with block_id', function (): void {
        expect(CrudResource::filterContent("{{block block_id='{$this->identifier}' type='cms/block'}}", $this->storeId))
            ->toBe('<p>Legal terms</p>');
    });

    it('resolves a numeric block ID, as the storefront does', function (): void {
        expect(CrudResource::filterContent('{{block id="' . $this->block->getId() . '"}}', $this->storeId))
            ->toBe('<p>Legal terms</p>');
    });

    it('strips a block type that needs the storefront, also when it has an id', function (): void {
        expect(CrudResource::filterContent('A{{block type="core/template" id="' . $this->identifier . '"}}B', $this->storeId))
            ->toBe('AB');
    });
});
