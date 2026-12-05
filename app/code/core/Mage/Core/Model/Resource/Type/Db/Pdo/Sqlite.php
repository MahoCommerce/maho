<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

/**
 * @phpstan-import-type ConnectionConfig from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Core_Model_Resource_Type_Db_Pdo_Sqlite extends Mage_Core_Model_Resource_Type_Db
{
    /**
     * Get connection
     *
     * @param ConnectionConfig $config Connection config
     */
    #[\Override]
    public function getConnection(array $config): \Maho\Db\Adapter\Pdo\Sqlite
    {
        $configArr = $config;
        $configArr['profiler'] = !empty($configArr['profiler']) && $configArr['profiler'] !== 'false';

        // SQLite uses 'path' instead of traditional host/user/password
        // Map 'dbname' to 'path' for SQLite compatibility
        if (isset($configArr['dbname']) && !isset($configArr['path'])) {
            $configArr['path'] = $configArr['dbname'];
        }

        $conn = $this->_getDbAdapterInstance($configArr);

        // SQLite doesn't need init statements like SET NAMES
        // The adapter handles initialization via PRAGMA statements

        return $conn;
    }

    /**
     * Create and return DB adapter object instance
     *
     * @param ConnectionConfig $configArr Connection config
     */
    protected function _getDbAdapterInstance(array $configArr): \Maho\Db\Adapter\Pdo\Sqlite
    {
        $className = $this->_getDbAdapterClassName();
        return new $className($configArr);
    }

    /**
     * Retrieve DB adapter class name
     *
     * @return string
     */
    protected function _getDbAdapterClassName()
    {
        return \Maho\Db\Adapter\Pdo\Sqlite::class;
    }
}
