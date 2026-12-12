<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

/**
 * Filter data collector
 *
 * Model for multi-filtering all data which set to models
 * Example:
 * <code>
 * $filter = Mage::getModel('core/input_filter');
 * $filter->setFilters([
 *      'list_values' => [
 *          'children_filters' => [ //filters will applied to all children
 *              'striptags',  // Simple string filter using core helper
 *              function($value) { return strtoupper($value); }  // Callable filter
 *          ]
 *      ],
 *      'list_values_with_name' => [
 *          'children_filters' => [
 *              'item1' => [
 *                  function($value) { return strtoupper($value); }
 *              ],
 *              'item2' => [
 *                  ['model' => 'core/input_filter_maliciousCode']
 *              ],
 *              'item3' => [
 *                  [
 *                      'helper' => 'core',
 *                      'method' => 'stripTags',
 *                      'args' => ['<p> <div>', true]]
 *              ]
 *          ]
 *      ]
 *  ]);
 *  $filter->addFilter('name2', function($value) { return preg_replace('/[^a-zA-Z0-9]/', '', $value); });
 *  $filter->addFilter('name1', 'striptags');
 *  $filter->addFilter('name1', 'email');
 *  $filter->addFilters([
 *      'list_values_with_name' => [
 *          'children_filters' => [
 *              'deep_list' => [
 *                  'children_filters' => [
 *                      'sub1' => [
 *                          function($value) { return strtolower($value); }
 *                      ],
 *                      'sub2' => ['int']
 *                  ]
 *              ]
 *          ]
 *      ]
 *  ]);
 *  $filter->filter([
 *      'name1' => 'some <b>string</b>',
 *      'name2' => '888 555',
 *      'list_values' => [
 *          'some <b>string2</b>',
 *          'some <p>string3</p>',
 *      ],
 *      'list_values_with_name' => [
 *          'item1' => 'some <b onclick="alert(\'2\')">string4</b>',
 *         'item2' => 'some <b onclick="alert(\'1\')">string5</b>',
 *          'item3' => 'some <p>string5</p> <b>bold</b> <div>div</div>',
 *          'deep_list' => [
 *              'sub1' => 'toLowString',
 *              'sub2' => '5 TO INT',
 *          ]
 *      ]
 *  ]);
 * </code>
 * @see Mage_Core_Model_Input_FilterTest See this class for manual
 *
 * PHPStan cannot declare a recursive alias, so the tree under children_filters is mixed.
 *
 * @phpstan-type InputFilterArray array{helper: string, method?: string, args?: list<mixed>}|array{filter: string}
 * @phpstan-type InputFilter callable|string|InputFilterArray
 * @phpstan-type InputFilterChain array<int|string, InputFilter|array<int|string, mixed>>
 */
class Mage_Core_Model_Input_Filter
{
    /**
     * Filters data collectors
     *
     * @var array<string, InputFilterChain>
     */
    protected array $_filters = [];

    /**
     * @param InputFilter $filter
     */
    public function addFilter(string $name, callable|string|array $filter, string $placement = 'append'): static
    {
        if ($placement == 'prepend') {
            $this->_filters[$name] ??= [];
            array_unshift($this->_filters[$name], $filter);
        } else {
            $this->_filters[$name][] = $filter;
        }
        return $this;
    }

    /**
     * Add a filter to the end of the chain
     *
     * @param callable|InputFilterArray $filter
     */
    public function appendFilter(string $name, callable|array $filter): static
    {
        return $this->addFilter($name, $filter, 'append');
    }

    /**
     * Add a filter to the start of the chain
     *
     * @param callable|InputFilterArray $filter
     */
    public function prependFilter(string $name, callable|array $filter): static
    {
        return $this->addFilter($name, $filter, 'prepend');
    }

    /**
     * Filters data must be has view as
     *      [
     *          'key1' => $filters,
     *          'key2' => [ ... ], //array filters data
     *          'key2' => $filters
     *      ]
     *
     * @param array<string, InputFilterChain> $filters
     */
    public function addFilters(array $filters): static
    {
        $this->_filters = array_merge_recursive($this->_filters, $filters);
        return $this;
    }

