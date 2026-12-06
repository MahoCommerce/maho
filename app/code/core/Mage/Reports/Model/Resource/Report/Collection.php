<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Reports
 */

class Mage_Reports_Model_Resource_Report_Collection extends \Maho\Data\Collection
{
    /**
     * From value
     *
     * @var DateTime
     */
    protected $_from;

    /**
     * To value
     *
     * @var DateTime
     */
    protected $_to;

    protected ?string $_period = null;

    /**
     * Model object
     *
     * @var Mage_Reports_Model_Report
     */
    protected $_model;

    /**
     * Intervals
     *
     * @var array<int|string, array{title: string, start: string, end: string}>|null
     */
    protected ?array $_intervals = null;

    /**
     * Array of store ids
     *
     * @var list<int>|null
     */
    protected ?array $_storeIds = null;

    protected function _construct(): void {}

    public function setPeriod(string $period): static
    {
        $this->_period = $period;
        return $this;
    }

    /**
     * Set interval
     *
     * @param DateTime $from
     * @param DateTime $to
     * @return $this
     */
    public function setInterval($from, $to): static
    {
        $this->_from = $from;
        $this->_to   = $to;

        return $this;
    }

    /**
     * Return the title, the start and the end of each period from the start to the end of the interval, keyed by the
     * title
     *
     * @return array<int|string, array{title: string, start: string, end: string}>
     */
    public function getIntervals(): array
    {
        if (!$this->_intervals) {
            $this->_intervals = [];
            // The loop below moves the start date only for a known period
            if ((!$this->_from && !$this->_to) || !isset($this->getPeriods()[$this->_period ?? ''])) {
                return $this->_intervals;
            }
            $dateStart  = new DateTime($this->_from->format(Mage_Core_Model_Locale::DATETIME_FORMAT));
            $dateEnd    = new DateTime($this->_to->format(Mage_Core_Model_Locale::DATETIME_FORMAT));

            $time = [];
            $firstInterval = true;
            while ($dateStart <= $dateEnd) {
                switch ($this->_period) {
                    case Mage_Reports_Helper_Data::REPORT_PERIOD_TYPE_DAY:
                        $time['title'] = Mage::helper('core')->formatDate($dateStart);
                        $time['start'] = $dateStart->format(Mage_Core_Model_Locale::DATETIME_FORMAT);
                        $time['end'] = $dateStart->format(Mage_Core_Model_Locale::DATE_FORMAT . ' 23:59:59');
                        $dateStart->modify('+1 day');
                        break;
                    case Mage_Reports_Helper_Data::REPORT_PERIOD_TYPE_MONTH:
                        $time['title'] = $dateStart->format('m/Y');
                        $time['start'] = ($firstInterval) ? $dateStart->format(Mage_Core_Model_Locale::DATE_FORMAT . ' 00:00:00')
                            : $dateStart->format('Y-m-01 00:00:00');

                        $lastInterval = ($dateStart->format('n') == $dateEnd->format('n') && $dateStart->format('Y') == $dateEnd->format('Y'));

                        $time['end'] = ($lastInterval) ? $dateStart->setDate((int) $dateStart->format('Y'), (int) $dateStart->format('n'), (int) $dateEnd->format('j'))
                            ->format(Mage_Core_Model_Locale::DATE_FORMAT . ' 23:59:59')
                            : $dateStart->format('Y-m-' . date('t', $dateStart->getTimestamp()) . ' 23:59:59');

                        $dateStart->modify('+1 month');

                        if ($dateStart->format('n') == $dateEnd->format('n') && $dateStart->format('Y') == $dateEnd->format('Y')) {
                            $dateStart->setDate((int) $dateStart->format('Y'), (int) $dateStart->format('n'), 1);
                        }

                        $firstInterval = false;
                        break;
                    case Mage_Reports_Helper_Data::REPORT_PERIOD_TYPE_YEAR:
                        $time['title'] = $dateStart->format('Y');
                        $time['start'] = ($firstInterval) ? $dateStart->format(Mage_Core_Model_Locale::DATE_FORMAT . ' 00:00:00')
                            : $dateStart->format('Y-01-01 00:00:00');

                        $lastInterval = ($dateStart->format('Y') == $dateEnd->format('Y'));

                        $time['end'] = ($lastInterval) ? $dateStart->setDate((int) $dateStart->format('Y'), (int) $dateEnd->format('n'), (int) $dateEnd->format('j'))
                            ->format(Mage_Core_Model_Locale::DATE_FORMAT . ' 23:59:59')
                            : $dateStart->format('Y-12-31 23:59:59');
                        $dateStart->modify('+1 year');

                        if ($dateStart->format('Y') == $dateEnd->format('Y')) {
                            $dateStart->setDate((int) $dateStart->format('Y'), 1, 1);
                        }

                        $firstInterval = false;
                        break;
                }
                $this->_intervals[$time['title']] = $time;
            }
        }
        return  $this->_intervals;
    }

    /**
     * Return date periods
     *
     * @return array<string, string>
     */
    public function getPeriods(): array
    {
        return [
            'day'   => Mage::helper('reports')->__('Day'),
            'month' => Mage::helper('reports')->__('Month'),
            'year'  => Mage::helper('reports')->__('Year'),
        ];
    }

    /**
     * Set store ids
     *
     * @param list<int>|null $storeIds
     */
    public function setStoreIds(?array $storeIds): static
    {
        $this->_storeIds = $storeIds;
        return $this;
    }

    /**
     * Get store ids
     *
     * @return list<int>|null
     */
    public function getStoreIds(): ?array
    {
        return $this->_storeIds;
    }

    #[\Override]
    public function getSize(): int
    {
        return count($this->getIntervals());
    }

    /**
     * Init report
     *
     * @param string $modelClass
     * @return $this
     */
    public function initReport($modelClass): static
    {
        $this->_model = Mage::getModel('reports/report')
            ->setPageSize($this->getPageSize())
            ->setStoreIds($this->getStoreIds())
            ->initCollection($modelClass);

        return $this;
    }

    /**
     * get report full
     *
     * @param string $from
     * @param string $to
     */
    public function getReportFull($from, $to): \Maho\Data\Collection
    {
        return $this->_model->getReportFull($this->timeShift($from), $this->timeShift($to));
    }

    /**
     * Get report
     *
     * @param string $from
     * @param string $to
     */
    public function getReport($from, $to): \Maho\Data\Collection
    {
        return $this->_model->getReport($this->timeShift($from), $this->timeShift($to));
    }

    /**
     * Retrieve time shift
     *
     * @param string $datetime
     */
    public function timeShift($datetime): string
    {
        return Mage::app()->getLocale()
            ->storeToUtc(null, $datetime)
            ->format(Mage_Core_Model_Locale::DATETIME_FORMAT);
    }
}
