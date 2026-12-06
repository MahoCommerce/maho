<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * Adminhtml report grid block
 *
 * @package    Mage_Adminhtml
 *
 * @method Mage_Reports_Model_Resource_Report_Collection getCollection()
 * @phpstan-import-type StringTree from \Maho\Simplexml\Element
 */
class Mage_Adminhtml_Block_Report_Grid extends Mage_Adminhtml_Block_Widget_Grid
{
    /**
     * @var bool
     */
    protected $_storeSwitcherVisibility = true;

    /**
     * @var bool
     */
    protected $_dateFilterVisibility = true;

    /**
     * @var bool
     */
    protected $_exportVisibility = true;

    /**
     * @var bool
     */
    protected $_subtotalVisibility = false;

    /**
     * The raw request value of each report filter
     *
     * @var array<string, StringTree|string>
     */
    protected array $_filters = [];

    /**
     * @var array<string, string>
     */
    protected array $_defaultFilters = [
        'report_from' => '',
        'report_to' => '',
        'report_period' => 'day',
    ];

    /**
     * @var int
     */
    protected $_subReportSize = 5;

    protected ?\Maho\DataObject $_grandTotals = null;

    /**
     * @var list<string>
     */
    protected array $_errors = [];

    /**
     * stores current currency code
     */
    protected ?string $_currentCurrencyCode = null;

    /**
     * @var Mage_Core_Model_Locale
     */
    protected $_locale;

    /**
     * @var array<string, StringTree|string>|null
     */
    protected ?array $_filterValues = null;

    /**
     * Mage_Adminhtml_Block_Report_Grid constructor.
     */
    public function __construct()
    {
        parent::__construct();
        $this->setFilterVisibility(false);
        $this->setPagerVisibility(false);
        $this->setTemplate('report/grid.phtml');
        $this->setUseAjax(false);
        $this->setCountTotals(true);
    }

