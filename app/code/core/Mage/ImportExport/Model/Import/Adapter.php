<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_ImportExport
 */

declare(strict_types=1);

/**
 * @phpstan-import-type ArraySource from Mage_ImportExport_Model_Import_Adapter_Abstract
 */
class Mage_ImportExport_Model_Import_Adapter
{
    /**
     * Adapter factory. Checks for availability, loads and create instance of import adapter object.
     *
     * @param string $type Adapter type ('csv', 'xml', 'array' etc.)
     * @param string|ArraySource $options Source file path or array data
     * @throws Exception
     */
    public static function factory(string $type, string|array $options): Mage_ImportExport_Model_Import_Adapter_Abstract
    {
        if ($type === '') {
            Mage::throwException(Mage::helper('importexport')->__('Adapter type must be a non empty string'));
        }
        $adapterClass = self::class . '_' . ucfirst(strtolower($type));

        if (!class_exists($adapterClass)) {
            Mage::throwException("'{$type}' adapter type is not supported");
        }
        $adapter = new $adapterClass($options);

        if (!$adapter instanceof Mage_ImportExport_Model_Import_Adapter_Abstract) {
            Mage::throwException(
                Mage::helper('importexport')->__('Adapter must be an instance of Mage_ImportExport_Model_Import_Adapter_Abstract'),
            );
        }
        return $adapter;
    }

    /**
     * Create adapter instance for specified source file.
     *
     * @param string $source Source file path.
     */
    public static function findAdapterFor(string $source): \Mage_ImportExport_Model_Import_Adapter_Abstract
    {
        return self::factory(pathinfo($source, PATHINFO_EXTENSION), $source);
    }

    /**
     * Create adapter instance for array data.
     *
     * @param ArraySource $data Source data array
     */
    public static function createArrayAdapter(array $data): Mage_ImportExport_Model_Import_Adapter_Abstract
    {
        return self::factory('array', $data);
    }
}
