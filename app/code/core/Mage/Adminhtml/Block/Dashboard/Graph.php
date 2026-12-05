<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Block_Dashboard_Graph extends Mage_Adminhtml_Block_Dashboard_Abstract
{
    /**
     * @var array<string, list<float>>
     */
    protected array $_allSeries = [];

    /**
     * @var array<string, list<string>>
     */
    protected array $_axisLabels = [];

    /**
     * The collection column that gives the labels of each axis
     *
     * @var array<string, string>
     */
    protected array $_axisMaps = [];

    /**
     * The collection columns that give the values of the series
     *
     * @var list<string>
     */
    protected array $_dataRows = [];

    /**
     * Chart width
     *
     * @var string
     */
    protected $_width = '587';

    /**
     * Chart height
     *
     * @var string
     */
    protected $_height = '300';

    /**
     * Html identifier
     *
     * @var string
     */
    protected $_htmlId = '';

    /**
     * Initialize object
     */
    public function __construct()
    {
        parent::__construct();
        $this->setTemplate('dashboard/graph.phtml');
    }

    /**
     * Get tab template
     *
     * @return string
     */
    protected function _getTabTemplate()
    {
        return 'dashboard/graph.phtml';
    }

    /**
     * Set the collection column that gives the values of the series
     */
    public function setDataRows(string $rows): void
    {
        $this->_dataRows = [$rows];
    }

    /**
     * @param list<float> $options
     */
    public function addSeries(string $seriesId, array $options): void
    {
        $this->_allSeries[$seriesId] = $options;
    }

    /**
     * @return list<float>|false
     */
    public function getSeries(string $seriesId): array|false
    {
        return $this->_allSeries[$seriesId] ?? false;
    }

    /**
     * @return array<string, list<float>>
     */
    public function getAllSeries(): array
    {
        return $this->_allSeries;
    }

    /**
     * @return list<string>
     */
    public function getAxisLabels(string $axis): array
    {
        return $this->_axisLabels[$axis];
    }

    /**
     * @throws Mage_Core_Model_Store_Exception
     */
    public function processData(): void
    {
        $this->_allSeries = $this->getRowsData($this->_dataRows);
        foreach ($this->_axisMaps as $axis => $attr) {
            $this->setAxisLabels($axis, array_map(strval(...), $this->getCollection()->getColumnValues($attr)));
        }

        $timezoneLocal = new DateTimeZone(Mage::app()->getStore()->getConfig(Mage_Core_Model_Locale::XML_PATH_DEFAULT_TIMEZONE));

        $period = $this->getDataHelper()->getParam('period');
        $dateRange = Mage::getResourceModel('reports/order_collection')
            ->getDateRange($period, null, null, true);
        [$dateStart, $dateEnd] = $dateRange;

        // Convert to DateTimeImmutable to prevent mutation of original objects
        $dateStart = DateTimeImmutable::createFromInterface($dateStart)->setTimezone($timezoneLocal);
        $dateEnd = DateTimeImmutable::createFromInterface($dateEnd)->setTimezone($timezoneLocal);

        $d = '';
        $dates = [];
        $datas = [];

        while ($dateStart < $dateEnd) {
            switch ($period) {
                case '24h':
                    $d = $dateStart->format('Y-m-d H:00');
                    $dateStart = $dateStart->modify('+1 hour');
                    break;
                case '7d':
                case '1m':
                    $d = $dateStart->format(Mage_Core_Model_Locale::DATE_FORMAT);
                    $dateStart = $dateStart->modify('+1 day');
                    break;
                case '3m':
                case '6m':
                    // For 3m/6m, the database groups by month (Y-m format)
                    // We need to match that format and skip to next month
                    $d = $dateStart->format('Y-m');
                    $dateStart = $dateStart->modify('+1 month');
                    break;
                case '1y':
                case '2y':
                    $d = $dateStart->format('Y-m');
                    $dateStart = $dateStart->modify('+1 month');
                    break;
            }
            foreach (array_keys($this->getAllSeries()) as $index) {
                if (in_array($d, $this->_axisLabels['x'])) {
                    $datas[$index][] = (float) array_shift($this->_allSeries[$index]);
                } else {
                    $datas[$index][] = 0.0;
                }
            }
            $dates[] = $d;
        }

        $this->_axisLabels['x'] = $dates;
        $this->_allSeries = $datas;

        $monthFormatter = null;
        foreach ($this->_axisLabels['x'] as $_index => $_label) {
            if ($_label === '') {
                continue;
            }
            switch ($period) {
                case '24h':
                    $dateTime = DateTime::createFromFormat('Y-m-d H:00', $_label) ?: new DateTime($_label);
                    $this->_axisLabels['x'][$_index] = $this->formatTime($dateTime, 'short');
                    break;
                case '7d':
                case '1m':
                    $this->_axisLabels['x'][$_index] = $this->formatDate(
                        DateTime::createFromFormat(Mage_Core_Model_Locale::DATE_FORMAT, $_label) ?: new DateTime($_label),
                    );
                    break;
                case '1y':
                case '2y':
                    $localeCode = Mage::app()->getLocale()->getLocaleCode();
                    $monthFormatter ??= new IntlDateFormatter(
                        $localeCode,
                        IntlDateFormatter::NONE,
                        IntlDateFormatter::NONE,
                        null,
                        null,
                        new IntlDatePatternGenerator($localeCode)->getBestPattern('yyyyMM') ?: 'MM/yyyy',
                    );
                    $this->_axisLabels['x'][$_index] = $monthFormatter->format(strtotime($_label)) ?: $_label;
                    break;
            }
        }
    }

    /**
     * Get the values of each attribute in the collection rows, with negative values set to 0
     *
     * @param list<string> $attributes
     * @return array<string, list<float>>
     */
    protected function getRowsData(array $attributes): array
    {
        $items = $this->getCollection()->getItems();
        $options = [];
        foreach ($items as $item) {
            foreach ($attributes as $attr) {
                $options[$attr][] = max(0.0, (float) $item->getData($attr));
            }
        }
        return $options;
    }

    /**
     * @param list<string> $labels
     */
    public function setAxisLabels(string $axis, array $labels): void
    {
        $this->_axisLabels[$axis] = $labels;
    }

    /**
     * Set html id
     *
     * @param string $htmlId
     */
    public function setHtmlId($htmlId): void
    {
        $this->_htmlId = $htmlId;
    }

    /**
     * Get html id
     *
     * @return string
     */
    #[\Override]
    public function getHtmlId()
    {
        return $this->_htmlId;
    }

    /**
     * Return chart width
     *
     * @return string
     */
    protected function getWidth()
    {
        return $this->_width;
    }

    /**
     * Return chart height
     *
     * @return string
     */
    protected function getHeight()
    {
        return $this->_height;
    }

    /**
     * Prepare chart data
     *
     * @throws Exception
     */
    #[\Override]
    protected function _prepareData(): void
    {
        foreach (['store', 'website', 'group'] as $name) {
            $value = $this->getRequest()->getParam($name);
            $this->getDataHelper()->setParam($name, is_string($value) ? $value : null);
        }

        /** @var Mage_Adminhtml_Helper_Dashboard_Data $helper */
        $helper = $this->helper('adminhtml/dashboard_data');
        $availablePeriods = array_keys($helper->getDatePeriods());
        $period = $this->getRequest()->getParam('period');

        $this->getDataHelper()->setParam(
            'period',
            ($period && in_array($period, $availablePeriods)) ? $period : '24h',
        );
    }
}
