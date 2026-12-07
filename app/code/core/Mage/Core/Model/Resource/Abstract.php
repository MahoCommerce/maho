<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

abstract class Mage_Core_Model_Resource_Abstract
{
    /**
     * Main constructor
     */
    public function __construct()
    {
        /**
         * Please override this one instead of overriding real __construct constructor
         */
        $this->_construct();
    }

    /**
     * Array of callbacks subscribed to commit transaction commit
     *
     * @var array<int, list<callable>> the callbacks of adapters without transaction callback support
     */
    protected static $_commitCallbacks = [];

    abstract protected function _construct(): void;

    /**
     * Retrieve connection for read data
     * @return Maho\Db\Adapter\AdapterInterface|false
     */
    abstract protected function _getReadAdapter();

    /**
     * Retrieve connection for write data
     * @return Maho\Db\Adapter\AdapterInterface|false
     */
    abstract protected function _getWriteAdapter();

    /**
     * Start resource transaction
     *
     * @return $this
     */
    public function beginTransaction(): static
    {
        $this->_getWriteAdapter()->beginTransaction();
        return $this;
    }

    /**
     * Subscribe some callback to transaction commit
     *
     * @return $this
     */
    public function addCommitCallback(callable $callback): static
    {
        $adapter = $this->_getWriteAdapter();
        if ($adapter instanceof \Maho\Db\Adapter\CommitCallbacksInterface) {
            $adapter->addCommitCallback($callback);
        } else {
            self::$_commitCallbacks[spl_object_id($adapter)][] = $callback;
        }
        return $this;
    }

    /**
     * Commit resource transaction
     *
     * @return $this
     */
    public function commit(): static
    {
        $adapter = $this->_getWriteAdapter();
        $adapter->commit();
        /**
         * Process after commit callbacks
         */
        if ($adapter->getTransactionLevel() === 0) {
            if ($adapter instanceof \Maho\Db\Adapter\CommitCallbacksInterface) {
                $callbacks = $adapter->takeCommittedCallbacks();
            } else {
                $adapterKey = spl_object_id($adapter);
                $callbacks = self::$_commitCallbacks[$adapterKey] ?? [];
                unset(self::$_commitCallbacks[$adapterKey]);
            }
            foreach ($callbacks as $callback) {
                $callback();
            }
        }
        return $this;
    }

    /**
     * Roll back resource transaction
     *
     * @return $this
     */
    public function rollBack(): static
    {
        $adapter = $this->_getWriteAdapter();
        $adapter->rollBack();
        if (!$adapter instanceof \Maho\Db\Adapter\CommitCallbacksInterface && $adapter->getTransactionLevel() === 0) {
            unset(self::$_commitCallbacks[spl_object_id($adapter)]);
        }
        return $this;
    }

    /**
     * Format date to internal format
     *
     * @see Mage_Core_Model_Locale::formatDateForDb()
     */
    #[\Deprecated(message: 'since 26.5 Use Mage::app()->getLocale()->formatDateForDb() instead')]
    public function formatDate(int|string|DateTime|bool|null $date, bool $withTime = true): ?string
    {
        if ($date === true) {
            return Mage::app()->getLocale()->formatDateForDb('now', $withTime);
        }
        return Mage::app()->getLocale()->formatDateForDb($date, $withTime);
    }

    /**
     * Convert internal date to UNIX timestamp
     *
     * @return int
     */
    public function mktime(string $str)
    {
        return strtotime($str);
    }

    /**
     * Serialize specified field in an object
     *
     * @param mixed $defaultValue
     * @return $this
     */
    protected function _serializeField(\Maho\DataObject $object, string $field, $defaultValue = null, bool $unsetEmpty = false): static
    {
        $value = $object->getData($field);
        if (empty($value)) {
            if ($unsetEmpty) {
                $object->unsetData($field);
            } else {
                if (is_object($defaultValue) || is_array($defaultValue)) {
                    $defaultValue = Mage::helper('core')->jsonEncode($defaultValue);
                }
                $object->setData($field, $defaultValue);
            }
        } elseif (is_array($value) || is_object($value)) {
            $object->setData($field, Mage::helper('core')->jsonEncode($value));
        }

        return $this;
    }

    /**
     * Unserialize \Maho\DataObject field in an object
     *
     * @param mixed $defaultValue
     */
    protected function _unserializeField(\Maho\DataObject $object, string $field, $defaultValue = null): void
    {
        $value = $object->getData($field);
        if (empty($value)) {
            $object->setData($field, $defaultValue);
        } elseif (is_string($value)) {
            if (json_validate($value)) {
                $object->setData($field, Mage::helper('core')->jsonDecode($value));
            } else {
                $data = unserialize($value, ['allowed_classes' => false]);
                $object->setData($field, $data);

                // Soft-convert legacy serialized data to JSON in the database
                if ($object->getId() && ($data !== false || $value === serialize(false))
                    && $this instanceof Mage_Core_Model_Resource_Db_Abstract
                ) {
                    try {
                        $jsonValue = Mage::helper('core')->jsonEncode($data);
                        $this->_getWriteAdapter()->update(
                            $this->getMainTable(),
                            [$field => $jsonValue],
                            [$this->getIdFieldName() . ' = ?' => $object->getId()],
                        );
                    } catch (\Exception $e) {
                        Mage::logException($e);
                    }
                }
            }
        }
    }

    /**
     * Prepare data for passed table
     *
     * @param string $table
     * @return array<string, mixed> the value of each column, as prepareColumnValue() of the adapter returns it
     */
    protected function _prepareDataForTable(\Maho\DataObject $object, ?string $table): array
    {
        $data = [];
        $fields = $this->_getReadAdapter()->describeTable($table);
        foreach (array_keys($fields) as $field) {
            if ($object->hasData($field)) {
                $fieldValue = $object->getData($field);
                if ($fieldValue instanceof Maho\Db\Expr) {
                    $data[$field] = $fieldValue;
                } else {
                    if ($fieldValue !== null) {
                        $fieldValue   = $this->_prepareTableValueForSave($fieldValue, $fields[$field]['DATA_TYPE']);
                        $data[$field] = $this->_getWriteAdapter()->prepareColumnValue($fields[$field], $fieldValue);
                    } elseif (!empty($fields[$field]['NULLABLE'])) {
                        $data[$field] = null;
                    }
                }
            }
        }
        return $data;
    }

    /**
     * Prepare value for save
     *
     * @param mixed $value
     * @return mixed
     */
    protected function _prepareTableValueForSave($value, string $type)
    {
        if ($type == 'decimal' || $type == 'numeric' || $type == 'float') {
            return Mage::app()->getLocale()->getNumber($value);
        }
        return $value;
    }

    public function isModuleEnabled(string $moduleName, string $helperAlias = 'core'): bool
    {
        return Mage::helper($helperAlias)->isModuleEnabled($moduleName);
    }
}
