<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogInventory
 */

declare(strict_types=1);

namespace Mage\CatalogInventory\Api;

use ApiPlatform\Metadata\Operation;
use Mage;
use Mage_Catalog_Service_Product;
use Mage_CatalogInventory_Model_Stock_Item;
use Mage_CatalogInventory_Service_Stock;
use Mage_Core_Exception;
use Maho\ApiPlatform\Http\RequestInput;

/**
 * Give a stock update of one product or of up to 100 products, by SKU, to the stock service.
 */
final class StockUpdateProcessor extends \Maho\ApiPlatform\Processor
{
    private const int MAX_BULK_ITEMS = 100;

    #[\Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): StockUpdate
    {
        $name = (string) $operation->getName();
        if ($name === 'bulkUpdate' || $name === 'update') {
            $input = $context['args']['input'] ?? [];
            return $name === 'update' ? $this->updateOne($input) : $this->updateMany(RequestInput::of($input)->list('items') ?? []);
        }

        $body = self::withoutUriVariables($this->parseRequestBody($context['request'] ?? null), $uriVariables);
        if (isset($uriVariables['sku'])) {
            self::rejectUnknownFields($body, self::fields());
            return $this->updateOne(['sku' => (string) $uriVariables['sku']] + $body, isMergePatch: true);
        }
        self::rejectUnknownFields($body, ['items']);
        return $this->updateMany(RequestInput::of($body)->list('items') ?? []);
    }

    /**
     * @return list<string> the stock fields of a write, in camel case
     */
    private static function fields(): array
    {
        return array_map(
            static fn(string $column): string => lcfirst(str_replace('_', '', ucwords($column, '_'))),
            array_keys(Mage_CatalogInventory_Service_Stock::COLUMNS),
        );
    }

    private static function stock(): Mage_CatalogInventory_Service_Stock
    {
        /** @var Mage_CatalogInventory_Service_Stock */
        return Mage::getService('cataloginventory/stock');
    }

    private static function products(): Mage_Catalog_Service_Product
    {
        /** @var Mage_Catalog_Service_Product */
        return Mage::getService('catalog/product');
    }

    /**
     * @param array<string, mixed> $input
     */
    private function updateOne(array $input, bool $isMergePatch = false): StockUpdate
    {
        $sku = RequestInput::of($input)->string('sku') ?? '';
        if ($sku === '') {
            throw new \Mage_Core_Exception_Input()->addError('sku', 'SKU is required');
        }
        // A missing qty leaves the stored quantity as it is, so a request that only changes the flags keeps the stock
        $columns = self::readColumns($input, isMergePatch: $isMergePatch);
        if ($columns === []) {
            throw new Mage_Core_Exception('At least one stock field must be provided');
        }
        $productId = self::products()->getIdBySku($sku)
            ?? throw new \Mage_Core_Exception_NoSuchEntity("Product not found for SKU: {$sku}");
        self::products()->assertIdsInStores([$productId], $this->requireUser()->getAllowedStoreIds());

        $item = self::stock()->getByProductId($productId);
        $previousQty = (float) $item->getQty();
        self::stock()->update($item, $columns);

        return $this->toDto($sku, $item, $previousQty, $columns);
    }

    /**
     * Return the stock change in $input as the stock service reads it. A value of the wrong type is a 400.
     *
     * @param array<array-key, mixed> $input
     * @param string $path where $input sits in the request, for its errors
     * @param bool $isMergePatch true to give a field that is null the value of a new stock item, false to skip it
     * @return array<string, float|int>
     */
    public static function readColumns(array $input, string $path = '', bool $isMergePatch = false): array
    {
        $request = RequestInput::of($input, $path);
        $values = [];
        $defaults = [];
        foreach (array_keys($input) as $key) {
            $column = self::stock()->columnOf((string) $key);
            if ($column === null) {
                continue;
            }
            $value = match (Mage_CatalogInventory_Service_Stock::COLUMNS[$column]) {
                'float' => $request->float((string) $key),
                'int' => $request->int((string) $key),
                default => $request->bool((string) $key),
            };
            if ($value !== null) {
                $values[$column] = is_bool($value) ? (int) $value : $value;
            } elseif ($isMergePatch) {
                $defaults += self::stock()->getDefaultChange($column);
            }
        }
        return $values + $defaults;
    }

    /**
     * @param list<mixed> $items
     */
    private function updateMany(array $items): StockUpdate
    {
        if ($items === []) {
            throw new Mage_Core_Exception('Items array is required and cannot be empty');
        }
        if (count($items) > self::MAX_BULK_ITEMS) {
            throw new Mage_Core_Exception('Maximum ' . self::MAX_BULK_ITEMS . ' items per bulk update');
        }

        $rows = RequestInput::rowsOf($items, 'items');
        $changes = [];
        foreach ($items as $index => $item) {
            $sku = $rows[$index]->string('sku') ?? '';
            if ($sku === '') {
                throw new Mage_Core_Exception("Item at index {$index}: SKU is required");
            }
            $productId = self::products()->getIdBySku($sku)
                ?? throw new Mage_Core_Exception("Item at index {$index}: Product not found for SKU: {$sku}");
            $changes[$index] = ['sku' => $sku, 'id' => $productId, 'data' => self::readColumns($item, "items[{$index}]")];
        }
        self::products()->assertIdsInStores(array_column($changes, 'id'), $this->requireUser()->getAllowedStoreIds());

        $stockItems = [];
        $previousQty = [];
        foreach ($changes as $index => $change) {
            $stockItems[$index] = self::stock()->getByProductId($change['id']);
            $previousQty[$index] = (float) $stockItems[$index]->getQty();
        }
        self::stock()->updateAll(array_map(
            fn(int|string $index): array => [$stockItems[$index], $changes[$index]['data']],
            array_keys($changes),
        ));

        $dto = new StockUpdate();
        $dto->sku = 'bulk';
        $dto->success = true;
        $dto->results = array_map(
            fn(int|string $index): StockUpdate => $this->toDto($changes[$index]['sku'], $stockItems[$index], $previousQty[$index], $changes[$index]['data']),
            array_keys($changes),
        );
        return $dto;
    }

    /**
     * @param array<string, mixed> $data the columns that the update wrote
     */
    private function toDto(string $sku, Mage_CatalogInventory_Model_Stock_Item $item, float $previousQty, array $data): StockUpdate
    {
        $dto = new StockUpdate();
        $dto->sku = $sku;
        $dto->qty = (float) $item->getQty();
        $dto->isInStock = (bool) $item->getData('is_in_stock');
        $dto->manageStock = (bool) $item->getData('manage_stock');
        $dto->previousQty = $previousQty;
        foreach (array_diff_key($data, ['qty' => true, 'is_in_stock' => true, 'manage_stock' => true]) as $column => $value) {
            $property = lcfirst(str_replace('_', '', ucwords((string) $column, '_')));
            if (property_exists($dto, $property)) {
                $dto->$property = Mage_CatalogInventory_Service_Stock::COLUMNS[$column] === 'bool' ? (bool) $value : $value;
            }
        }
        $dto->success = true;
        return $dto;
    }
}
