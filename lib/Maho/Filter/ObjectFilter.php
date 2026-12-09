<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2021-2022 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Filter;

class ObjectFilter
{
    /**
     * @var list<callable|object>
     */
    protected array $_filters = [];
    /**
     * @var array<string, list<callable|object>>
     */
    protected array $_columnFilters = [];

    /**
     * Add filter to apply to all values or specific column
     */
    public function addFilter(callable|object $filter, string $column = ''): self
    {
        if ('' === $column) {
            $this->_filters[] = $filter;
        } else {
            $this->_columnFilters[$column][] = $filter;
        }
        return $this;
    }

    /**
     * Filter \Maho\DataObject properties
     *
     * @param \Maho\DataObject|array<array-key, mixed> $object
     * @return \Maho\DataObject|array<array-key, mixed>
     */
    public function filter(\Maho\DataObject|array $object): \Maho\DataObject|array
    {
        if (is_array($object)) {
            // For arrays, just return the array as-is
            return $object;
        }

        $class = $object::class;
        $out = new $class();

        foreach ($object->getData() as $column => $value) {
            // Apply general filters
            foreach ($this->_filters as $filter) {
                if (is_callable($filter)) {
                    $value = $filter($value);
                } elseif (is_object($filter) && method_exists($filter, 'filter')) {
                    $value = $filter->filter($value);
                }
            }

            // Apply column-specific filters
            if (isset($this->_columnFilters[$column])) {
                foreach ($this->_columnFilters[$column] as $filter) {
                    if (is_callable($filter)) {
                        $value = $filter($value);
                    } elseif (is_object($filter) && method_exists($filter, 'filter')) {
                        $value = $filter->filter($value);
                    }
                }
            }

            $out->setData($column, $value);
        }

        return $out;
    }
}
