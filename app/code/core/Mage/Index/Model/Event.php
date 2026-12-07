<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Index
 */

declare(strict_types=1);

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 * A value that an indexer stores on the event in _registerEvent(), to read it back at reindex time. It is one of:
 * - a flag, such as true for 'reindex_eav' or 1 for 'reindex_attribute'
 * - an ID, such as the product ID or the entity_pk of the event
 * - a code, such as a product type or an attribute index type
 * - a list of IDs, such as the product IDs of a mass action. Request input gives them as strings.
 * - null, when the source of the value has no data, such as the website IDs of a mass action
 * The event saves the values as JSON in the new_data column.
 * @phpstan-type NewDataValue bool|int|string|list<int|string>|null
 * The data of the event: the values by key. When an indexer sets a data namespace (its class name), its values
 * are under the namespace key, so that two indexers can use the same key.
 * @phpstan-type NewData array<string, NewDataValue|array<string, NewDataValue>>
 *
 * @method Mage_Index_Model_Resource_Event _getResource()
 * @method Mage_Index_Model_Resource_Event getResource()
 * @method Mage_Core_Model_Abstract getDataObject()
 * @method $this setDataObject(\Maho\DataObject $value)
 * @method bool hasEntityPk()
 * @method bool hasCreatedAt()
 */
class Mage_Index_Model_Event extends Mage_Core_Model_Abstract
{
    /**
     * Predefined event types
     */
    public const string TYPE_SAVE        = 'save';
    public const string TYPE_DELETE      = 'delete';
    public const string TYPE_MASS_ACTION = 'mass_action';
    public const string TYPE_REINDEX     = 'reindex';

    /**
     * Array of related processes ids
     * @var array<int, Mage_Index_Model_Process::EVENT_STATUS_*>|null
     */
    protected ?array $_processIds = null;

    /**
     * New and old data namespace. Used for separate processes data
     *
     * @var string
     */
    protected $_dataNamespace = null;

    /**
     * Process object which currently working with event
     */
    protected ?Mage_Index_Model_Process $_process = null;

    /**
     * Initialize resource
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('index/event');
    }

    /**
     * Specify process object
     *
     * @param Mage_Index_Model_Process|null $process
     * @return $this
     */
    public function setProcess($process): static
    {
        $this->_process = $process;
        return $this;
    }

    /**
     * Get related process object
     */
    public function getProcess(): ?\Mage_Index_Model_Process
    {
        return $this->_process;
    }

    /**
     * Specify namespace for old and new data
     * @param string|null $namespace
     * @return $this
     */
    public function setDataNamespace($namespace): static
    {
        $this->_dataNamespace = $namespace;
        return $this;
    }

    /**
     * Reset old and new data arrays
     *
     * @return $this
     */
    public function resetData(): static
    {
        if ($this->_dataNamespace) {
            $data = $this->getNewData(false);
            $data[$this->_dataNamespace] = null;
            $this->setNewData($data);
        } else {
            $this->setNewData([]);
        }
        return $this;
    }

    /**
     * Add process id to event object
     *
     * @param int $processId
     * @param Mage_Index_Model_Process::EVENT_STATUS_* $status
     * @return $this
     */
    public function addProcessId(int|string|null $processId, string $status = Mage_Index_Model_Process::EVENT_STATUS_NEW): static
    {
        $this->_processIds[$processId] = $status;
        return $this;
    }

    /**
     * Get event process ids
     *
     * @return array<int, Mage_Index_Model_Process::EVENT_STATUS_*>|null
     */
    public function getProcessIds(): ?array
    {
        return $this->_processIds;
    }

    /**
     * Merge new data
     *
     * @param array<int|string, NewDataValue|array<int|string, NewDataValue>> $previous
     * @param NewDataValue|array<int|string, NewDataValue|array<int|string, NewDataValue>> $current
     * @return array<int|string, NewDataValue|array<int|string, NewDataValue>>
     */
    protected function _mergeNewDataRecursive(array $previous, array|string|int|float|bool|null $current): array
    {
        if (!is_array($current)) {
            if (!is_null($current)) {
                $previous[] = $current;
            }
            return $previous;
        }

        foreach (array_keys($previous) as $key) {
            if (array_key_exists($key, $current) && !is_null($current[$key]) && is_array($previous[$key])) {
                if (!is_string($key) || is_array($current[$key])) {
                    $current[$key] = $this->_mergeNewDataRecursive($previous[$key], $current[$key]);
                }
            } elseif (!array_key_exists($key, $current) || is_null($current[$key])) {
                $current[$key] = $previous[$key];
            } elseif (!is_array($previous[$key]) && !is_string($key)) {
                $current[] = $previous[$key];
            }
        }

        return $current;
    }

