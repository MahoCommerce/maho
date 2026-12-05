<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_ImportExport
 */

/**
 * @phpstan-import-type ExportRow from Mage_ImportExport_Model_Export_Adapter_Abstract
 */
class Mage_ImportExport_Model_Export_Adapter_Csv extends Mage_ImportExport_Model_Export_Adapter_Abstract
{
    /** config string for escaping export */
    public const string CONFIG_ESCAPING_FLAG = 'system/export_csv/escaping';

    /**
     * Field delimiter.
     *
     * @var string
     */
    #[\Override]
    protected $_delimiter = ',';

    /**
     * Field enclosure character.
     *
     * @var string
     */
    #[\Override]
    protected $_enclosure = '"';

    /**
     * Field escape character.
     *
     * @var string
     */
    #[\Override]
    protected $_escape = '\\';

    /**
     * Source file handler.
     *
     * @var resource
     */
    #[\Override]
    protected $_fileHandler;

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
     *
     * @return Mage_ImportExport_Model_Export_Adapter_Abstract
     */
    #[\Override]
    protected function _init()
    {
        $this->_fileHandler = fopen($this->_destination, 'w');
        return $this;
    }

    /**
     * MIME-type for 'Content-Type' header.
     *
     * @return string
     */
    #[\Override]
    public function getContentType()
    {
        return 'text/csv';
    }

    /**
     * Return file extension for downloading.
     *
     * @return string
     */
    #[\Override]
    public function getFileExtension()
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
            $this->_delimiter,
            $this->_enclosure,
            $this->_escape,
        );

        $this->_rowsCount++;

        return $this;
    }
}
