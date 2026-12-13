<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * Filter item model
 *
 * @package    Mage_Catalog
 */
class Mage_Catalog_Model_Layer_Filter_Item extends \Maho\DataObject
{
    /**
     * Get filter instance
     *
     * @return Mage_Catalog_Model_Layer_Filter_Abstract
     */
    public function getFilter(): object
    {
        $filter = $this->getData('filter');
        if (!is_object($filter)) {
            Mage::throwException(
                Mage::helper('catalog')->__('Filter must be an object. Please set correct filter.'),
            );
        }
        return $filter;
    }

    /**
     * Get filter item url
     *
     * For a multi-select filter this value is appended to the values already
     * selected in the facet rather than replacing them.
     */
    public function getUrl(): string
    {
        $filter = $this->getFilter();
        $query = [
            $filter->getRequestVar() => $this->_getAppliedValue(),
            Mage::getBlockSingleton('page/html_pager')->getPageVarName() => null, // exclude current page from urls
        ];
        return Mage::getUrl('*/*/*', ['_current' => true, '_use_rewrite' => true, '_query' => $query]);
    }

    /**
     * Get url for remove item from filter
     *
     * For a multi-select filter only this value is removed; the other selected
     * values in the facet are kept.
     */
    public function getRemoveUrl(): string
    {
        $filter = $this->getFilter();
        $query = [$filter->getRequestVar() => $this->_getRemovedValue()];
        $params = [];
        $params['_current']     = true;
        $params['_use_rewrite'] = true;
        $params['_query']       = $query;
        $params['_escape']      = true;
        return Mage::getUrl('*/*/*', $params);
    }

    /**
     * Request value that adds this item to the current selection.
     *
     * Single value for a normal filter; this value appended to the already
     * selected ones (comma-separated) for a multi-select filter.
     */
    protected function _getAppliedValue(): string
    {
        $filter = $this->getFilter();
        if (!$filter->isMultipleSelect()) {
            return (string) $this->getValue();
        }

        $values = $filter->getAppliedValues();
        $values[] = $this->getValue();

        return implode(',', array_unique(array_map(strval(...), $values)));
    }

    /**
     * Request value that removes this item from the current selection.
     *
     * Reset value for a normal filter; the remaining selected values for a
     * multi-select filter, or the reset value when this was the last one.
     */
    protected function _getRemovedValue(): int|string|null
    {
        $filter = $this->getFilter();
        if (!$filter->isMultipleSelect()) {
            return $filter->getResetValue();
        }

        $remaining = array_diff(
            array_map(strval(...), $filter->getAppliedValues()),
            [(string) $this->getValue()],
        );

        return $remaining === [] ? $filter->getResetValue() : implode(',', $remaining);
    }

    /**
     * Get url for "clear" link
     */
    public function getClearLinkUrl(): false|string
    {
        $clearLinkText = $this->getFilter()->getClearLinkText();
        if (!$clearLinkText) {
            return false;
        }

        $urlParams = [
            '_current' => true,
            '_use_rewrite' => true,
            '_query' => [$this->getFilter()->getRequestVar() => null],
            '_escape' => true,
        ];
        return Mage::getUrl('*/*/*', $urlParams);
    }

    /**
     * Get item filter name
     */
    public function getName(): ?string
    {
        return $this->getFilter()->getName();
    }

    /**
     * Get item value as string
     */
    public function getValueString(): ?string
    {
        $value = $this->getValue();
        if (is_array($value)) {
            return implode(',', $value);
        }
        return $value;
    }

    public function getCount(): ?int
    {
        $value = $this->getData('count');
        return $value === null ? null : (int) $value;
    }

    public function setCount(?int $value): static
    {
        return $this->setData('count', $value);
    }

    public function getIsSelected(): ?bool
    {
        $value = $this->getData('is_selected');
        return $value === null ? null : (bool) $value;
    }

    public function setIsSelected(?bool $value = true): static
    {
        return $this->setData('is_selected', $value);
    }

    public function setFilter(?\Maho\DataObject $value): static
    {
        return $this->setData('filter', $value);
    }

    public function getLabel(): ?string
    {
        $value = $this->getData('label');
        return $value === null ? null : (string) $value;
    }

    public function setLabel(?string $value): static
    {
        return $this->setData('label', $value);
    }

    /**
     * @return list<string>|string|null
     */
    public function getValue(): array|string|null
    {
        return $this->getData('value');
    }

    /**
     * @param list<string>|string|null $value
     */
    public function setValue(array|string|null $value): static
    {
        return $this->setData('value', $value);
    }

}
