<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Dataflow
 */

class Mage_Dataflow_Model_Batch_Io
{
    public const string TMP_DIR = '/var/tmp/';
    public const string TMP_NAME = 'batch_%d.tmp';

    /**
     * Dataflow Batch model
     */
    protected ?Mage_Dataflow_Model_Batch $_batchModel = null;

    /**
     * Full path to tmp dir
     */
    protected ?string $_path = null;

    /**
     * Filename
     */
    protected ?string $_filename = null;

    /**
     * Varien IO File class
     */
    protected ?\Maho\Io\File $_ioFile = null;

    /**
     * size of file
     */
    protected int $_fileSize = 0;

    /**
     * Init model (required)
     *
     * @return $this
     */
    public function init(Mage_Dataflow_Model_Batch $object): static
    {
        $this->_batchModel = $object;
        return $this;
    }

    /**
     * Retrieve real path to tmp dir
     */
    public function getPath(): string
    {
        if (is_null($this->_path)) {
            $this->_path = $this->getIoAdapter()->getCleanPath(Mage::getBaseDir('tmp'));
            $this->getIoAdapter()->checkAndCreateFolder($this->_path);
        }
        return $this->_path;
    }

    /**
     * Retrieve tmp filename
     */
    public function getFile(bool $withPath = false): string
    {
        $this->_filename ??= sprintf(self::TMP_NAME, $this->_batchModel->getId());
        if ($withPath) {
            return $this->getPath() . $this->_filename;
        }
        return $this->_filename;
    }

    /**
     * Retrieve Io File Adapter
     */
    public function getIoAdapter(): \Maho\Io\File
    {
        $this->_ioFile ??= new \Maho\Io\File();
        return $this->_ioFile;
    }

    /**
     * Open file in stream mode
     */
    public function open(bool $write = true): static
    {
        $mode = $write ? 'w+' : 'r+';
        $ioConfig = [
            'path' => $this->getPath(),
        ];
        $this->getIoAdapter()->setAllowCreateFolders(true);
        $this->getIoAdapter()->open($ioConfig);
        $this->getIoAdapter()->streamOpen($this->getFile(), $mode);

        $this->_fileSize = 0;

        return $this;
    }

    /**
     * Write string
     *
     * @param string $string
     */
    public function write(mixed $string): int|false
    {
        $this->_fileSize += strlen($string);
        return $this->getIoAdapter()->streamWrite($string);
    }

    /**
     * Read up to 1K bytes from the file pointer
     * Reading stops as soon as one of the following conditions is met:
     * # length  bytes have been read
     * # EOF (end of file) is reached
     */
    public function read(): string|false
    {
        $content = $this->getIoAdapter()->streamRead(1024);
        if ($content !== false) {
            $this->_fileSize += strlen($content);
        }
        return $content;
    }

    /**
     * @return list<string|null>|false
     */
    public function readCsv(string $delimiter = ',', string $enclosure = '"'): array|false
    {
        return $this->getIoAdapter()->streamReadCsv($delimiter, $enclosure);
    }

    /**
     * Close file
     */
    public function close(): bool
    {
        return $this->getIoAdapter()->streamClose();
    }

    public function clear(): bool
    {
        return $this->getIoAdapter()->rm($this->getFile(true));
    }

    /**
     * Get writed file size
     */
    public function getFileSize(): int
    {
        return $this->_fileSize;
    }
}
