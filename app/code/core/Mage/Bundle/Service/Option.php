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
 * @phpstan-import-type BundleOptionData from Mage_Catalog_Model_Product
 * @phpstan-import-type BundleSelectionData from Mage_Catalog_Model_Product
 * A selection that a client writes to a bundle option, with these keys.
 * - selection_id: the ID of the selection to change; without it, the selection is new
 * - product_id: the ID of the product of the selection, which a new selection needs
 * - selection_price_value, selection_price_type: the price of the selection, fixed (0) or percent (1)
 * - selection_can_change_qty, is_default: 1 when the customer can change the quantity, and when the selection is
 *   selected first
 * A null gives the field the value of a new selection.
 * @phpstan-type SelectionInput array{selection_id?: int, product_id?: int|null, selection_qty?: float|null, selection_price_value?: float|null, selection_price_type?: int|null, selection_can_change_qty?: int|null, is_default?: int|null, position?: int|null}
 */
class Mage_Bundle_Service_Option
{
    private const array OPTION_FIELDS = ['title', 'type', 'required', 'position'];

    private const array SELECTION_FIELDS = [
        'selection_id', 'product_id', 'position', 'is_default', 'selection_price_type',
        'selection_price_value', 'selection_qty', 'selection_can_change_qty',
    ];

    private const array NEW_SELECTION = [
        'selection_qty' => 1.0,
        'selection_price_value' => 0.0,
        'selection_price_type' => 0,
        'selection_can_change_qty' => 1,
        'is_default' => 0,
        'position' => 0,
    ];

    /**
     * Return an unsaved option with the default values of a new option.
     */
    public function newOption(): Option
    {
        /** @var Option $option */
        $option = Mage::getModel('bundle/option');
        return $option->setType('select')->setRequired()->setPosition(0);
    }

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
     * Save $option, a new option of $product or one from getById(). $selections is the list of the selections of the
     * option after the save: an array with the "selection_id" of a selection changes the fields of that selection that
     * it holds, an array without it adds a selection, and the selections that the list leaves out are deleted. Without
     * this list, the selections stay.
     *
     * @param list<SelectionInput>|null $selections
     * @param list<int>|null $websiteIds with a list, the product of each new selection must be in one of these websites
     * @throws Mage_Core_Exception_Input for an invalid option or selection
     * @throws Mage_Core_Exception_Forbidden for a selection product outside $websiteIds
     */
    public function save(Product $product, Option $option, ?array $selections = null, ?array $websiteIds = null): Option
    {
        /** @var Mage_Catalog_Service_Product_Link $links */
        $links = Mage::getService('catalog/product_link');
        $links->assertInWebsites(array_column($selections ?? [], 'product_id'), $websiteIds);

        $before = $this->getOptionIds($product);
        $this->write($product, $option, $selections, false);
        $optionId = (int) $option->getId() ?: max(array_diff($this->getOptionIds($product), $before) ?: [0]);
        return $this->getById($product, $optionId);
    }

    public function delete(Product $product, Option $option): void
    {
        $this->write($product, $option, null, true);
    }

    /**
     * @param list<SelectionInput>|null $selectionInputs the selections of $target after the save, or null to keep them
     */
    private function write(Product $product, Option $target, ?array $selectionInputs, bool $delete): void
    {
        $product = Mage::getService('catalog/product')->getById((int) $product->getId());
        $resource = Mage::getSingleton('core/resource');
        $read = $resource->getConnection('core_read');
        $selectionsByOption = [];
        foreach ($read->fetchAll($read->select()
            ->from($resource->getTableName('bundle/selection'), [...self::SELECTION_FIELDS, 'option_id'])
            ->where('parent_product_id = ?', (int) $product->getId())) as $row
        ) {
            $selectionsByOption[(int) $row['option_id']][] = [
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

        $options = [];
        $selections = [];
        $collection = Mage::getResourceModel('bundle/option_collection')
            ->setProductIdFilter((int) $product->getId())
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
        if ($selectionInputs !== null) {
            $targetSelections = $this->mergeSelections($targetSelections, $selectionInputs);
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
     * Return the selections $inputs in the format of the admin product save, with a delete of each selection of $stored
     * that $inputs leaves out.
     *
     * @param list<BundleSelectionData> $stored
     * @param list<SelectionInput> $inputs
     * @return list<BundleSelectionData>
     * @throws Mage_Core_Exception_Input for a selection without a product, or a "selection_id" that is not in $stored
     *     or comes twice
     */
    private function mergeSelections(array $stored, array $inputs): array
    {
        $helper = Mage::helper('bundle');
        $errors = new Mage_Core_Exception_Input();
        $stored = array_column($stored, null, 'selection_id');
        $result = [];
        foreach ($inputs as $index => $selection) {
            $id = $selection['selection_id'] ?? null;
            if ($id !== null && !isset($stored[$id])) {
                $errors->addError('selections', $helper->__('Selection at index %s has an ID that is not a selection of the option, or that an earlier selection has', $index));
                continue;
            }
            if (($id === null || array_key_exists('product_id', $selection)) && (int) ($selection['product_id'] ?? 0) <= 0) {
                $errors->addError('selections', $helper->__('Selection at index %s must have a product', $index));
                continue;
            }
            foreach (self::NEW_SELECTION as $field => $default) {
                if ($id === null || array_key_exists($field, $selection)) {
                    $selection[$field] ??= $default;
                }
            }
            $result[] = $id === null ? ['selection_id' => '', 'delete' => ''] + $selection : $selection + $stored[$id];
            unset($stored[$id ?? '']);
        }
        $errors->throwIfErrors();
        foreach ($stored as $selection) {
            $result[] = ['delete' => '1'] + $selection;
        }
        return $result;
    }

    /**
     * Return the fields of $option that it holds, in the format of the admin product save.
     *
     * @return BundleOptionData
     */
    private function toArray(Option $option): array
    {
        $data = [];
        foreach (self::OPTION_FIELDS as $field) {
            if ($option->hasData($field)) {
                $data[$field] = $option->getData($field);
            }
        }
        $data['option_id'] = $option->getId() ? (string) $option->getId() : '';
        $data['delete'] = '';
        return $data;
    }

    /**
     * @return list<int>
     */
    private function getOptionIds(Product $product): array
    {
        return array_map(intval(...), Mage::getResourceModel('bundle/option_collection')->setProductIdFilter((int) $product->getId())->getAllIds());
    }
}