    /**
     * @return $this
     */
    #[\Override]
    protected function _prepareLayout(): static
    {
        $this->setChild(
            'store_switcher',
            $this->getLayout()->createBlock('adminhtml/store_switcher')
                ->setUseConfirm(false)
                ->setSwitchUrl($this->getUrl('*/*/*', ['store' => null]))
                ->setTemplate('report/store/switcher.phtml'),
        );

        $this->setChild(
            'refresh_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label'     => Mage::helper('adminhtml')->__('Refresh'),
                    'onclick'   => $this->getRefreshButtonCallback(),
                    'class'   => 'task',
                ]),
        );
        parent::_prepareLayout();
        return $this;
    }

    #[\Override]
    protected function _prepareColumns()
    {
        foreach ($this->_columns as $_column) {
            $_column->setSortable(false);
        }

        return parent::_prepareColumns();
    }

    /**
     * @return $this
     */
    #[\Override]
    protected function _prepareCollection(): static
    {
        $filter = $this->getParam($this->getVarNameFilter());

        $filter ??= $this->_defaultFilter;

        if (is_string($filter)) {
            $data = [];
            $filter = base64_decode($filter);
            parse_str(urldecode($filter), $data);

            if (!isset($data['report_from'])) {
                // getting all reports from 2001 year
                $date = new DateTime('2001-01-01');
                $data['report_from'] = $date->format($this->getLocale()->getDateFormat('short'));
            }

            if (!isset($data['report_to'])) {
                // getting all reports from 2001 year
                $date = new DateTime();
                $data['report_to'] = $date->format($this->getLocale()->getDateFormat('short'));
            }

            $this->_setFilterValues($data);
        } elseif ($filter && is_array($filter)) {
            $this->_setFilterValues($filter);
        } elseif (count($this->_defaultFilter)) {
            $this->_setFilterValues($this->_defaultFilter);
        }
        /** @var Mage_Reports_Model_Resource_Report_Collection $collection */
        $collection = Mage::getResourceModel('reports/report_collection');

        $period = $this->getFilter('report_period');
        $collection->setPeriod(is_string($period) ? $period : '');

        if ($this->getFilter('report_from') && $this->getFilter('report_to')) {
            /**
             * Validate from and to date
             */
            try {
                // Use the same format that was used to write the data (locale-specific short date format)
                $shortDateFormat = $this->getLocale()->getDateFormat('short');
                $fromValue = $this->getFilter('report_from');
                $from = DateTime::createFromFormat($shortDateFormat, $fromValue) ?: new DateTime($fromValue);
                $toValue = $this->getFilter('report_to');
                $to = DateTime::createFromFormat($shortDateFormat, $toValue) ?: new DateTime($toValue);

                $collection->setInterval($from, $to);
            } catch (Exception) {
                $this->_errors[] = Mage::helper('reports')->__('Invalid date specified.');
            }
        }

        /**
         * Getting and saving store ids for website & group
         */
        $storeIds = [];
        if ($this->getRequest()->getParam('store')) {
            $storeIds = [$this->getParam('store')];
        } elseif ($this->getRequest()->getParam('website')) {
            $storeIds = Mage::app()->getWebsite($this->getRequest()->getParam('website'))->getStoreIds();
        } elseif ($this->getRequest()->getParam('group')) {
            $storeIds = Mage::app()->getGroup($this->getRequest()->getParam('group'))->getStoreIds();
        }

        // By default storeIds array contains only allowed stores
        $allowedStoreIds = array_keys(Mage::app()->getStores());
        // And then array_intersect with post data for prevent unauthorized stores reports
        $storeIds = array_intersect($allowedStoreIds, $storeIds);
        // If selected all websites or unauthorized stores use only allowed
        if (empty($storeIds)) {
            $storeIds = $allowedStoreIds;
        }
        // reset array keys
        $storeIds = array_values($storeIds);

        $collection->setStoreIds($storeIds);

        if ($this->getSubReportSize() !== null) {
            $collection->setPageSize($this->getSubReportSize());
        }

        $this->setCollection($collection);

        Mage::dispatchEvent(
            'adminhtml_widget_grid_filter_collection',
            ['collection' => $this->getCollection(), 'filter_values' => $this->_filterValues],
        );

        return $this;
    }

    #[\Override]
    protected function _setFilterValues(array $data): static
    {
        foreach (array_keys($data) as $name) {
            $this->setFilter((string) $name, $data[$name]);
        }
        return $this;
    }

    /**
     * Set visibility of store switcher
     *
     * @param bool $visible
     */
    public function setStoreSwitcherVisibility($visible = true): void
    {
        $this->_storeSwitcherVisibility = $visible;
    }

    /**
     * Return visibility of store switcher
     *
     * @return bool
     */
    public function getStoreSwitcherVisibility()
    {
        return $this->_storeSwitcherVisibility;
    }

    /**
     * Return store switcher html
     *
     * @return string
     */
    public function getStoreSwitcherHtml()
    {
        return $this->getChildHtml('store_switcher');
    }

    /**
     * Set visibility of date filter
     *
     * @param bool $visible
     */
    public function setDateFilterVisibility($visible = true): void
    {
        $this->_dateFilterVisibility = $visible;
    }

    /**
     * Return visibility of date filter
     *
     * @return bool
     */
    public function getDateFilterVisibility()
    {
        return $this->_dateFilterVisibility;
    }

    /**
     * Set visibility of export action
     *
     * @param bool $visible
     */
    public function setExportVisibility($visible = true): void
    {
        $this->_exportVisibility = $visible;
    }

    /**
     * Return visibility of export action
     *
     * @return bool
     */
    public function getExportVisibility()
    {
        return $this->_exportVisibility;
    }

    /**
     * Set visibility of subtotals
     *
     * @param bool $visible
     */
    public function setSubtotalVisibility($visible = true): void
    {
        $this->_subtotalVisibility = $visible;
    }

    /**
     * Return visibility of subtotals
     *
     * @return bool
     */
    public function getSubtotalVisibility()
    {
        return $this->_subtotalVisibility;
    }

    /**
     * @return array<string, string>
     */
    public function getPeriods(): array
    {
        return $this->getCollection()->getPeriods();
    }

    public function getDateFormat(): string
    {
        return $this->getLocale()->getDateFormat(Mage_Core_Model_Locale::FORMAT_TYPE_SHORT);
    }

    public function getRefreshButtonHtml(): string
    {
        return $this->getChildHtml('refresh_button');
    }

    /**
     * @param StringTree|string $value
     */
    public function setFilter(string $name, array|string $value): void
    {
        if ($name) {
            $this->_filters[$name] = $value;
        }
    }

    /**
     * @return StringTree|string
     */
    public function getFilter(string $name): array|string
    {
        return $this->_filters[$name] ?? (($this->getRequest()->getParam($name))
                ? htmlspecialchars($this->getRequest()->getParam($name)) : '');
    }

    public function setSubReportSize(?int $size): void
    {
        $this->_subReportSize = $size;
    }

    public function getSubReportSize(): ?int
    {
        return $this->_subReportSize;
    }

    /**
     * Retrieve locale
     *
     * @return Mage_Core_Model_Locale
     */
    public function getLocale()
    {
        if (!$this->_locale) {
            $this->_locale = Mage::app()->getLocale();
        }
        return $this->_locale;
    }

    /**
     * Add new export type to grid
     *
     * @param   string $url
     * @param   string $label
     * @return $this
     */
    #[\Override]
    public function addExportType($url, $label): static
    {
        $this->_exportTypes[] = new \Maho\DataObject(
            [
                'url'   => $this->getUrl(
                    $url,
                    [
                        '_current' => true,
                        'filter' => $this->getParam($this->getVarNameFilter()),
                    ],
                ),
                'label' => $label,
            ],
        );
        return $this;
    }

    public function getReport(?string $from, ?string $to): \Maho\Data\Collection
    {
        if ($from == '') {
            $from = $this->getFilter('report_from');
        }
        if ($to == '') {
            $to = $this->getFilter('report_to');
        }
        $totalObj = Mage::getModel('reports/totals');
        $this->setTotals($totalObj->countTotals($this, $from, $to));
        $this->addGrandTotals($this->getTotals());
        return $this->getCollection()->getReport($from, $to);
    }

    public function addGrandTotals(\Maho\DataObject $total): void
    {
        $totalData = $total->getData();
        foreach ($totalData as $key => $value) {
            $_column = $this->getColumn($key);
            if ($_column->getTotal() != '') {
                $this->getGrandTotals()->setData($key, $this->getGrandTotals()->getData($key) + $value);
            }
        }
        /*
         * recalculate totals if we have average
         */
        foreach ($this->getColumns() as $key => $_column) {
            if ($_column->hasTotal() && str_contains((string) $_column->getTotal(), '/')) {
                [$t1, $t2] = explode('/', $_column->getTotal());
                if ($this->getGrandTotals()->getData($t2) != 0) {
                    $this->getGrandTotals()->setData(
                        $key,
                        (float) $this->getGrandTotals()->getData($t1) / $this->getGrandTotals()->getData($t2),
                    );
                }
            }
        }
    }

    public function getGrandTotals(): \Maho\DataObject
    {
        if (!$this->_grandTotals) {
            $this->_grandTotals = new \Maho\DataObject();
        }
        return $this->_grandTotals;
    }

    public function getPeriodText(): string
    {
        return $this->__('Period');
    }

    /**
     * Retrieve grid as CSV
     *
     * @throws Exception
     */
    #[\Override]
    public function getCsv(int $limit = 0): string
    {
        $csv = '';
        $count = 0;
        $this->_prepareGrid();

        $data = ['"' . $this->__('Period') . '"'];
        foreach ($this->_columns as $column) {
            if (!$column->getIsSystem()) {
                $data[] = '"' . $column->getHeader() . '"';
            }
        }
        $csv .= implode(',', $data) . "\n";

        foreach ($this->getCollection()->getIntervals() as $_index => $_item) {
            $report = $this->getReport($_item['start'], $_item['end']);
            foreach ($report as $_subIndex => $_subItem) {
                $data = ['"' . $_index . '"'];
                foreach ($this->_columns as $column) {
                    if (!$column->getIsSystem()) {
                        $data[] = '"' . str_replace(
                            ['"', '\\'],
                            ['""', '\\\\'],
                            $column->getRowField($_subItem),
                        ) . '"';
                    }
                }
                $csv .= implode(',', $data) . "\n";
                $count++;
                if (($limit > 0) && ($count > $limit)) {
                    exit('Too many results');
                }
            }
            if ($this->getCountTotals() && $this->getSubtotalVisibility()) {
                $data = ['"' . $_index . '"'];
                $j = 0;
                foreach ($this->_columns as $column) {
                    $j++;
                    if (!$column->getIsSystem()) {
                        $data[] = ($j == 1)
                                ? '"' . $this->__('Subtotal') . '"'
                                : '"' . str_replace('"', '""', $column->getRowField($this->getTotals())) . '"';
                    }
                }
                $csv .= implode(',', $data) . "\n";
            }
        }

        if ($this->getCountTotals()) {
            $data = ['"' . $this->__('Total') . '"'];
            foreach ($this->_columns as $column) {
                if (!$column->getIsSystem()) {
                    $data[] = '"' . str_replace('"', '""', $column->getRowField($this->getGrandTotals())) . '"';
                }
            }
            $csv .= implode(',', $data) . "\n";
        }

        return $csv;
    }

    /**
     * Retrieve grid as Excel Xml
     *
     * @throws Exception
     */
    #[\Override]
    public function getExcel(string $fileName = '', int $limit = 0): string
    {
        $this->_prepareGrid();

        $count = 0;
        $data = [];
        $row = [$this->__('Period')];
        foreach ($this->_columns as $column) {
            if (!$column->getIsSystem()) {
                $row[] = $column->getHeader();
            }
        }
        $data[] = $row;

        foreach ($this->getCollection()->getIntervals() as $_index => $_item) {
            $report = $this->getReport($_item['start'], $_item['end']);
            foreach ($report as $_subIndex => $_subItem) {
                $row = [$_index];
                foreach ($this->_columns as $column) {
                    if (!$column->getIsSystem()) {
                        $row[] = $column->getRowField($_subItem);
                    }
                }
                $data[] = $row;
                $count++;
                if (($limit > 0) && ($count > $limit)) {
                    exit('Too many results');
                }
            }
            if ($this->getCountTotals() && $this->getSubtotalVisibility()) {
                $row = [$_index];
                $j = 0;
                foreach ($this->_columns as $column) {
                    $j++;
                    if (!$column->getIsSystem()) {
                        $row[] = ($j == 1) ? $this->__('Subtotal') : $column->getRowField($this->getTotals());
                    }
                }
                $data[] = $row;
            }
        }

        if ($this->getCountTotals()) {
            $row = [$this->__('Total')];
            foreach ($this->_columns as $column) {
                if (!$column->getIsSystem()) {
                    $row[] = $column->getRowField($this->getGrandTotals());
                }
            }
            $data[] = $row;
        }

        $xmlObj = new \Maho\Convert\Parser\Xml\Excel();
        $xmlObj->setVar('single_sheet', $fileName);
        $xmlObj->setData($data);
        $xmlObj->unparse();

        return $xmlObj->getData();
    }

    /**
     * @return string
     */
    public function getSubtotalText()
    {
        return $this->__('Subtotal');
    }

    /**
     * @return string
     */
    public function getTotalText()
    {
        return $this->__('Total');
    }

    /**
     * @return string
     */
    #[\Override]
    public function getEmptyText()
    {
        return $this->__('No records found for this period.');
    }

    #[\Override]
    public function getCountTotals(): bool
    {
        $totals = $this->getGrandTotals()->getData();
        if (parent::getCountTotals() && count($totals)) {
            return true;
        }
        return false;
    }

    /**
     * onlick event for refresh button to show alert if fields are empty
     */
    public function getRefreshButtonCallback(): string
    {
        return "{$this->getJsObjectName()}.doFilter();";
    }

    /**
     * Retrieve errors
     *
     * @return list<string>
     */
    public function getErrors(): array
    {
        return $this->_errors;
    }

    /**
     * Retrieve correct currency code for select website, store, group
     *
     * @return string
     */
    public function getCurrentCurrencyCode()
    {
        if (is_null($this->_currentCurrencyCode)) {
            if ($this->getRequest()->getParam('store')) {
                $store = $this->getRequest()->getParam('store');
                $this->_currentCurrencyCode = Mage::app()->getStore($store)->getBaseCurrencyCode();
            } elseif ($this->getRequest()->getParam('website')) {
                $website = $this->getRequest()->getParam('website');
                $this->_currentCurrencyCode = Mage::app()->getWebsite($website)->getBaseCurrencyCode();
            } elseif ($this->getRequest()->getParam('group')) {
                $group = $this->getRequest()->getParam('group');
                $this->_currentCurrencyCode =  Mage::app()->getGroup($group)->getWebsite()->getBaseCurrencyCode();
            } else {
                $this->_currentCurrencyCode = Mage::app()->getStore()->getBaseCurrencyCode();
            }
        }
        return $this->_currentCurrencyCode;
    }

    /**
     * Get currency rate (base to given currency)
     *
     * @param string|Mage_Directory_Model_Currency $toCurrency
     */
    public function getRate($toCurrency): ?float
    {
        return Mage::helper('directory')->getRate(
            Mage::app()->getStore()->getBaseCurrencyCode(),
            $toCurrency instanceof Mage_Directory_Model_Currency ? (string) $toCurrency->getCode() : (string) $toCurrency,
        );
    }
}
