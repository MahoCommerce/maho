<?php

/**
 * Load, save and delete the custom options of a product.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

use Mage_Catalog_Model_Product as Product;
use Mage_Catalog_Model_Product_Option as Option;

/**
 * A write saves the product with all its options in the format of the admin product save, so the product and the
 * options follow the same code: the option model checks each option, and the product sets has_options and
 * required_options. The save of the product uses the admin scope.
 *
 * A custom option has a title in each store view, as in the admin product form. Only the title can be changed in a
 * store view: when the product of a write is loaded in a store view, the write of an option saves only the titles of
 * the option and of its values in that store view, and refuses a change of another field.
 *
 * @phpstan-import-type ProductOptionData from Mage_Catalog_Model_Product
 * @phpstan-import-type ProductOptionValueData from Mage_Catalog_Model_Product
 * A value that a client gives to a custom option of the select type, with the fields that the client sent.
 * option_type_id names an existing value, price_type is fixed or percent, and use_default lists the fields whose
 * store view value goes back to the default value.
 * A null gives the field the value of a new option value.
 * @phpstan-type NewValue array{option_type_id?: int, title?: string|null, price?: float|null, price_type?: string|null, sku?: string|null, sort_order?: int|null, use_default?: list<string>}
 */
class Mage_Catalog_Service_Product_Option
{
    private const array FIELDS = [
        'title', 'type', 'is_require', 'sort_order', 'price', 'price_type', 'sku',
        'max_characters', 'file_extension', 'image_size_x', 'image_size_y',
    ];

    private const array VALUE_FIELDS = ['title', 'price', 'price_type', 'sku', 'sort_order'];

    /**
     * Return an unsaved option with the default values of a new option.
     */
    public function newOption(): Option
    {
        /** @var Option $option */
        $option = Mage::getModel('catalog/product_option');
        return $option->addData(['is_require' => false, 'sort_order' => 0, 'price' => 0.0, 'price_type' => 'fixed']);
    }

    /**
     * Load the option $optionId of $product, with its title and price in the store view of $product.
     *
     * @throws Mage_Core_Exception_NoSuchEntity when $product has no option $optionId
     */
    public function getById(Product $product, int $optionId): Option
    {
        $storeId = (int) $product->getStoreId();
        /** @var Option $option */
        $option = Mage::getResourceModel('catalog/product_option_collection')
            ->addProductToFilter($product->getId())
            ->addIdsToFilter($optionId)
            ->addTitleToResult($storeId)
            ->addPriceToResult($storeId)
            ->getFirstItem();
        if (!$option->getId()) {
            throw new Mage_Core_Exception_NoSuchEntity(Mage::helper('catalog')->__('Option not found'));
        }
        // The values of the option are read in the store view of the option
        return $option->setData('store_id', $storeId);
    }

    /**
     * Save $option, a new option of $product or one from getById(). For a select type, the data "values" is the list of
     * the values of the option after the save: an array with the "option_type_id" of a value changes the fields of
     * that value that it holds, an array without it adds a value, and the values that the list leaves out are
     * deleted. Without this list, the values stay.
     *
     * When $product is loaded in a store view, an option from getById() keeps its fields and gets the title of the
     * store view, and each array in "values" is the store view title of one value: its "option_type_id" names the
     * value, and the values that the list leaves out keep their titles. A title that is identical to the title that
     * the store view shows writes nothing, so a store view that shows the default title keeps it. A new option gets
     * its title as the default title and as the title of the store view, as in the admin product form.
     *
     * In a store view, the data "use_default" of an option from getById(), and the key "use_default" of an array in
     * "values", list the fields whose store view value goes back to the default value, as the "Use Default"
     * checkboxes of the admin product form: only "title". It deletes the store view title and wins over a title in
     * the same data.
     *
     * @throws Mage_Core_Exception_Input for an invalid title, type or value, a negative price of an option that has no
     *     values, a change of a field other than the title in a store view, or a "use_default" in the default scope
     *     or with a field other than the title
     * @throws Mage_Core_Exception_Conflict when the product cannot have custom options, as a bundle with a dynamic price
     * @throws Mage_Core_Exception for a forbidden file extension
     */
    public function save(Product $product, Option $option): Option
    {
        $storeId = (int) $product->getStoreId();
        if ($storeId !== Mage_Core_Model_App::ADMIN_STORE_ID && $option->getId()) {
            return $this->saveStoreTitles($product, $option);
        }
        if ($storeId === Mage_Core_Model_App::ADMIN_STORE_ID) {
            $this->assertNoUseDefault($option);
        }
        if ($option->getGroupByType() !== Option::OPTION_GROUP_SELECT && (float) $option->getData('price') < 0) {
            throw new Mage_Core_Exception_Input()->addError('price', Mage::helper('catalog')->__('Price must not be negative'));
        }
        if ($storeId === Mage_Core_Model_App::ADMIN_STORE_ID) {
            return $this->writeAndLoad($product, $option);
        }

        // A failed title write must not leave the new option, or a retry of the request adds it twice
        $resource = Mage::getResourceSingleton('catalog/product_option');
        $resource->beginTransaction();
        try {
            $option = $this->writeAndLoad($product, $option);
            $this->saveTitles($option, $option->getValuesCollection()->getItems(), $storeId);
            $resource->commit();
        } catch (Throwable $e) {
            $resource->rollBack();
            throw $e;
        }
        return $this->getById($product, (int) $option->getId());
    }

