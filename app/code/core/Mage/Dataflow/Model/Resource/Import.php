<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Dataflow
 */

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Dataflow_Model_Resource_Import extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('dataflow/import', 'import_id');
    }

    /**
     * Returns all import data select by session id
     *
     * @param int $sessionId
     * @return Maho\Db\Select
     */
    public function select($sessionId)
    {
        return $this->_getReadAdapter()->select()
            ->from($this->getMainTable())
            ->where('session_id=?', $sessionId)
            ->where('status=?', 0);
    }

    /**
     * Load all import data by session id
     *
     * @return list<array<string, DbValue>>
     */
    public function loadBySessionId(int $sessionId, int $min = 0, int $max = 100): array
    {
        $bind = [
            'status'     => 0,
            'session_id' => $sessionId,
            'min_id'     => $min,
            'max_id'     => $max,
        ];
        $read = $this->_getReadAdapter();
        $select = $read->select()
            ->from($this->getTable('dataflow/import'))
            ->where('import_id >= :min_id')
            ->where('import_id >= :max_id')
            ->where('status= :status')
            ->where('session_id = :session_id');
        return $read->fetchAll($select, $bind);
    }

    /**
     * Load total import data by session id
     *
     * @return array<string, DbValue>|false
     */
    public function loadTotalBySessionId(int $sessionId): array|false
    {
        $bind = [
            'status'    => 0,
            'session_id' => $sessionId,
        ];
        $read = $this->_getReadAdapter();
        $select = $read->select()
            ->from(
                $this->getTable('dataflow/import'),
                ['max' => 'max(import_id)', 'min' => 'min(import_id)', 'cnt' => 'count(*)'],
            )
            ->where('status = :status')
            ->where('session_id = :$session_id');
        return $read->fetchRow($select, $bind);
    }

    /**
     * Load import data by id
     *
     * @return array<string, DbValue>|false
     */
    public function loadById(int $importId): array|false
    {
        $bind = [
            'status'    => 0,
            'import_id' => $importId,
        ];
        $read = $this->_getReadAdapter();
        $select = $read->select()
            ->from($this->getTable('dataflow/import'))
            ->where('status = :status')
            ->where('import_id = :import_id');
        return $read->fetchRow($select, $bind);
    }
}