    /**
     * @param array<string, InputFilterChain> $filters
     */
    public function setFilters(array $filters): static
    {
        $this->_filters = $filters;
        return $this;
    }

    /**
     * @param string|null $name     Get filter for selected name
     * @return ($name is null ? array<string, InputFilterChain> : InputFilterChain|null)
     */
    public function getFilters(?string $name = null): ?array
    {
        if ($name === null) {
            return $this->_filters;
        }
        return $this->_filters[$name] ?? null;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>    Return filtered data
     */
    public function filter(array $data): array
    {
        return $this->_filter($data);
    }

    /**
     * Recursive filtering
     *
     * @template TKey of array-key
     * @param array<int|string, mixed> $data
     * @param array<int|string, InputFilterChain|InputFilter>|null $filters
     * @phpstan-param array<TKey, mixed> $data
     * @param-out array<int|string, InputFilterChain|InputFilter> $filters
     * @return array<int|string, mixed>
     * @phpstan-return array<TKey, mixed>
     * @throws Exception    Exception when filter is not found or not instance of defined instances
     */
    protected function _filter(array $data, ?array &$filters = null, bool $isFilterListSimple = false): array
    {
        if ($filters === null) {
            $filters = &$this->_filters;
        }
        foreach ($data as $key => $value) {
            if (!$isFilterListSimple && !empty($filters[$key])) {
                $itemFilters = $filters[$key];
            } elseif ($isFilterListSimple && !empty($filters)) {
                $itemFilters = $filters;
            } else {
                continue;
            }

            if (!$isFilterListSimple && is_array($value) && isset($filters[$key]['children_filters'])) {
                $isChildrenFilterListSimple = is_numeric(implode('', array_keys($filters[$key]['children_filters'])));
                $value = $this->_filter($value, $filters[$key]['children_filters'], $isChildrenFilterListSimple);
            } else {
                foreach ($itemFilters as $filterData) {
                    if (is_callable($filterData)) {
                        $value = $filterData($value);
                    } elseif (is_string($filterData)) {
                        // Simple string filter using core helper
                        $value = Mage::helper('core')->filter($value, $filterData);
                    } elseif (is_array($filterData)) {
                        if (isset($filterData['helper'])) {
                            $value = $this->_applyFiltrationWithHelper($value, Mage::helper($filterData['helper']), $filterData);
                        } elseif (isset($filterData['filter'])) {
                            $value = Mage::helper('core')->filter($value, (string) $filterData['filter']);
                        }
                    }
                }
            }
            $data[$key] = $value;
        }
        return $data;
    }

    /**
     * Call specified helper method for $value filtration
     *
     * @param array<int|string, mixed> $filterData
     */
    protected function _applyFiltrationWithHelper(mixed $value, Mage_Core_Helper_Abstract $helper, array $filterData): mixed
    {
        if (!isset($filterData['method']) || empty($filterData['method'])) {
            throw new Exception('Helper filtration method is not set');
        }
        if (!isset($filterData['args']) || empty($filterData['args'])) {
            $filterData['args'] = [];
        }
        $filterData['args'] = [-100 => $value] + $filterData['args'];
        // apply filter
        $value = call_user_func_array([$helper, $filterData['method']], $filterData['args']);
        return $value;
    }

    /**
     * Try to create Maho helper for filtration based on $filterData. Return false on failure
     *
     * @param array{helper?: string|Mage_Core_Helper_Abstract} $filterData
     * @throws Exception
     */
    protected function _getFiltrationHelper(array $filterData): Mage_Core_Helper_Abstract|false
    {
        $helper = false;
        if (isset($filterData['helper'])) {
            $helper = $filterData['helper'];
            if (is_string($helper)) {
                $helper = Mage::helper($helper);
            }
            if (!($helper instanceof Mage_Core_Helper_Abstract)) {
                throw new Exception("Filter '{$filterData['helper']}' not found");
            }
        }
        return $helper;
    }

}