    public function delete(Product $product, Option $option): void
    {
        $this->write($product, $option, true);
    }

    /**
     * Open the file that a shopper uploaded for a file option of a cart item. $quoteItemOptionId is the ID of the
     * option of the cart item, and $key is the secret key of the file. The caller closes the stream.
     *
     * @return array{stream: resource, size: int|null, title: string, type: string}
     * @throws Mage_Core_Exception_NoSuchEntity when the cart item has no such file option, or the file is gone
     * @throws Mage_Core_Exception_Forbidden when $key is not the secret key of the file
     */
    public function openUploadedFile(int $quoteItemOptionId, string $key): array
    {
        return $this->openItemOptionFile(Mage::getModel('sales/quote_item_option')->load($quoteItemOptionId), $key);
    }

    /**
     * Open the file that a shopper uploaded for a file option. $itemOption is the option of a cart item or of a
     * wishlist item, and $key is the secret key of the file. The caller closes the stream.
     *
     * @return array{stream: resource, size: int|null, title: string, type: string}
     * @throws Mage_Core_Exception_NoSuchEntity when $itemOption is not a file option, or the file is gone
     * @throws Mage_Core_Exception_Forbidden when $key is not the secret key of the file
     */
    public function openItemOptionFile(Mage_Sales_Model_Quote_Item_Option|Mage_Wishlist_Model_Item_Option $itemOption, string $key): array
    {
        $helper = Mage::helper('catalog');

        // Only a file option holds a stored file: the value of another option is the text of the shopper
        $optionId = str_starts_with((string) $itemOption->getCode(), Mage_Catalog_Model_Product_Type_Abstract::OPTION_PREFIX)
            ? substr((string) $itemOption->getCode(), strlen(Mage_Catalog_Model_Product_Type_Abstract::OPTION_PREFIX))
            : '';
        $productOption = ctype_digit($optionId) ? Mage::getModel('catalog/product_option')->load((int) $optionId) : null;
        if (!$itemOption->getId()
            || !$productOption?->getId()
            || (int) $productOption->getProductId() !== (int) $itemOption->getProductId()
            || $productOption->getType() !== Option::OPTION_TYPE_FILE
        ) {
            throw new Mage_Core_Exception_NoSuchEntity($helper->__('File not found'));
        }

        try {
            $value = Mage::helper('core/unserializeArray')->unserialize((string) $itemOption->getValue());
        } catch (Exception) {
            $value = null;
        }
        if (!is_array($value)) {
            throw new Mage_Core_Exception_NoSuchEntity($helper->__('File not found'));
        }
        if (!isset($value['secret_key']) || !hash_equals((string) $value['secret_key'], $key)) {
            throw new Mage_Core_Exception_Forbidden($helper->__('Invalid key'));
        }

        $file = Mage::getModel('catalog/product_option_type_file')->openStoredFile($value);
        if ($file === null) {
            throw new Mage_Core_Exception_NoSuchEntity($helper->__('File not found on disk'));
        }

        return $file + [
            'title' => (string) ($value['title'] ?? 'file'),
            'type' => (string) ($value['type'] ?? 'application/octet-stream'),
        ];
    }

