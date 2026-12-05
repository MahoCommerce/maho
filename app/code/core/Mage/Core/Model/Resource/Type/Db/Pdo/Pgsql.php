<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

/**
 * PostgreSQL PDO DB adapter resource connection type
 *
 * @phpstan-import-type ConnectionConfig from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Core_Model_Resource_Type_Db_Pdo_Pgsql extends Mage_Core_Model_Resource_Type_Db
{
    /**
     * Get connection
     *
     * @param ConnectionConfig $config Connection config
     */
    #[\Override]
    public function getConnection(array $config): \Maho\Db\Adapter\Pdo\Pgsql
    {
        $configArr = $config;
        $configArr['profiler'] = !empty($configArr['profiler']) && $configArr['profiler'] !== 'false';

        $conn = $this->_getDbAdapterInstance($configArr);

        // PostgreSQL doesn't use SET NAMES like MySQL - character encoding is set via connection params
        // But we can execute other init statements if provided (excluding SET NAMES)
        if (!empty($configArr['initStatements'])) {
            $initStatements = $configArr['initStatements'];
            // Skip MySQL-specific SET NAMES statements
            if (stripos($initStatements, 'SET NAMES') === false) {
                $conn->query($initStatements);
            }
        }

        return $conn;
    }

    /**
     * Create and return DB adapter object instance
     *
     * @param ConnectionConfig $configArr Connection config
     */
    protected function _getDbAdapterInstance(array $configArr): \Maho\Db\Adapter\Pdo\Pgsql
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
        return \Maho\Db\Adapter\Pdo\Pgsql::class;
    }
}
