<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_ImportExport
 */

class Mage_ImportExport_Helper_Data extends Mage_Core_Helper_Data
{
    /**
     * XML path for config data
     */
    public const string XML_PATH_EXPORT_LOCAL_VALID_PATH       = 'general/file/importexport_local_valid_paths';
    public const string XML_PATH_BUNCH_SIZE                    = 'general/file/bunch_size';
    public const string XML_PATH_IMPORT_CONFIGURABLE_PAGE_SIZE = 'system/import_csv/configurable_page_size';

    #[\Override]
    protected $_moduleName = 'Mage_ImportExport';

    /**
     * Maximum size of uploaded files.
     *
     * @return int
     */
    public function getMaxUploadSize()
    {
        $postMaxSizeBytes = ini_parse_quantity(ini_get('post_max_size'));
        $uploadMaxSizeBytes = ini_parse_quantity(ini_get('upload_max_filesize'));
        return min($postMaxSizeBytes, $uploadMaxSizeBytes);
    }

    /**
     * Get valid path masks to files for importing/exporting
     *
     * @return array<string, array<string, string>>
     */
    #[\Deprecated(message: 'since 26.1 Use Maho\Io::getPathWithinDir() for path validation instead')]
    public function getLocalValidPaths(): array
    {
        return Mage::getStoreConfig(self::XML_PATH_EXPORT_LOCAL_VALID_PATH) ?? [];
    }

    /**
     * Retrieve size of bunch (how much products should be involved in one import iteration)
     *
     * @return int
     */
    public function getBunchSize()
    {
        return Mage::getStoreConfigAsInt(self::XML_PATH_BUNCH_SIZE);
    }

    /**
     * Get page size for import configurable products
     *
     * @return int
     */
    public function getImportConfigurablePageSize()
    {
        return Mage::getStoreConfigAsInt(self::XML_PATH_IMPORT_CONFIGURABLE_PAGE_SIZE);
    }
}
