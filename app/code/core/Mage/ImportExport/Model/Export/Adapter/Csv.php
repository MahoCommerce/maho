<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_ImportExport
 */

declare(strict_types=1);

/**
 * @phpstan-import-type ExportRow from Mage_ImportExport_Model_Export_Adapter_Abstract
 */
class Mage_ImportExport_Model_Export_Adapter_Csv extends Mage_ImportExport_Model_Export_Adapter_Abstract
{
    /** config string for escaping export */
    public const string CONFIG_ESCAPING_FLAG = 'system/export_csv/escaping';

    /**
     * Field delimiter.
     */
    #[\Override]
    protected ?string $_delimiter = ',';

    /**
     * Field enclosure character.
     */
    #[\Override]
    protected ?string $_enclosure = '"';

    /**
     * Field escape character.
     */
    #[\Override]
    protected ?string $_escape = '\\';

    /**
     * Source file handler.
     *
     * @var resource|null
     */
    #[\Override]
    protected mixed $_fileHandler = null;

    /**
     * Close file handler
     */
    #[\Override]
    public function destruct(): void
    {
        if (is_resource($this->_fileHandler)) {
            fclose($this->_fileHandler);
        }
    }

    /**
     * Method called as last step of object instance creation. Can be overridden in child classes.
     */
    #[\Override]
    protected function _init(): static
    {
        $this->_fileHandler = fopen((string) $this->_destination, 'w');
        return $this;
    }

    /**
     * MIME-type for 'Content-Type' header.
     */
    #[\Override]
    public function getContentType(): string
    {
        return 'text/csv';
    }

    /**
     * Return file extension for downloading.
     */
    #[\Override]
    public function getFileExtension(): string
    {
        return 'csv';
    }

    /**
     * Write row data to source file.
     *
     * @param ExportRow $rowData
     * @throws Exception
     */
    #[\Override]
    public function writeRow(array $rowData): static
    {
        if ($this->_headerCols === null) {
            $this->setHeaderCols(array_keys($rowData));
        }

        /**
         * Security enhancement for CSV data processing by Excel-like applications.
         * @see https://bugzilla.mozilla.org/show_bug.cgi?id=1054702
         */
        $data = array_merge($this->_headerCols, array_intersect_key($rowData, $this->_headerCols));
        $data = Mage::helper('core')->getEscapedCSVData($data);

        fputcsv(
            $this->_fileHandler,
            $data,
            (string) $this->_delimiter,
            (string) $this->_enclosure,
            (string) $this->_escape,
        );

        $this->_rowsCount++;

        return $this;
    }
}
