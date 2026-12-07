<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

class Mage_Core_Model_Log_Adapter
{
    /**
     * Store log file name
     */
    protected string $_logFileName = '';

    /**
     * Data to log
     *
     * @var array<string, mixed>
     */
    protected array $_data = [];

    /**
     * Fields that should be replaced in debug data with '***'
     *
     * @var array<string>
     */
    protected array $_debugReplacePrivateDataKeys = [];

    /**
     * Set log file name
     *
     * @param string|array<mixed> $fileName
     */
    public function __construct(array|string|null $fileName)
    {
        $this->_logFileName = $fileName;
    }

    /**
     * Perform forced log data to file
     *
     * @return $this
     */
    public function log(mixed $data = null): static
    {
        if ($data === null) {
            $data = $this->_data;
        } else {
            if (!is_array($data)) {
                $data = [$data];
            }
        }
        $data = $this->_filterDebugData($data);
        $data['__pid'] = getmypid();
        Mage::log($data, null, $this->_logFileName, true);
        return $this;
    }

    /**
     * Log data setter
     *
     * @param string|array<string, mixed> $key
     */
    public function setData(string|array $key, mixed $value = null): static
    {
        if (is_array($key)) {
            $this->_data = $key;
        } else {
            $this->_data[$key] = $value;
        }
        return $this;
    }

    /**
     * Setter for private data keys, that should be replaced in debug data with '***'
     *
     * @param array<string> $keys
     */
    public function setFilterDataKeys(array $keys): static
    {
        $this->_debugReplacePrivateDataKeys = $keys;
        return $this;
    }

    /**
     * Recursive filter data by private conventions
     *
     * @param array<mixed>|null $debugData
     */
    protected function _filterDebugData(?array $debugData): mixed
    {
        if (is_array($debugData)) {
            foreach (array_keys($debugData) as $key) {
                if (in_array($key, $this->_debugReplacePrivateDataKeys)) {
                    $debugData[$key] = '****';
                } else {
                    if (is_array($debugData[$key])) {
                        $debugData[$key] = $this->_filterDebugData($debugData[$key]);
                    }
                }
            }
        }
        return $debugData;
    }
}
