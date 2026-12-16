<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * @phpstan-import-type FilterItemData from Mage_Catalog_Model_Layer_Filter_Abstract
 */
class Mage_Catalog_Model_Layer_Filter_Attribute extends Mage_Catalog_Model_Layer_Filter_Abstract
{
    public const int OPTIONS_ONLY_WITH_RESULTS = 1;

    /**
     * Resource instance
     */
    protected ?Mage_Catalog_Model_Resource_Layer_Filter_Attribute $_resource = null;

    /**
     * Option values that this filter applies. A numeric option value is an int, because the values come from the keys
     * of an array.
     *
     * @var list<int|string>
     */
    protected array $_appliedValues = [];

    /**
     * Construct attribute filter
     */
    public function __construct()
    {
        parent::__construct();
        $this->_requestVar = 'attribute';
    }

    /**
     * Retrieve resource instance
     */
    protected function _getResource(): Mage_Catalog_Model_Resource_Layer_Filter_Attribute
    {
        $this->_resource ??= Mage::getResourceModel('catalog/layer_filter_attribute');
        return $this->_resource;
    }

    /**
     * Get option text from frontend model by option id
     */
    protected function _getOptionText(int|string|null $optionId): bool|string
    {
        return $this->getAttributeModel()->getFrontend()->getOption($optionId);
    }

    #[\Override]
    public function apply(Mage_Core_Controller_Request_Http $request, ?Mage_Catalog_Block_Layer_Filter_Abstract $filterBlock): static
    {
        $this->_appliedValues = [];
        $filter = $request->getParam($this->_requestVar);

        if ($this->isMultipleSelect() || $this->isExcluding()) {
            return $this->_applyMultiple(is_array($filter) || $filter === null ? $filter : (string) $filter);
        }

        if (is_array($filter)) {
            return $this;
        }
        $text = $this->_getOptionText($filter);
        if (!is_string($text)) {
            return $this;
        }

        if ($filter !== null && $filter !== '' && strlen($text)) {
            $this->_appliedValues = [(string) $filter];
            $this->_getResource()->applyFilterToCollection($this, $filter);
            $this->getLayer()->getState()->addFilter($this->_createItem($text, $filter));
            $this->_items = [];
        }
        return $this;
    }

    /**
     * Accept only the exact option values that the filter links contain.
     */
    #[\Override]
    public function countRequestValues(Mage_Core_Controller_Request_Http $request): ?int
    {
        $filter = $request->getParam($this->_requestVar);
        if ($filter === null || $filter === '') {
            return 0;
        }

        if ($this->isMultipleSelect()) {
            $values = $this->_parseRequestValues(is_array($filter) ? $filter : (string) $filter);
            $rawValues = is_array($filter) ? array_values($filter) : explode(',', (string) $filter);
            if ($rawValues !== $values) {
                return null;
            }
        } else {
            $values = is_string($filter) ? [$filter] : [];
        }
        if ($values === []) {
            return null;
        }

        foreach ($values as $value) {
            $value = $this->_getCanonicalOptionValue($value);
            $text = $value === null ? false : $this->_getOptionText($value);
            if (!is_string($text) || $text === '') {
                return null;
            }
        }

        return count($values);
    }

    /**
     * Apply the values of a filter that takes several values or that excludes values.
     *
     * Every valid value gets its own removable state item. The facet stays renderable, so the shopper can add another
     * value. The Filter Logic of the attribute decides which products the values keep.
     *
     * @param array<int|string, mixed>|string|null $filter the request value, as _parseRequestValues() reads it
     */
    protected function _applyMultiple(array|string|null $filter): static
    {
        $applied = [];
        foreach ($this->_parseRequestValues($filter) as $value) {
            $value = $this->_getCanonicalOptionValue($value);
            if ($value === null) {
                continue;
            }
            $text = $this->_getOptionText($value);
            if (is_string($text) && strlen($text)) {
                $applied[$value] = $text;
            }
        }

        if (empty($applied)) {
            return $this;
        }

        $this->_appliedValues = array_keys($applied);
        $this->_getResource()->applyValuesToCollection(
            $this->getLayer()->getProductCollection(),
            $this->getAttributeModel(),
            $this->_appliedValues,
        );
        foreach ($applied as $value => $text) {
            $this->getLayer()->getState()->addFilter($this->_createItem($text, $value));
        }

        return $this;
    }

    /**
     * Normalize the request value of a multi-select filter to a list of values.
     *
     * Accepts both the repeated-parameter form (?code[]=a&code[]=b, parsed by
     * PHP into an array) and the comma-separated form (?code=a,b). Values are
     * trimmed, empties dropped and duplicates removed.
     *
     * @param array<int|string, mixed>|string|null $filter the request value of the filter
     * @return list<string> the requested values
     */
    protected function _parseRequestValues(array|string|null $filter): array
    {
        if (is_array($filter)) {
            $values = $filter;
        } elseif (is_string($filter) && strlen($filter)) {
            $values = explode(',', $filter);
        } else {
            return [];
        }

        // Request params can nest (?code[][]=1), so drop non-scalars before trimming.
        $values = array_map(trim(...), array_map(strval(...), array_filter($values, is_scalar(...))));

        return array_values(array_unique(array_filter($values, fn(string $value): bool => $value !== '')));
    }

