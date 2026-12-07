<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * Catalog product option model
 *
 * An option row and a value row come from the admin product form, the custom option service, the SOAP API or the
 * data of a loaded option. Only an option row of the select group holds values.
 *
 * One value of a select option: its columns, its title and its price, by column name.
 * - option_type_id: the value ID, empty for a new value
 * - is_delete: '1' when the save deletes the value
 * - scope: the fields that use the value of the default scope, by field name (admin form only)
 * @phpstan-type OptionValueRow array{scope?: array<string, string>, ...<string, string|int|float|bool|null>}
 * One custom option: its columns, its title and its price, by column name.
 * - option_id: the option ID, empty for a new option
 * - is_delete: '1' when the save deletes the option
 * - previous_type: the type of the option before the change, which tells the save which value rows to delete
 * - scope: the fields that use the value of the default scope, by field name (admin form only)
 * - values: the value rows of a select option
 * @phpstan-type OptionRow array{scope?: array<string, string>, values?: array<array-key, OptionValueRow>, ...<string, string|int|float|bool|null>}
 *
 * @method Mage_Catalog_Model_Resource_Product_Option _getResource()
 * @method Mage_Catalog_Model_Resource_Product_Option getResource()
 * @method Mage_Catalog_Model_Resource_Product_Option_Collection getCollection()
 *
 * @package    Mage_Catalog
 */
class Mage_Catalog_Model_Product_Option extends Mage_Core_Model_Abstract
{
    public const string OPTION_GROUP_TEXT   = 'text';

    public const string OPTION_GROUP_FILE   = 'file';

    public const string OPTION_GROUP_SELECT = 'select';

    public const string OPTION_GROUP_DATE   = 'date';

    public const string OPTION_TYPE_FIELD     = 'field';

    public const string OPTION_TYPE_AREA      = 'area';

    /**
     * Option group file
     */
    public const string OPTION_TYPE_FILE      = 'file';

    public const string OPTION_TYPE_DROP_DOWN = 'drop_down';

    public const string OPTION_TYPE_RADIO     = 'radio';

    public const string OPTION_TYPE_CHECKBOX  = 'checkbox';

    public const string OPTION_TYPE_MULTIPLE  = 'multiple';

    public const string OPTION_TYPE_DATE      = 'date';

    public const string OPTION_TYPE_DATE_TIME = 'date_time';

    public const string OPTION_TYPE_TIME      = 'time';

    /**
     * Product instance
     */
    protected ?Mage_Catalog_Model_Product $_product = null;

    /**
     * The option rows of the product save, as the admin form or the API sends them
     *
     * @var list<OptionRow>
     */
    protected array $_options = [];

    /**
     * Value instance
     */
    protected ?Mage_Catalog_Model_Product_Option_Value $_valueInstance = null;

