<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Log
 */

declare(strict_types=1);

/**
 * @phpstan-import-type SummaryRow from Mage_Log_Model_Resource_Aggregation
 * @phpstan-import-type VisitorCounts from Mage_Log_Model_Resource_Aggregation
 * @method Mage_Log_Model_Resource_Aggregation getResource()
 * @method Mage_Log_Model_Resource_Aggregation _getResource()
 */
class Mage_Log_Model_Aggregation extends Mage_Core_Model_Abstract
{
    /**
     * Unix time of the last record
     */
    protected ?int $_lastRecord = null;

    /**
     * Init model
     */
    #[\Override]
    protected function _construct(): void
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
            $this->_process((int) $store->getId());
        }
    }

    private function _process(int $store): void
    {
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

            $date = $to;
        }
    }

    /**
     * Save log data
     *
     * @param SummaryRow $data
     */
    private function _save(array $data, string $from, string $to): void
    {
        if ($logId = $this->_getResource()->getLogId($from, $to)) {
            $this->_update((int) $logId, $data);
        } else {
            $this->_insert($data);
        }
    }

    /**
     * @param SummaryRow $data
     */
    private function _update(int $id, array $data): void
    {
        $this->_getResource()->saveLog($data, $id);
    }

    /**
     * @param SummaryRow $data
     */
    private function _insert(array $data): void
    {
        $this->_getResource()->saveLog($data);
    }

    /**
     * @return VisitorCounts
     */
    private function _getCounts(string $from, string $to, int $store): array
    {
        return $this->_getResource()->getCounts($from, $to, $store);
    }

    public function getLastRecordDate(): string
    {
        $result = $this->_getResource()->getLastRecordDate();
        if (!$result) {
            $result = $this->_date((int) strtotime('now - 2 months'));
        }

        return $result;
    }

    private function _date(int $in): string
    {
        return date(Mage_Core_Model_Locale::DATETIME_FORMAT, $in);
    }

    private function _timestamp(string $in): int
    {
        return is_numeric($in) ? (int) $in : (int) strtotime($in);
    }

    private function _round(string $in): string
    {
        return date('Y-m-d H:00:00', $this->_timestamp($in));
    }
}
