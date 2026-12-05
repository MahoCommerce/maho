<?php

/**
 * Load, save and delete the options of a bundle product and their selections.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Bundle
 */

declare(strict_types=1);

use Mage_Bundle_Model_Option as Option;
use Mage_Catalog_Model_Product as Product;

/**
 * A write saves the product with all its options and selections in the format of the admin product save, so the
 * bundle product type checks them and updates the product relations. The write uses the admin scope.
 *
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 * @phpstan-import-type BundleOptionData from Mage_Catalog_Model_Product
 * @phpstan-import-type BundleSelectionData from Mage_Catalog_Model_Product
 * A selection that a client adds to a bundle option, with these keys.
 * - product_id: the ID of the product of the selection
 * - selection_price_value, selection_price_type: the price of the selection, fixed (0) or percent (1)
 * - selection_can_change_qty, is_default: 1 when the customer can change the quantity, and when the selection is
 *   selected first
 * @phpstan-type NewSelection array{product_id: int, selection_qty: float, selection_price_value: float, selection_price_type: int, selection_can_change_qty: int, is_default: int, position: int}
 */
class Mage_Bundle_Service_Option
{
    private const array SELECTION_FIELDS = [
        'selection_id', 'product_id', 'position', 'is_default', 'selection_price_type',
        'selection_price_value', 'selection_qty', 'selection_can_change_qty',
    ];

    /**
     * @throws Mage_Core_Exception_Input when $optionId is not a positive ID
     * @throws Mage_Core_Exception_NoSuchEntity when $product has no option $optionId
     */
    public function getById(Product $product, int $optionId): Option
    {
        if ($optionId <= 0) {
            throw new Mage_Core_Exception_Input()->addError('option_id', Mage::helper('bundle')->__('optionId is required'));
        }
        /** @var Option $option */
        $option = Mage::getModel('bundle/option')->load($optionId);
        if (!$option->getId() || (int) $option->getParentId() !== (int) $product->getId()) {
            throw new Mage_Core_Exception_NoSuchEntity(Mage::helper('bundle')->__('Bundle option not found'));
        }
        return $option;
    }

    /**
     * Save $option, a new option of $product or one from getById(), and add the selections $selections to it.
     *
     * @param list<NewSelection> $selections
     * @param list<int>|null $websiteIds with a list, the product of each new selection must be in one of these websites
     * @throws Mage_Core_Exception_Input for an invalid option or selection
     * @throws Mage_Core_Exception_Forbidden for a selection product outside $websiteIds
     */
    public function save(Product $product, Option $option, array $selections = [], ?array $websiteIds = null): Option
    {
        /** @var Mage_Catalog_Service_Product_Link $links */
        $links = Mage::getService('catalog/product_link');
        $links->assertInWebsites(array_column($selections, 'product_id'), $websiteIds);

        $before = $this->getOptionIds($product);
        $this->write($product, $option, $selections, false);
        $optionId = (int) $option->getId() ?: (int) max(array_diff($this->getOptionIds($product), $before) ?: [0]);
        return $this->getById($product, $optionId);
    }

    public function delete(Product $product, Option $option): void
    {
        $this->write($product, $option, [], true);
    }

    /**
     * @param list<NewSelection> $newSelections
     */
    private function write(Product $product, Option $target, array $newSelections, bool $delete): void
    {
        $product = Mage::getService('catalog/product')->getById((int) $product->getId());
        $resource = Mage::getSingleton('core/resource');
        $read = $resource->getConnection('core_read');
        $selectionsByOption = [];
        foreach ($read->fetchAll($read->select()
            ->from($resource->getTableName('bundle/selection'), [...self::SELECTION_FIELDS, 'option_id'])
            ->where('parent_product_id = ?', (int) $product->getId())) as $row
        ) {
            $selectionsByOption[(int) $row['option_id']][] = $this->toSelectionData($row);
        }

        $options = [];
        $selections = [];
        $collection = Mage::getResourceModel('bundle/option_collection')
            ->setProductIdFilter($product->getId())
            ->joinValues(Mage_Core_Model_App::ADMIN_STORE_ID);
        foreach ($collection as $option) {
            if ((int) $option->getId() === (int) $target->getId()) {
                $target->setData('title', $target->getData('title') ?? $option->getTitle());
            } else {
                $options[] = $this->toArray($option);
                $selections[] = $selectionsByOption[(int) $option->getId()] ?? [];
            }
        }

        $targetSelections = $selectionsByOption[(int) $target->getId()] ?? [];
        foreach ($newSelections as $selection) {
            $targetSelections[] = ['selection_id' => '', 'delete' => ''] + $selection;
        }
        if ($delete) {
            $targetSelections = array_map(fn(array $selection): array => ['delete' => '1'] + $selection, $targetSelections);
        }
        $options[] = ['delete' => $delete ? '1' : ''] + $this->toArray($target);
        $selections[] = $targetSelections;

        $product->setBundleOptionsData($options);
        $product->setBundleSelectionsData($selections);
        $product->setCanSaveBundleSelections(true);
        Mage::getService('catalog/product')->savePart($product);
    }

    /**
     * Return the fields of $option that it holds, in the format of the admin product save.
     *
     * @return BundleOptionData
     */
    private function toArray(Option $option): array
    {
        $data = [];
        if ($option->hasData('title')) {
            $data['title'] = $option->getTitle();
        }
        if ($option->hasData('type')) {
            $data['type'] = $option->getType();
        }
        if ($option->hasData('required')) {
            $data['required'] = $option->getRequired();
        }
        if ($option->hasData('position')) {
            $data['position'] = $option->getPosition();
        }
        $data['option_id'] = $option->getId() ? (string) $option->getId() : '';
        $data['delete'] = '';
        return $data;
    }

    /**
     * Return the selection row $row of the database in the format of the admin product save.
     *
     * @param array<string, DbValue> $row
     * @return BundleSelectionData
     */
    private function toSelectionData(array $row): array
    {
        return [
            'delete' => '',
            'selection_id' => (int) $row['selection_id'],
            'option_id' => (int) $row['option_id'],
            'product_id' => (int) $row['product_id'],
            'position' => (int) $row['position'],
            'is_default' => (int) $row['is_default'],
            'selection_price_type' => (int) $row['selection_price_type'],
            'selection_price_value' => (float) $row['selection_price_value'],
            'selection_qty' => $row['selection_qty'] === null ? null : (float) $row['selection_qty'],
            'selection_can_change_qty' => (int) $row['selection_can_change_qty'],
        ];
    }

    /**
     * @return list<int>
     */
    private function getOptionIds(Product $product): array
    {
        return array_map(intval(...), Mage::getResourceModel('bundle/option_collection')->setProductIdFilter($product->getId())->getAllIds());
    }
}
