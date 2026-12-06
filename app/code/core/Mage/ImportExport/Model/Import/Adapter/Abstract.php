<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_ImportExport
 */

/**
 * @phpstan-type SourceRow array<string, scalar|null>
 * @phpstan-type ArraySource array<int|string, array<int|string, scalar|null>>
 * @implements SeekableIterator<int, SourceRow>
 */
abstract class Mage_ImportExport_Model_Import_Adapter_Abstract implements SeekableIterator
{
    /**
     * Column names array.
     *
     * @var list<string>
     */
    protected array $_colNames = [];

    /**
     * Quantity of columns in first (column names) row.
     *
     * @var int
     */
    protected $_colQuantity;

    /**
     * Current row.
     *
     * @var list<scalar|null>|false|null
     */
    protected array|false|null $_currentRow = null;

    /**
     * Current row number.
     *
     * @var int|null
     */
    protected $_currentKey = null;

    /**
     * Source file path.
     *
     * @var string
     */
    protected $_source;

    /**
     * Adapter object constructor.
     *
     * @param string|ArraySource $source Source file path or array data
     * @throws Mage_Core_Exception
     */
    final public function __construct(string|array $source)
    {
        // Allow arrays for array adapter
        if (is_array($source)) {
            $this->_source = 'array(' . count($source) . ' rows)';
            $this->_handleArraySource($source);
        } else {
            if (!is_readable($source)) {
                Mage::throwException(Mage::helper('importexport')->__('%s file does not exists or is not readable', $source));
            }
            $this->_source = $source;
        }

        $this->_init();

        // validate column names consistency
        if ($this->_colNames !== []) {
            $this->_colQuantity = count($this->_colNames);

            if (count(array_unique($this->_colNames)) != $this->_colQuantity) {
                Mage::throwException(Mage::helper('importexport')->__('Column names have duplicates'));
            }
        } else {
            Mage::throwException(Mage::helper('importexport')->__('Column names is empty or is not an array'));
        }
    }

    public function __destruct()
    {
        $this->destruct();
    }

    /**
     * `__destruct()` calls this method. A subclass closes its file here.
     */
    public function destruct(): void {}

    /**
     * Method called as last step of object instance creation. Can be overridden in child classes.
     *
     * @return Mage_ImportExport_Model_Import_Adapter_Abstract
     */
    protected function _init()
    {
        return $this;
    }

    /**
     * Handle array source data. Override in array adapter.
     *
     * @param ArraySource $source Array source data
     */
    protected function _handleArraySource(array $source): static
    {
        // Default implementation does nothing - override in array adapter
        return $this;
    }

    /**
     * Return the current element.
     *
     * @return SourceRow
     */
    #[\ReturnTypeWillChange]
    #[\Override]
    public function current()
    {
        return array_combine(
            $this->_colNames,
            count($this->_currentRow) != $this->_colQuantity
                    ? array_pad($this->_currentRow, $this->_colQuantity, '')
                    : $this->_currentRow,
        );
    }

    /**
     * Column names getter.
     *
     * @return list<string>
     */
    public function getColNames(): array
    {
        return $this->_colNames;
    }

    /**
     * Return the key of the current element.
     *
     * @return int More than 0 integer on success, integer 0 on failure.
     */
    #[\ReturnTypeWillChange]
    #[\Override]
    public function key()
    {
        return $this->_currentKey;
    }

    /**
     * Seeks to a position.
     *
     * @param int $position The position to seek to.
     */
    #[\ReturnTypeWillChange]
    #[\Override]
    public function seek($position): void
    {
        Mage::throwException(Mage::helper('importexport')->__('Not implemented yet'));
    }

    /**
     * Checks if current position is valid.
     *
     * @return bool Returns true on success or false on failure.
     */
    #[\ReturnTypeWillChange]
    #[\Override]
    public function valid(): bool
    {
        return !empty($this->_currentRow);
    }

    /**
     * Check source file for validity.
     *
     * @return Mage_ImportExport_Model_Import_Adapter_Abstract
     */
    public function validateSource()
    {
        return $this;
    }

    /**
     * Get the source path
     *
     * @return string
     */
    public function getSource()
    {
        return $this->_source;
    }
}