    /**
     * Merge previous event data to object.
     * Used for events duplicated protection
     *
     * @param array<string, DbValue> $data
     */
    public function mergePreviousData(array $data): static
    {
        if (!empty($data['event_id'])) {
            $this->setId($data['event_id']);
            $this->setCreatedAt($data['created_at']);
        }

        if (!empty($data['new_data'])) {
            $previousNewData = Mage::helper('core/string')->unserialize($data['new_data']);
            $currentNewData  = $this->getNewData(false);
            $currentNewData = $this->_mergeNewDataRecursive($previousNewData, $currentNewData);
            $this->setNewData(Mage::helper('core')->jsonEncode($currentNewData));
        }
        return $this;
    }

    /**
     * Clean new data, unset data for done processes
     *
     * @return $this
     */
    public function cleanNewData(): static
    {
        $processIds = $this->getProcessIds();
        if (!is_array($processIds) || empty($processIds)) {
            return $this;
        }

        $newData = $this->getNewData(false);
        foreach ($processIds as $processId => $processStatus) {
            if ($processStatus == Mage_Index_Model_Process::EVENT_STATUS_DONE) {
                $process = Mage::getSingleton('index/indexer')->getProcessById($processId);
                if ($process) {
                    $namespace = $process->getIndexer()::class;
                    if (array_key_exists($namespace, $newData)) {
                        unset($newData[$namespace]);
                    }
                }
            }
        }
        $this->setNewData(Mage::helper('core')->jsonEncode($newData));

        return $this;
    }

    /**
     * Get event new data array
     *
     * @return NewData
     */
    public function getNewData(bool $useNamespace = true): array
    {
        $data = $this->_getData('new_data');
        if (is_string($data) && $data !== '') {
            $data = Mage::helper('core/string')->unserialize($data);
        }
        if (empty($data) || !is_array($data)) {
            $data = [];
        }
        if ($useNamespace && $this->_dataNamespace) {
            return $data[$this->_dataNamespace] ?? [];
        }
        return $data;
    }

    /**
     * Store $value under $key in the data of the event, in the data namespace when one is set. A value that
     * the key already has is replaced.
     *
     * @param NewDataValue $value
     */
    public function addNewData(string $key, bool|int|string|array|null $value = null): static
    {
        $newData = $this->getNewData(false);
        if ($this->_dataNamespace) {
            $newData[$this->_dataNamespace] ??= [];
            $newData[$this->_dataNamespace][$key] = $value;
        } else {
            $newData[$key] = $value;
        }
        $this->setNewData($newData);
        return $this;
    }

    /**
     * Get event entity code.
     * Entity code declare what kind of data object related with event (product, category etc.)
     *
     * @return string
     */
    public function getEntity()
    {
        return $this->_getData('entity');
    }

    /**
     * Get event action type.
     * Data related on self::TYPE_* constants
     *
     * @return string
     */
    public function getType()
    {
        return $this->_getData('type');
    }

    /**
     * Serialize old and new data arrays before saving
     */
    #[\Override]
    protected function _beforeSave()
    {
        $newData = $this->getNewData(false);
        $this->setNewData(Mage::helper('core')->jsonEncode($newData));
        if (!$this->hasCreatedAt()) {
            $this->setCreatedAt(Mage::app()->getLocale()->formatDateForDb('now'));
        }
        return parent::_beforeSave();
    }

    public function setEntity(?string $value): static
    {
        return $this->setData('entity', $value);
    }

    public function getEntityPk(): ?int
    {
        $value = $this->getData('entity_pk');
        return $value === null ? null : (int) $value;
    }

    public function setEntityPk(?int $value): static
    {
        return $this->setData('entity_pk', $value);
    }

    /**
     * @param NewData|string|null $value
     */
    public function setNewData(array|string|null $value): static
    {
        return $this->setData('new_data', $value);
    }

    public function setOldData(?string $value): static
    {
        return $this->setData('old_data', $value);
    }

    public function setType(?string $value): static
    {
        return $this->setData('type', $value);
    }

}