    /**
     * Resolve a requested value to the option value it denotes.
     *
     * Matching is strict, so only the exact values this filter puts in its own
     * URLs are accepted. Other spellings of the same id ('04', '4.0') would each
     * survive as a distinct applied value, duplicating state chips and leaving
     * the option unmatchable against the applied ones.
     *
     * @return string|null canonical option value, or null when unknown
     */
    protected function _getCanonicalOptionValue(string $value): ?string
    {
        foreach ($this->getAttributeModel()->getFrontend()->getSelectOptions() as $option) {
            if (!isset($option['value']) || is_array($option['value'])) {
                continue;
            }
            if ((string) $option['value'] === $value) {
                return (string) $option['value'];
            }
        }

        return null;
    }

    /**
     * Whether this attribute allows selecting several values at once.
     */
    #[\Override]
    public function isMultipleSelect(): bool
    {
        return (bool) $this->getAttributeModel()->getIsFilterableMultiple();
    }

    #[\Override]
    public function getOperation(): string
    {
        $operation = $this->getAttributeModel()->getFilterOperation();
        return $operation === 'and' || $operation === 'not' ? $operation : 'or';
    }

    /**
     * Order of the values of this filter: "position", "name" or "count".
     */
    public function getSortMethod(): string
    {
        $sort = $this->getAttributeModel()->getFilterSort();
        return $sort === 'name' || $sort === 'count' ? $sort : 'position';
    }

    /**
     * Option values that this filter applies.
     *
     * @return list<int|string> the option values. A numeric option value is an int.
     */
    #[\Override]
    public function getAppliedValues(): array
    {
        return $this->_appliedValues;
    }

    /**
     * Check whether specified attribute can be used in LN
     */
    protected function _getIsFilterableAttribute(Mage_Catalog_Model_Resource_Eav_Attribute $attribute): ?int
    {
        return $attribute->getIsFilterable();
    }

    /**
     * Get data array for building attribute filter items
     *
     * @return list<FilterItemData>
     */
    #[\Override]
    protected function _getItemsData(): array
    {
        $attribute = $this->getAttributeModel();
        $this->_requestVar = $attribute->getAttributeCode();

        $onlyWithResults = $this->_getIsFilterableAttribute($attribute) == self::OPTIONS_ONLY_WITH_RESULTS;

        $key = $this->getLayer()->getStateKey() . '_' . $this->_requestVar
            . '_' . (int) $onlyWithResults . '_' . $this->getOperation() . '_' . $this->getSortMethod();
        $data = $this->getLayer()->getAggregator()->getCacheData($key);

        if ($data === null) {
            $optionsCount = $this->_getResource()->getCount($this);
            // Values already selected are shown as removable state chips, so drop
            // them from the option list; the rest stay available to be added.
            $appliedValues = array_map(strval(...), $this->getAppliedValues());
            $data = [];
            foreach ($attribute->getFrontend()->getSelectOptions() as $option) {
                if (is_array($option['value'])) {
                    continue;
                }
                $value = (string) $option['value'];
                $count = (int) ($optionsCount[$value] ?? 0);
                if ($value === '' || in_array($value, $appliedValues, true) || ($onlyWithResults && $count === 0)) {
                    continue;
                }
                $data[] = ['label' => (string) $option['label'], 'value' => $value, 'count' => $count];
            }
            $data = $this->_sortItems($data);

            $tags = [
                Mage_Eav_Model_Entity_Attribute::CACHE_TAG . ':' . $attribute->getId(),
            ];

            $tags = $this->getLayer()->getStateTags($tags);
            $this->getLayer()->getAggregator()->saveCacheData($data, $key, $tags);
        }
        return $data;
    }

    /**
     * Sort the items with the Filter Values Order of the attribute. "position" keeps the order of the options.
     *
     * @param list<FilterItemData> $data
     * @return list<FilterItemData>
     */
    protected function _sortItems(array $data): array
    {
        $sort = $this->getSortMethod();
        if ($sort === 'count') {
            usort($data, static fn(array $a, array $b): int => $b['count'] <=> $a['count']);
        } elseif ($sort === 'name') {
            // Numeric collation puts "Size 9" before "Size 10"
            $collator = new \Collator(Mage::app()->getLocale()->getLocaleCode());
            $collator->setAttribute(\Collator::NUMERIC_COLLATION, \Collator::ON);
            usort($data, static fn(array $a, array $b): int => (int) $collator->compare($a['label'], $b['label']));
        }

        return $data;
    }
}