    /**
     * Save the titles of $option and of its values in the store view of $product.
     *
     * @throws Mage_Core_Exception_Input
     */
    private function saveStoreTitles(Product $product, Option $option): Option
    {
        $helper = Mage::helper('catalog');
        $errors = new Mage_Core_Exception_Input();
        $optionUsesDefault = $this->usesDefaultTitle($option->getData('use_default'), null, $errors);
        if (!$optionUsesDefault && trim((string) $option->getTitle()) === '') {
            $errors->addError('title', $helper->__('Title is required'));
        }
        $fields = array_diff(self::FIELDS, ['title']);
        if ($option->getGroupByType() === Option::OPTION_GROUP_SELECT) {
            // A select option stores no price of its own, and no save writes one: its values have the prices
            $fields = array_diff($fields, ['price', 'price_type']);
        }
        // GET shows a price converted to the currency of the store view, so that price is not a change
        $shownPrice = Mage::helper('catalog')->deriveOptionPrice(new \Maho\DataObject($option->getOrigData() ?? []), $product->getStoreId());
        foreach ($fields as $field) {
            if ($option->hasData($field) && $option->dataHasChangedFor($field)
                && ($field !== 'price' || $shownPrice === null || $option->getData('price') != $shownPrice)
            ) {
                $errors->addError($field, $helper->__('Only the title can be changed in a store view. Change this field without a store view.'));
            }
        }

        $values = [];
        $current = $option->getGroupByType() === Option::OPTION_GROUP_SELECT ? $option->getValuesCollection() : null;
        $rows = $option->getData('values');
        $used = [];
        foreach (is_array($rows) ? array_values($rows) : [] as $index => $row) {
            $value = $current?->getItemById((int) ($row['option_type_id'] ?? 0));
            if ($value === null) {
                $errors->addError('values', $helper->__('Value at index %s must have the ID of a value of the option', $index));
                continue;
            }
            if (isset($used[(int) $value->getId()])) {
                $errors->addError('values', $helper->__('Value at index %s has the same ID as an earlier value', $index));
                continue;
            }
            $used[(int) $value->getId()] = true;
            foreach (array_diff(self::VALUE_FIELDS, ['title']) as $field) {
                if (array_key_exists($field, $row) && $row[$field] != $value->getData($field)
                    && ($field !== 'price' || $row['price'] != $value->getPrice())
                ) {
                    $errors->addError('values', $helper->__('Value at index %s: only the title can be changed in a store view. Change the other fields without a store view.', $index));
                    break;
                }
            }
            if ($this->usesDefaultTitle($row['use_default'] ?? null, $index, $errors)) {
                $values[] = $value->setData('scope', ['title' => true]);
            } elseif (array_key_exists('title', $row)) {
                if (trim((string) $row['title']) === '') {
                    $errors->addError('values', $helper->__('Value at index %s must have a title', $index));
                } elseif ($row['title'] !== $value->getTitle()) {
                    $values[] = $value->setData('title', (string) $row['title']);
                }
            }
        }
        $errors->throwIfErrors();

        if ($optionUsesDefault) {
            $option->setData('scope', ['title' => true]);
        }
        // A strict compare: dataHasChangedFor() is loose, so "01" would not replace "1"
        $titleChanged = (string) $option->getTitle() !== (string) $option->getOrigData('title');
        $this->saveTitles($optionUsesDefault || $titleChanged ? $option : null, $values, (int) $product->getStoreId());
        $product->cleanModelCache();
        return $this->getById($product, (int) $option->getId());
    }

    /**
     * Whether $codes, the "use_default" of the option ($index null) or of the value at $index, asks for the default
     * title. Adds an error to $errors for each other code.
     */
    private function usesDefaultTitle(mixed $codes, ?int $index, Mage_Core_Exception_Input $errors): bool
    {
        $codes = is_array($codes) ? array_map(strval(...), $codes) : [];
        foreach (array_diff($codes, ['title']) as $code) {
            $index === null
                ? $errors->addError('use_default', Mage::helper('catalog')->__('Unknown field for the default value: %s', $code))
                : $errors->addError('values', Mage::helper('catalog')->__('Value at index %s: unknown field for the default value: %s', $index, $code));
        }
        return in_array('title', $codes, true);
    }

    /**
     * @throws Mage_Core_Exception_Input when $option or one of its "values" has a "use_default"
     */
    private function assertNoUseDefault(Option $option): void
    {
        $helper = Mage::helper('catalog');
        $errors = new Mage_Core_Exception_Input();
        if (($option->getData('use_default') ?? []) !== []) {
            $errors->addError('use_default', $helper->__('Only a store view can use the default value: the default scope holds the default value.'));
        }
        $rows = $option->getData('values');
        foreach (is_array($rows) ? array_values($rows) : [] as $index => $row) {
            if (($row['use_default'] ?? []) !== []) {
                $errors->addError('values', $helper->__('Value at index %s: only a store view can use the default value.', $index));
            }
        }
        $errors->throwIfErrors();
    }

    /**
     * Save the title of $option and the titles of $values as the titles of the store view $storeId. A model with the
     * data "scope" ['title' => true] has its store view title deleted, as the admin product form does.
     *
     * @param array<Mage_Catalog_Model_Product_Option_Value> $values
     */
    private function saveTitles(?Option $option, array $values, int $storeId): void
    {
        $resource = Mage::getResourceSingleton('catalog/product_option');
        $resource->beginTransaction();
        try {
            $option?->getResource()->saveTitle($option->setData('store_id', $storeId));
            foreach ($values as $value) {
                $value->getResource()->saveTitle($value->setData('store_id', $storeId));
            }
            $resource->commit();
        } catch (Throwable $e) {
            $resource->rollBack();
            throw $e;
        }
    }

