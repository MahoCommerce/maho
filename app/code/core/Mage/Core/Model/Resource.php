<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

/**
 * @phpstan-import-type ConnectionConfig from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Core_Model_Resource
{
    public const string AUTO_UPDATE_CACHE_KEY  = 'DB_AUTOUPDATE';
    public const int AUTO_UPDATE_ONCE       = 0;
    public const int AUTO_UPDATE_NEVER      = -1;
    public const int AUTO_UPDATE_ALWAYS     = 1;

    public const string DEFAULT_READ_RESOURCE  = 'core_read';
    public const string DEFAULT_WRITE_RESOURCE = 'core_write';
    public const string DEFAULT_SETUP_RESOURCE = 'core_setup';

    /**
     * Instances of classes for connection types
     *
     * @var array<string, Mage_Core_Model_Resource_Type_Db>
     */
    protected array $_connectionTypes = [];

    /**
     * Instances of actual connections
     *
     * @var array<Maho\Db\Adapter\AdapterInterface>|false
     */
    protected $_connections        = [];

    /**
     * Names of actual connections that wait to set cache
     *
     * @var array<string, true>
     */
    protected array $_skippedConnections = [];

    /**
     * Mapped tables cache array
     *
     * @var array<string, string>
     */
    protected array $_mappedTableNames = [];

    /**
     * Creates a connection to resource whenever needed
     *
     * @param string $name
     * @return Maho\Db\Adapter\AdapterInterface|false
     */
    public function getConnection($name)
    {
        if (isset($this->_connections[$name])) {
            $connection = $this->_connections[$name];
            if (isset($this->_skippedConnections[$name]) && !Mage::app()->getIsCacheLocked()) {
                $connection->setCacheAdapter(Mage::app()->getCache());
                unset($this->_skippedConnections[$name]);
            }
            return $connection;
        }
        /** @var Mage_Core_Model_Config_Element $connConfig */
        $connConfig = Mage::getConfig()->getResourceConnectionConfig($name);

        if (!$connConfig) {
            $this->_connections[$name] = $this->_getDefaultConnection($name);
            return $this->_connections[$name];
        }
        if (!$connConfig->is('active', '1')) {
            return false;
        }

        $origName = $connConfig->getParent()->getName();
        if (isset($this->_connections[$origName])) {
            $this->_connections[$name] = $this->_connections[$origName];
            return $this->_connections[$origName];
        }

        $type = $this->_getConnectionType($connConfig);
        $connection = $this->_newConnection($type, $connConfig);
        if ($connection) {
            if (Mage::app()->getIsCacheLocked()) {
                $this->_skippedConnections[$name] = true;
            } else {
                $connection->setCacheAdapter(Mage::app()->getCache());
            }
        }

        $this->_connections[$name] = $connection;
        if ($origName !== $name) {
            $this->_connections[$origName] = $connection;
        }

        return $connection;
    }

    /**
     * Get Instances of actual connections
     *
     * @return Maho\Db\Adapter\AdapterInterface[]|false
     */
    public function getConnections()
    {
        return $this->_connections;
    }

    /**
     * Run a callback on a connection that is not inside a transaction.
     *
     * beginTransaction() issues a real BEGIN only at level 0. Nested, a
     * SELECT ... FOR UPDATE joins the read view of the caller. MariaDB
     * innodb_snapshot_isolation then aborts that caller with ER_CHECKREAD (1020).
     *
     * A connection is opened only when the shared one is in a transaction, and is
     * closed again before this method returns. The callback can commit while the
     * caller rolls back later.
     *
     * @template T
     * @param callable(Maho\Db\Adapter\AdapterInterface): T $callback
     * @return T
     */
    public function runOutsideTransaction(callable $callback, string $name = self::DEFAULT_WRITE_RESOURCE)
    {
        $shared = $this->getConnection($name);
        if (!$shared instanceof Maho\Db\Adapter\AdapterInterface || $shared->getTransactionLevel() === 0) {
            return $callback($shared);
        }

        // SQLite allows one writer for the whole database. A second connection
        // only blocks on the write lock of the caller. SQLite has no snapshot
        // isolation, so there is nothing to avoid here.
        if ($shared instanceof Maho\Db\Adapter\Pdo\Sqlite) {
            return $callback($shared);
        }

        $connection = $this->createUnsharedConnection($name);
        try {
            return $callback($connection);
        } finally {
            try {
                $connection->closeConnection();
            } catch (\Throwable) {
                // a failed close must not hide the result of the callback
            }
        }
    }

    /**
     * Build a connection that is not registered in $_connections. It shares no
     * transaction and no session state with the rest of the request. The caller
     * must close it.
     *
     * @return Maho\Db\Adapter\AdapterInterface
     * @throws Mage_Core_Exception
     */
    public function createUnsharedConnection(string $name = self::DEFAULT_WRITE_RESOURCE)
    {
        $connConfig = Mage::getConfig()->getResourceConnectionConfig($name);
        if (!$connConfig) {
            Mage::throwException(Mage::helper('core')->__('No connection configuration found for "%s".', $name));
        }

        $connection = $this->_newConnection($this->_getConnectionType($connConfig), $connConfig);
        if (!$connection instanceof Maho\Db\Adapter\AdapterInterface) {
            Mage::throwException(Mage::helper('core')->__('Could not open a connection for "%s".', $name));
        }

        if (!Mage::app()->getIsCacheLocked()) {
            $connection->setCacheAdapter(Mage::app()->getCache());
        }

        return $connection;
    }

    /**
     * Release every open connection, reconnecting on next use. Several names
     * share one adapter, so each is closed once.
     */
    public function closeConnections(): void
    {
        $closed = [];
        foreach ($this->_connections as $connection) {
            if (!$connection instanceof Maho\Db\Adapter\AdapterInterface) {
                continue;
            }
            $id = spl_object_id($connection);
            if (isset($closed[$id])) {
                continue;
            }
            $closed[$id] = true;
            try {
                $connection->closeConnection();
            } catch (\Throwable) {
                // one driver failing to close must not leave the others open
            }
        }
    }

    /**
     * Determine connection type from config
     *
     * Supports new 'engine' config (mysql, pgsql, sqlite) which derives type as pdo_{engine},
     * with backward compatibility for legacy 'type' and 'model' configs.
     */
    protected function _getConnectionType(Mage_Core_Model_Config_Element $connConfig): string
    {
        // New config: use 'engine' and derive type as pdo_{engine}
        if (!empty($connConfig->engine)) {
            return 'pdo_' . (string) $connConfig->engine;
        }

        // Backward compatibility: use explicit 'type' if set
        if (!empty($connConfig->type)) {
            return (string) $connConfig->type;
        }

        // Backward compatibility: derive from 'model' (legacy name for engine)
        if (!empty($connConfig->model)) {
            return 'pdo_' . (string) $connConfig->model;
        }

        // Default to MySQL for safety
        return 'pdo_mysql';
    }

    /**
     * Retrieve connection adapter class name by connection type
     *
     * @param string $type  the connection type
     * @return string|false
     */
    protected function _getConnectionAdapterClassName($type)
    {
        $config = Mage::getConfig()->getResourceTypeConfig($type);
        if (!empty($config->adapter)) {
            return (string) $config->adapter;
        }
        return false;
    }

    /**
     * Tell if $statement is the `SET NAMES utf8` that older installers wrote to
     * local.xml. It sets the connection back to utf8mb3, and the adapter already
     * sets utf8mb4, so the caller must not run it.
     */
    public static function isLegacyCharsetStatement(string $statement): bool
    {
        return preg_match('/^\s*SET\s+NAMES\s+([\'"`]?)utf8(mb3)?\1\s*;?\s*$/i', $statement) === 1;
    }

    /**
     * Create new connection adapter instance by connection type and config
     *
     * @param string $type the connection type
     * @param Mage_Core_Model_Config_Element|ConnectionConfig $config the connection configuration
     */
    protected function _newConnection(string $type, Mage_Core_Model_Config_Element|array $config): Maho\Db\Adapter\AdapterInterface|false
    {
        if ($config instanceof Mage_Core_Model_Config_Element) {
            $config = $config->asArray();
        }
        if (!is_array($config)) {
            return false;
        }

        $connection = false;
        // try to get adapter and create connection
        $className  = $this->_getConnectionAdapterClassName($type);
        if ($className) {
            // define profiler settings
            $config['profiler'] = isset($config['profiler']) && $config['profiler'] != 'false';

            $connection = new $className($config);
            if ($connection instanceof \Maho\Db\Adapter\AdapterInterface) {
                // run after initialization statements
                if (!empty($config['initStatements']) && !self::isLegacyCharsetStatement($config['initStatements'])) {
                    $connection->query($config['initStatements']);
                }
            } else {
                $connection = false;
            }
        }

        // try to get connection from type
        if (!$connection) {
            $typeInstance = $this->getConnectionTypeInstance($type);
            $connection = $typeInstance->getConnection($config);
        }

        return $connection;
    }

    /**
     * Retrieve default connection name by required connection name
     *
     * @param string $requiredConnectionName
     * @return Maho\Db\Adapter\AdapterInterface|false
     */
    protected function _getDefaultConnection($requiredConnectionName)
    {
        if (str_contains($requiredConnectionName, 'read')) {
            return $this->getConnection(self::DEFAULT_READ_RESOURCE);
        }
        return $this->getConnection(self::DEFAULT_WRITE_RESOURCE);
    }

    /**
     * Get connection type instance
     *
     * Creates new if doesn't exist
     *
     * @param string $type
     * @return Mage_Core_Model_Resource_Type_Db
     */
    public function getConnectionTypeInstance($type)
    {
        if (!isset($this->_connectionTypes[$type])) {
            $config = Mage::getConfig()->getResourceTypeConfig($type);
            $typeClass = $config->getClassName();
            $this->_connectionTypes[$type] = new $typeClass();
        }
        return $this->_connectionTypes[$type];
    }

    /**
     * Get resource entity
     *
     * @param string $model
     * @param string $entity
     * @return SimpleXMLElement|\Maho\Simplexml\Config
     */
    public function getEntity($model, $entity)
    {
        return Mage::getConfig()->getNode()->global->models->$model->entities->{$entity};
    }

    /**
     * Get resource table name, validated by db adapter
     *
     * @param string|array{string, string} $modelEntity
     * @throws Mage_Core_Exception
     */
    public function getTableName(string|array $modelEntity): string
    {
        $tableSuffix = null;
        if (is_array($modelEntity)) {
            [$modelEntity, $tableSuffix] = $modelEntity;
        }

        $parts = explode('/', $modelEntity);
        if (isset($parts[1])) {
            [$model, $entity] = $parts;
            $entityConfig = false;
            if (!empty(Mage::getConfig()->getNode()->global->models->{$model}->resourceModel)) {
                $resourceModel = (string) Mage::getConfig()->getNode()->global->models->{$model}->resourceModel;
                $entityConfig  = $this->getEntity($resourceModel, $entity);
            }

            if ($entityConfig && !empty($entityConfig->table)) {
                $tableName = (string) $entityConfig->table;
            } else {
                Mage::throwException(Mage::helper('core')->__('Can\'t retrieve entity config: %s', $modelEntity));
            }
        } else {
            $tableName = $modelEntity;
        }

        Mage::dispatchEvent('resource_get_tablename', [
            'resource'      => $this,
            'model_entity'  => $modelEntity,
            'table_name'    => $tableName,
            'table_suffix'  => $tableSuffix,
        ]);

        $mappedTableName = $this->getMappedTableName($tableName);
        if ($mappedTableName) {
            $tableName = $mappedTableName;
        } else {
            $tablePrefix = (string) Mage::getConfig()->getTablePrefix();
            $tableName = $tablePrefix . $tableName;
        }

        if (!is_null($tableSuffix)) {
            $tableName .= '_' . $tableSuffix;
        }
        return $this->getConnection(self::DEFAULT_READ_RESOURCE)->getTableName($tableName);
    }

    /**
     * Set mapped table name
     *
     * @param string $tableName
     * @param string $mappedName
     * @return $this
     */
    public function setMappedTableName($tableName, $mappedName)
    {
        $this->_mappedTableNames[$tableName] = $mappedName;
        return $this;
    }

    /**
     * Get mapped table name
     *
     * @param string $tableName
     * @return bool|string
     */
    public function getMappedTableName($tableName)
    {
        return $this->_mappedTableNames[$tableName] ?? false;
    }

    /**
     * Create new connection with custom config
     *
     * @param ConnectionConfig $config
     */
    public function createConnection(string $name, string $type, array $config): Maho\Db\Adapter\AdapterInterface|false
    {
        if (!isset($this->_connections[$name])) {
            $connection = $this->_newConnection($type, $config);

            $this->_connections[$name] = $connection;
        }
        return $this->_connections[$name];
    }

    #[Maho\Config\Observer('controller_action_predispatch', area: 'install')]
    public function checkDbConnection(): void
    {
        if (!$this->getConnection('core_read')) {
            //Mage::app()->getResponse()->setRedirect(Mage::getUrl('install'));
        }
    }

    /**
     * @return int
     */
    public function getAutoUpdate()
    {
        return self::AUTO_UPDATE_ALWAYS;
        #return Mage::app()->loadCache(self::AUTO_UPDATE_CACHE_KEY);
    }

    /**
     * @param mixed $value
     * @return $this
     */
    public function setAutoUpdate($value)
    {
        #Mage::app()->saveCache($value, self::AUTO_UPDATE_CACHE_KEY);
        return $this;
    }
    /**
     * Retrieve 32bit UNIQUE HASH for a Table index
     *
     * @param string|array{string, string} $tableName
     * @param string|array<string> $fields
     */
    public function getIdxName(string|array $tableName, string|array $fields, string $indexType = Maho\Db\Adapter\AdapterInterface::INDEX_TYPE_INDEX): string
    {
        return $this->getConnection(self::DEFAULT_READ_RESOURCE)
            ->getIndexName($this->getTableName($tableName), $fields, $indexType);
    }

    /**
     * Retrieve 32bit UNIQUE HASH for a Table foreign key
     *
     * @param string|array{string, string} $priTableName  the target table name
     * @param string $priColumnName the target table column name
     * @param string|array{string, string} $refTableName  the reference table name
     * @param string $refColumnName the reference table column name
     */
    public function getFkName(string|array $priTableName, string $priColumnName, string|array $refTableName, string $refColumnName): string
    {
        return $this->getConnection(self::DEFAULT_READ_RESOURCE)
            ->getForeignKeyName(
                $this->getTableName($priTableName),
                $priColumnName,
                $this->getTableName($refTableName),
                $refColumnName,
            );
    }
}
