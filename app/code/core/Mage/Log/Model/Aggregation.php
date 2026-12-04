<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Log
 */

/**
 * @method Mage_Log_Model_Resource_Aggregation getResource()
 * @method Mage_Log_Model_Resource_Aggregation _getResource()
 */
class Mage_Log_Model_Aggregation extends Mage_Core_Model_Abstract
{
    /**
     * Last record data
     *
     * @var false|int|string
     */
    protected $_lastRecord;

    /**
     * Init model
     */
    #[\Override]
    protected function _construct()
    {
        $this->_init('log/aggregation');
    }

    /**
     * Run action
     */
    public function run(): void
    {
        $this->_lastRecord = $this->_timestamp($this->_round($this->getLastRecordDate()));
        foreach (Mage::app()->getStores(false) as $store) {
            $this->_process($store->getId());
        }
    }

    /**
     * Process
     *
     * @param  int $store
     * @return mixed
     */
    private function _process($store)
    {
        $lastDateRecord = null;
        $start          = $this->_lastRecord;
        $end            = time();
        $date           = $start;

        while ($date < $end) {
            $to = $date + 3600;
            $counts = $this->_getCounts($this->_date($date), $this->_date($to), $store);
            $data = [
                'store_id' => $store,
                'visitor_count' => $counts['visitors'],
                'customer_count' => $counts['customers'],
                'add_date' => $this->_date($date),
            ];

            if ($counts['visitors'] || $counts['customers']) {
                $this->_save($data, $this->_date($date), $this->_date($to));
            }

            $lastDateRecord = $date;
            $date = $to;
        }
        return $lastDateRecord;
    }

    /**
     * Save log data
     *
     * @param array{store_id: int, visitor_count: int, customer_count: int, add_date: string} $data
     */
    private function _save(array $data, string $from, string $to): void
    {
        if ($logId = $this->_getResource()->getLogId($from, $to)) {
            $this->_update($logId, $data);
        } else {
            $this->_insert($data);
        }
    }

    /**
     * @param array{store_id: int, visitor_count: int, customer_count: int, add_date: string} $data
     */
    private function _update(int|string $id, array $data): void
    {
        $this->_getResource()->saveLog($data, $id);
    }

    /**
     * @param array{store_id: int, visitor_count: int, customer_count: int, add_date: string} $data
     */
    private function _insert(array $data): void
    {
        $this->_getResource()->saveLog($data);
    }

    /**
     * @return array{customers: int, visitors: int}
     */
    private function _getCounts(string $from, string $to, int $store): array
    {
        return $this->_getResource()->getCounts($from, $to, $store);
    }

    /**
     * @return false|string
     */
    public function getLastRecordDate()
    {
        $result = $this->_getResource()->getLastRecordDate();
        if (!$result) {
            $result = $this->_date(strtotime('now - 2 months'));
        }

        return $result;
    }

    /**
     * @param string|int $in
     * @return string
     */
    private function _date($in)
    {
        $out = $in;
        if (is_numeric($in)) {
            $out = date(Mage_Core_Model_Locale::DATETIME_FORMAT, $in);
        }
        return $out;
    }

    /**
     * @param string|int $in
     * @return false|int
     */
    private function _timestamp($in)
    {
        $out = $in;
        if (!is_numeric($in)) {
            $out = strtotime($in);
        }
        return $out;
    }

    /**
     * @param  string|int $in
     * @return string
     */
    private function _round($in)
    {
        return date('Y-m-d H:00:00', $this->_timestamp($in));
    }
}