    private function writeAndLoad(Product $product, Option $option): Option
    {
        $saved = $this->write($product, $option, false);
        // The option of the save is the last one, so the option instance of the product holds the ID of a new option
        return $this->getById($saved, (int) ($option->getId() ?: $saved->getOptionInstance()->getId()));
    }

    private function write(Product $product, Option $target, bool $delete): Product
    {
        $product = Mage::getService('catalog/product')->getById((int) $product->getId());
        if (!$delete && !$product->getTypeInstance(true)->allowsCustomOptions($product)) {
            throw new Mage_Core_Exception_Conflict(Mage::helper('catalog')->__('This product cannot have custom options.'));
        }
        $options = [];
        foreach ($product->getProductOptionsCollection() as $option) {
            if ((int) $option->getId() !== (int) $target->getId()) {
                $options[] = $this->toArray($option, array_values($option->getValues() ?? []), null);
            }
        }
        $values = $target->getId() ? array_values($target->getValuesCollection()->getItems()) : [];
        $newValues = $target->getData('values');
        $data = $this->toArray($target, $values, is_array($newValues) ? $newValues : null);
        $data['is_delete'] = $delete ? '1' : '';
        $data['previous_type'] = (string) $target->getOrigData('type');
        $options[] = $data;

        $product->setProductOptions($options);
        $product->setCanSaveCustomOptions(true);
        Mage::getService('catalog/product')->savePart($product);
        return $product;
    }

    /**
     * Return the fields of $option that it holds, in the format of the admin product save. Each array in $newValues
     * with an "option_type_id" changes that value of $values, an array without it adds a value, and the values that
     * $newValues leaves out are deleted, as in the admin product form. A changed value keeps its ID and its store view
     * titles.
     *
     * @param list<Mage_Catalog_Model_Product_Option_Value> $values the values that the option has now
     * @param list<NewValue>|null $newValues the values of the option after the save, or null to keep $values
     * @return ProductOptionData
     * @throws Mage_Core_Exception_Input when an "option_type_id" in $newValues is not the ID of a value in $values, or
     *     comes twice
     */
    private function toArray(Option $option, array $values, ?array $newValues): array
    {
        $data = [];
        foreach (self::FIELDS as $field) {
            if ($option->hasData($field)) {
                $data[$field] = $option->getData($field);
            }
        }
        $data['option_id'] = (string) ($option->getId() ?: '0');
        $data['is_delete'] = '';
        if ($option->getGroupByType() !== Option::OPTION_GROUP_SELECT) {
            return $data;
        }

        $data['values'] = [];
        $current = [];
        foreach ($values as $value) {
            $current[(int) $value->getId()] = $value;
        }
        $errors = new Mage_Core_Exception_Input();
        $used = [];
        foreach (array_values($newValues ?? []) as $index => $row) {
            $newValue = ['title' => '', 'price' => 0.0, 'price_type' => 'fixed', 'sku' => '', 'sort_order' => $index];
            $fields = array_intersect_key($row, array_flip(self::VALUE_FIELDS));
            foreach ($fields as $field => $value) {
                $fields[$field] = $value ?? $newValue[$field];
            }
            if (!isset($row['option_type_id'])) {
                $data['values'][] = $fields + $newValue + ['option_type_id' => '-1', 'is_delete' => ''];
                continue;
            }
            if (isset($used[$row['option_type_id']])) {
                $errors->addError('values', Mage::helper('catalog')->__('Value at index %s has the same ID as an earlier value', $index));
                continue;
            }
            $used[$row['option_type_id']] = true;
            $value = $current[$row['option_type_id']] ?? null;
            if ($value === null) {
                $errors->addError('values', Mage::helper('catalog')->__('Value at index %s has an ID that is not a value of the option', $index));
                continue;
            }
            unset($current[$row['option_type_id']]);
            $data['values'][] = $fields + $this->toValueArray($value);
        }
        $errors->throwIfErrors();
        foreach ($current as $value) {
            $data['values'][] = $newValues === null
                ? $this->toValueArray($value)
                : ['option_type_id' => (int) $value->getId(), 'is_delete' => '1'];
        }
        return $data;
    }

    /**
     * Return the fields of $value that it holds, in the format of the admin product save.
     *
     * @return ProductOptionValueData
     */
    private function toValueArray(Mage_Catalog_Model_Product_Option_Value $value): array
    {
        $data = [];
        foreach (self::VALUE_FIELDS as $field) {
            if ($value->hasData($field)) {
                $data[$field] = $value->getData($field);
            }
        }
        return $data + ['option_type_id' => (int) $value->getId(), 'is_delete' => ''];
    }
}