    /**
     * The values of the option, by value ID
     *
     * @var array<int, Mage_Catalog_Model_Product_Option_Value>
     */
    protected array $_values = [];

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalog/product_option');
    }

    /**
     * Check if value is required
     */
    public function getIsRequired(): int
    {
        return (int) $this->getIsRequire();
    }

    /**
     * Set value required
     */
    public function setIsRequired(int $value): self
    {
        $this->setIsRequire((bool) $value);
        return $this;
    }

    /**
     * Add value of option to values array
     *
     * @return $this
     */
    public function addValue(Mage_Catalog_Model_Product_Option_Value $value): static
    {
        $this->_values[(int) $value->getId()] = $value;
        return $this;
    }

    /**
     * Get value by given id
     *
     * @return Mage_Catalog_Model_Product_Option_Value
     */
    public function getValueById(int|string $valueId): ?Mage_Catalog_Model_Product_Option_Value
    {
        return $this->_values[$valueId] ?? null;
    }

    /**
     * Get values
     *
     * @return Mage_Catalog_Model_Product_Option_Value[]
     */
    public function getValues(): array
    {
        return $this->_values;
    }

    /**
     * Retrieve value instance
     */
    public function getValueInstance(): Mage_Catalog_Model_Product_Option_Value
    {
        if (!$this->_valueInstance) {
            $this->_valueInstance = Mage::getSingleton('catalog/product_option_value');
        }
        return $this->_valueInstance;
    }

    /**
     * Add option for save it
     *
     * @param OptionRow $option
     */
    public function addOption(array $option): static
    {
        $this->_options[] = $option;
        return $this;
    }

    /**
     * Get all options
     *
     * @return list<OptionRow>
     */
    public function getOptions(): array
    {
        return $this->_options;
    }

    /**
     * Set options for array
     *
     * @param list<OptionRow> $options
     */
    public function setOptions(array $options): static
    {
        $this->_options = $options;
        return $this;
    }

    /**
     * Set options to empty array
     *
     * @return $this
     */
    public function unsetOptions(): static
    {
        $this->_options = [];
        return $this;
    }

    /**
     * Retrieve product instance
     *
     * @return Mage_Catalog_Model_Product
     */
    public function getProduct(): ?Mage_Catalog_Model_Product
    {
        return $this->_product;
    }

    /**
     * Set product instance
     *
     * @return $this
     */
    public function setProduct(?Mage_Catalog_Model_Product $product = null): static
    {
        $this->_product = $product;
        return $this;
    }

    /**
     * Get group name of option by given option type
     *
     * @param string $type
     */
    public function getGroupByType(?string $type = null): string
    {
        $type ??= $this->getType();
        $optionGroupsToTypes = [
            self::OPTION_TYPE_FIELD => self::OPTION_GROUP_TEXT,
            self::OPTION_TYPE_AREA => self::OPTION_GROUP_TEXT,
            self::OPTION_TYPE_FILE => self::OPTION_GROUP_FILE,
            self::OPTION_TYPE_DROP_DOWN => self::OPTION_GROUP_SELECT,
            self::OPTION_TYPE_RADIO => self::OPTION_GROUP_SELECT,
            self::OPTION_TYPE_CHECKBOX => self::OPTION_GROUP_SELECT,
            self::OPTION_TYPE_MULTIPLE => self::OPTION_GROUP_SELECT,
            self::OPTION_TYPE_DATE => self::OPTION_GROUP_DATE,
            self::OPTION_TYPE_DATE_TIME => self::OPTION_GROUP_DATE,
            self::OPTION_TYPE_TIME => self::OPTION_GROUP_DATE,
        ];

        return $optionGroupsToTypes[$type] ?? '';
    }

    /**
     * Group model factory
     *
     * @param string|array<mixed> $type Option type
     */
    public function groupFactory(array|bool|int|string|null $type): Mage_Catalog_Model_Product_Option_Type_Default
    {
        $group = $this->getGroupByType($type);
        if (!empty($group)) {
            $model = Mage::getModel('catalog/product_option_type_' . $group);
            assert($model instanceof \Mage_Catalog_Model_Product_Option_Type_Default);
            return $model;
        }
        Mage::throwException(Mage::helper('catalog')->__('Wrong option type to get group instance.'));
    }

    /**
     * Save options.
     *
     * @return $this
     */
    public function saveOptions(): static
    {
        // This model is a singleton, so a list that stays would go into the next product save of the process
        $options = $this->getOptions();
        $this->unsetOptions();
        if ($options === []) {
            return $this;
        }
        // An ID that is not an option of this product makes a new option, so a save never changes another product
        $ownOptionIds = array_map(intval(...), $this->getCollection()->addProductToFilter($this->getProduct())->getAllIds());
        foreach ($options as $option) {
            $this->setData($option)
                ->setData('product_id', $this->getProduct()->getId())
                ->setData('store_id', $this->getProduct()->getStoreId());

            $optionId = (int) $this->getData('option_id');
            if (in_array($optionId, $ownOptionIds, true)) {
                $this->setId($optionId);
            } else {
                $this->unsetData('option_id');
            }
            $isEdit = (bool) $this->getId() ? true : false;

            if ($this->getData('is_delete') == '1') {
                if ($isEdit) {
                    $this->getValueInstance()->deleteValue($this->getId());
                    $this->deletePrices($this->getId());
                    $this->deleteTitles($this->getId());
                    $this->delete();
                }
            } else {
                if ($this->getData('previous_type') != '') {
                    $previousType = $this->getData('previous_type');

                    /**
                     * if previous option has different group from one is came now
                     * need to remove all data of previous group
                     */
                    if ($this->getGroupByType($previousType) != $this->getGroupByType($this->getData('type'))) {
                        switch ($this->getGroupByType($previousType)) {
                            case self::OPTION_GROUP_SELECT:
                                $this->unsetData('values');
                                if ($isEdit) {
                                    $this->getValueInstance()->deleteValue($this->getId());
                                }
                                break;
                            case self::OPTION_GROUP_FILE:
                                $this->setData('file_extension', '');
                                $this->setData('image_size_x', '0');
                                $this->setData('image_size_y', '0');
                                break;
                            case self::OPTION_GROUP_TEXT:
                                $this->setData('max_characters', '0');
                                break;
                            case self::OPTION_GROUP_DATE:
                                break;
                        }
                        if ($this->getGroupByType($this->getData('type')) == self::OPTION_GROUP_SELECT) {
                            $this->setData('sku', '');
                            $this->unsetData('price');
                            $this->unsetData('price_type');
                            if ($isEdit) {
                                $this->deletePrices($this->getId());
                            }
                        }
                    }
                }

                // Validate file extensions before saving
                if ($this->getData('type') === self::OPTION_TYPE_FILE && $this->getData('file_extension')) {
                    $this->validateFileExtensions($this->getData('file_extension'));
                }

                $this->save();
            }
        }//eof foreach()
        return $this;
    }

    /**
     * @throws Mage_Core_Exception
     */
    #[\Override]
    protected function _beforeSave(): static
    {
        parent::_beforeSave();
        $this->validateData();

        // Validate file extensions for file type options
        if ($this->getType() === self::OPTION_TYPE_FILE && $this->getFileExtension()) {
            $this->validateFileExtensions($this->getFileExtension());
        }

        return $this;
    }

    /**
     * Check the title, the type and, for a select type, the values. A title that uses the default value of the
     * store view is not checked.
     *
     * @throws Mage_Core_Exception_Input
     */
    protected function validateData(): void
    {
        $helper = Mage::helper('catalog');
        $errors = new Mage_Core_Exception_Input();
        if (!$this->getData('scope', 'title') && trim((string) $this->getTitle()) === '') {
            $errors->addError('title', $helper->__('Title is required'));
        }
        if ((string) $this->getType() === '') {
            $errors->addError('type', $helper->__('Type is required'));
        } elseif ($this->getGroupByType() === '') {
            $errors->addError('type', $helper->__('Invalid option type: %s', $this->getType()));
        } elseif ($this->getGroupByType() === self::OPTION_GROUP_SELECT && is_array($this->getData('values'))) {
            $values = array_filter($this->getData('values'), fn(mixed $value): bool => is_array($value) && empty($value['is_delete']));
            if ($values === []) {
                $errors->addError('values', $helper->__('Select-type options require at least one value'));
            }
            foreach ($values as $index => $value) {
                if (empty($value['scope']['title']) && trim((string) ($value['title'] ?? '')) === '') {
                    $errors->addError('values', $helper->__('Value at index %s must have a title', $index));
                }
            }
        }
        $errors->throwIfErrors();
    }

    /**
     * Validate file extensions against forbidden list
     * @throws Mage_Core_Exception
     */
    protected function validateFileExtensions(string $extensions): self
    {
        $result = Mage::helper('catalog')->validateFileExtensionsAgainstForbiddenList($extensions);

        if (!empty($result['forbidden'])) {
            throw new Mage_Core_Exception(
                Mage::helper('catalog')->__(
                    'The following file extensions are not allowed for security reasons: %s',
                    implode(', ', $result['forbidden']),
                ),
            );
        }

        return $this;
    }

    /**
     * After save
     *
     * @return $this
     */
    #[\Override]
    protected function _afterSave(): static
    {
        $this->getValueInstance()->unsetValues();
        if (is_array($this->getData('values'))) {
            foreach ($this->getData('values') as $value) {
                $this->getValueInstance()->addValue($value);
            }

            $this->getValueInstance()->setOption($this)
                ->saveValues();
        } elseif ($this->getGroupByType($this->getType()) == self::OPTION_GROUP_SELECT) {
            Mage::throwException(Mage::helper('catalog')->__('Select type options required values rows.'));
        }

        return parent::_afterSave();
    }

    /**
     * Return price. If $flag is true and price is percent
     *  return converted percent to price
     *
     * @return float
     */
    public function getPrice(bool $flag = false): ?float
    {
        $price = Mage::helper('catalog')->deriveOptionPrice($this, $this->getPriceStoreId() ?? $this->getStoreId());
        if ($flag && $this->getPriceType() == 'percent') {
            $basePrice = $this->getProduct()->getFinalPrice();
            return $basePrice * ($price / 100);
        }
        return $price;
    }

    /**
     * Delete prices of option
     *
     * @param int|string $optionId
     * @return $this
     */
    public function deletePrices(int|string|null $optionId): static
    {
        $this->getResource()->deletePrices($optionId);
        return $this;
    }

    /**
     * Delete titles of option
     *
     * @param int|string $optionId
     * @return $this
     */
    public function deleteTitles(int|string|null $optionId): static
    {
        $this->getResource()->deleteTitles($optionId);
        return $this;
    }

    /**
     * get Product Option Collection
     */
    public function getProductOptionCollection(Mage_Catalog_Model_Product $product): Mage_Catalog_Model_Resource_Product_Option_Collection
    {
        $storeId = $product->getPriceStoreId();
        $collection = $this->getCollection()
            ->addFieldToFilter('product_id', $product->getId())
            ->addTitleToResult($storeId)
            ->addPriceToResult($storeId)
            ->setOrder('sort_order', 'asc')
            ->setOrder('title', 'asc');

        if ($this->getAddRequiredFilter()) {
            $collection->addRequiredFilter($this->getAddRequiredFilterValue());
        }

        $collection->addValuesToResult($storeId);
        return $collection;
    }

    /**
     * Get collection of values for current option
     */
    public function getValuesCollection(): Mage_Catalog_Model_Resource_Product_Option_Value_Collection
    {
        return $this->getValueInstance()
            ->getValuesCollection($this);
    }

    /**
     * Get collection of values by given option ids
     *
     * @param list<int> $optionIds
     */
    public function getOptionValuesByOptionId(array $optionIds, ?int $storeId): Mage_Catalog_Model_Resource_Product_Option_Value_Collection
    {
        return Mage::getModel('catalog/product_option_value')
            ->getValuesByOption($optionIds, $this->getOptionId(), $storeId);
    }

    /**
     * Prepare array of options for duplicate
     *
     * @return OptionRow
     */
    public function prepareOptionForDuplicate(): array
    {
        $this->setProductId(null);
        $this->setOptionId(null);
        $newOption = $this->__toArray();
        $values = $this->getValues();
        if ($values) {
            $newValuesArray = [];
            foreach ($values as $value) {
                $newValuesArray[] = $value->prepareValueForDuplicate();
            }
            $newOption['values'] = $newValuesArray;
        }

        return $newOption;
    }

    /**
     * Duplicate options for product
     *
     * @param int $oldProductId
     * @param int $newProductId
     * @return $this
     */
    public function duplicate(int|string|null $oldProductId, int|string|null $newProductId): static
    {
        $this->getResource()->duplicate($this, $oldProductId, $newProductId);

        return $this;
    }

    /**
     * Retrieve option searchable data
     *
     * @return list<string>
     */
    public function getSearchableData(int $productId, ?int $storeId): array
    {
        return $this->_getResource()->getSearchableData($productId, $storeId);
    }

    /**
     * Clearing object's data
     *
     * @return $this
     */
    #[\Override]
    protected function _clearData(): static
    {
        $this->_data = [];
        $this->_values = [];
        return $this;
    }

    /**
     * Clearing cyclic references
     *
     * @return $this
     */
    #[\Override]
    protected function _clearReferences(): static
    {
        if (!empty($this->_values)) {
            foreach ($this->_values as $value) {
                $value->unsetOption();
            }
        }
        return $this;
    }

    /**
     * Check whether custom option could have multiple values
     */
    public function isMultipleType(): bool
    {
        return match ($this->getType()) {
            self::OPTION_TYPE_MULTIPLE, self::OPTION_TYPE_CHECKBOX => true,
            default => false,
        };
    }

    public function getAddRequiredFilter(): ?bool
    {
        $value = $this->getData('add_required_filter');
        return $value === null ? null : (bool) $value;
    }

    public function getAddRequiredFilterValue(): ?bool
    {
        $value = $this->getData('add_required_filter_value');
        return $value === null ? null : (bool) $value;
    }

    public function getFileExtension(): ?string
    {
        $value = $this->getData('file_extension');
        return $value === null ? null : (string) $value;
    }

    public function setFileExtension(?string $value): static
    {
        return $this->setData('file_extension', $value);
    }

    public function getImageSizeX(): ?int
    {
        $value = $this->getData('image_size_x');
        return $value === null ? null : (int) $value;
    }

    public function setImageSizeX(?int $value): static
    {
        return $this->setData('image_size_x', $value);
    }

    public function getImageSizeY(): ?int
    {
        $value = $this->getData('image_size_y');
        return $value === null ? null : (int) $value;
    }

    public function setImageSizeY(?int $value): static
    {
        return $this->setData('image_size_y', $value);
    }

    public function getIsRequire(): ?bool
    {
        $value = $this->getData('is_require');
        return $value === null ? null : (bool) $value;
    }

    public function setIsRequire(?bool $value = true): static
    {
        return $this->setData('is_require', $value);
    }

    public function getMaxCharacters(): ?int
    {
        $value = $this->getData('max_characters');
        return $value === null ? null : (int) $value;
    }

    public function setMaxCharacters(?int $value): static
    {
        return $this->setData('max_characters', $value);
    }

    public function getOptionId(): ?int
    {
        $value = $this->getData('option_id');
        return $value === null ? null : (int) $value;
    }

    public function setOptionId(?int $value): static
    {
        return $this->setData('option_id', $value);
    }

    public function getPriceType(): ?string
    {
        $value = $this->getData('price_type');
        return $value === null ? null : (string) $value;
    }

    public function getProductId(): int|string|null
    {
        return $this->getData('product_id');
    }

    public function setProductId(int|string|null $value): static
    {
        return $this->setData('product_id', $value);
    }

    public function getSku(): ?string
    {
        $value = $this->getData('sku');
        return $value === null ? null : (string) $value;
    }

    public function setSku(?string $value): static
    {
        return $this->setData('sku', $value);
    }

    public function getSortOrder(): ?int
    {
        $value = $this->getData('sort_order');
        return $value === null ? null : (int) $value;
    }

    public function setSortOrder(?int $value): static
    {
        return $this->setData('sort_order', $value);
    }

    public function getStoreId(): ?int
    {
        $value = $this->getData('store_id');
        return $value === null ? null : (int) $value;
    }

    public function getStorePrice(): ?float
    {
        $value = $this->getData('store_price');
        return $value === null ? null : (float) $value;
    }

    public function getStoreTitle(): ?string
    {
        $value = $this->getData('store_title');
        return $value === null ? null : (string) $value;
    }

    public function getTitle(): ?string
    {
        $value = $this->getData('title');
        return $value === null ? null : (string) $value;
    }

    public function getType(): ?string
    {
        $value = $this->getData('type');
        return $value === null ? null : (string) $value;
    }

    public function setType(?string $value): static
    {
        return $this->setData('type', $value);
    }

}
