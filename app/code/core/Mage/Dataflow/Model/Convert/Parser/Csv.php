<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Dataflow
 */

declare(strict_types=1);

class Mage_Dataflow_Model_Convert_Parser_Csv extends Mage_Dataflow_Model_Convert_Parser_Abstract
{
    /**
     * @var array<int, string|null>|null
     */
    protected ?array $_fields = null;

    /**
     * @var array<int, string>
     */
    protected array $_mapfields = [];

    /**
     * @throws Throwable
     */
    #[\Override]
    public function parse(): static
    {
        // fixed for multibyte characters
        setlocale(LC_ALL, Mage::app()->getLocale()->getLocaleCode() . '.UTF-8');

        $fDel = $this->getVar('delimiter', ',');
        $fEnc = $this->getVar('enclose', '"');
        if ($fDel == '\t') {
            $fDel = "\t";
        }

        $adapterName   = $this->getVar('adapter');
        $adapterMethod = $this->getVar('method', 'saveRow');

        if (!$adapterName || !$adapterMethod) {
            $message = Mage::helper('dataflow')->__('Please declare "adapter" and "method" nodes first.');
            $this->addException($message, Mage_Dataflow_Model_Convert_Exception::FATAL);
            return $this;
        }

        try {
            $adapter = Mage_Dataflow_Model_Batch::createAdapter($adapterName);
        } catch (Mage_Core_Exception $e) {
            $this->addException($e->getMessage(), Mage_Dataflow_Model_Convert_Exception::FATAL);
            return $this;
        }

        if (!method_exists($adapter, $adapterMethod)) {
            $message = Mage::helper('dataflow')
                ->__('Method "%s" not defined in adapter %s.', $adapterMethod, $adapterName);
            $message = Mage::helper('dataflow')->escapeHtml($message);
            $this->addException($message, Mage_Dataflow_Model_Convert_Exception::FATAL);
            return $this;
        }

        $batchModel = $this->getBatchModel();
        $batchIoAdapter = $this->getBatchModel()->getIoAdapter();

        if (Mage::app()->getRequest()->getParam('files')) {
            $helper = Mage::helper('dataflow');
            $file = $helper->getUploadPath(urldecode((string) Mage::app()->getRequest()->getParam('files')));
            if ($file === null || !$helper->getUploadMount()->fileExists($file)) {
                Mage::throwException(Mage::helper('dataflow')->__('Invalid file path.'));
            }
            $helper->copyToBatchFile($helper->getUploadMount(), $file, $file);
        }

        $batchIoAdapter->open(false);

        $isFieldNames = $this->getVar('fieldnames', '') == 'true';
        if (!$isFieldNames && is_array($this->getVar('map'))) {
            $fieldNames = $this->getVar('map');
        } else {
            $fieldNames = [];
            foreach ($batchIoAdapter->readCsv($fDel, $fEnc) as $v) {
                $fieldNames[$v] = $v;
            }
        }

        $countRows = 0;
        while (($csvData = $batchIoAdapter->readCsv($fDel, $fEnc)) !== false) {
            if (count($csvData) === 1 && $csvData[0] === null) {
                continue;
            }
            $csvData = Mage::helper('core')->unEscapeCSVData($csvData);

            $itemData = [];
            $countRows++;
            $i = 0;
            foreach ($fieldNames as $field) {
                $itemData[$field] = $csvData[$i] ?? null;
                $i++;
            }

            $this->getBatchImportModel()
                ->setId(null)
                ->setBatchId($this->getBatchModel()->getId() === null ? null : (int) $this->getBatchModel()->getId())
                ->setBatchData($itemData)
                ->setStatus(1)
                ->save();
        }

        $this->addException(Mage::helper('dataflow')->__('Found %d rows.', $countRows));
        $this->addException(Mage::helper('dataflow')->__('Starting %s :: %s', $adapterName, $adapterMethod));

        $batchModel->setParams($this->getVars())
            ->setAdapter($adapterName)
            ->save();

        //$adapter->$adapterMethod();

        return $this;
    }

    /**
     * @param list<string|null> $line
     * @return array<string, string|null>|false|null
     */
    public function parseRow(int $i, array $line): array|false|null
    {
        if (count($line) === 1) {
            return false;
        }

        if ($i === 0) {
            if ($this->getVar('fieldnames')) {
                $this->_fields = $line;
                return null;
            }
            foreach ($line as $j => $f) {
                $this->_fields[$j] = $this->_mapfields[$j];
            }
        }

        $resultRow = [];

        foreach ($this->_fields as $j => $f) {
            $resultRow[$f] = $line[$j] ?? '';
        }
        return $resultRow;
    }

    /**
     * Read data collection and write to temporary file
     */
    #[\Override]
    public function unparse(): static
    {
        $batchExport = $this->getBatchExportModel()
            ->setBatchId($this->getBatchModel()->getId() === null ? null : (int) $this->getBatchModel()->getId());
        $fieldList = $this->getBatchModel()->getFieldList();
        $batchExportIds = $batchExport->getIdCollection();

        $io = $this->getBatchModel()->getIoAdapter();
        $io->open();

        if ($batchExportIds === []) {
            $io->write('');
            $io->close();
            return $this;
        }

        if ($this->getVar('fieldnames')) {
            $csvData = $this->getCsvString($fieldList);
            $io->write($csvData);
        }

        foreach ($batchExportIds as $batchExportId) {
            $csvData = [];
            $batchExport->load($batchExportId);
            $row = $batchExport->getBatchData();

            foreach ($fieldList as $field) {
                $csvData[] = $row[$field] ?? '';
            }
            $csvData = $this->getCsvString($csvData);
            $io->write($csvData);
        }

        $io->close();

        return $this;
    }

    /**
     * @param array{row: array<string, string>} $args
     */
    public function unparseRow(array $args): string
    {
        $row = $args['row'];

        $fDel = $this->getVar('delimiter', ',');
        $fEnc = $this->getVar('enclose', '"');
        $fEsc = $this->getVar('escape', '\\');

        if ($fDel == '\t') {
            $fDel = "\t";
        }

        $line = [];
        foreach ($this->_fields as $f) {
            $v = isset($row[$f]) ? str_replace(['"', '\\'], [$fEnc . '"', $fEsc . '\\'], $row[$f]) : '';
            $line[] = $fEnc . $v . $fEnc;
        }

        return implode($fDel, $line);
    }

    /**
     * Retrieve csv string from array
     *
     * @param array<int|string, scalar|null> $fields
     */
    public function getCsvString(array $fields = []): string
    {
        $delimiter  = $this->getVar('delimiter', ',');
        $enclosure  = $this->getVar('enclose', '');
        $escapeChar = $this->getVar('escape', '\\');

        if ($delimiter == '\t') {
            $delimiter = "\t";
        }

        $str = '';
        foreach ($fields as $value) {
            $escapedValue = Mage::helper('core')->getEscapedCSVData([$value]);
            $value = $escapedValue[0];

            if (str_contains($value, $delimiter)
                || empty($enclosure)
                || str_contains($value, $enclosure)
                || str_contains($value, "\n")
                || str_contains($value, "\r")
                || str_contains($value, "\t")
                || str_contains($value, ' ')
            ) {
                $str2 = $enclosure;
                $escaped = 0;
                $len = strlen($value);
                for ($i = 0; $i < $len; $i++) {
                    if ($value[$i] == $escapeChar) {
                        $escaped = 1;
                    } elseif (!$escaped && $value[$i] == $enclosure) {
                        $str2 .= $enclosure;
                    } else {
                        $escaped = 0;
                    }
                    $str2 .= $value[$i];
                }
                $str2 .= $enclosure;
                $str .= $str2 . $delimiter;
            } else {
                $str .= $enclosure . $value . $enclosure . $delimiter;
            }
        }
        return substr($str, 0, -1) . "\n";
    }
}
