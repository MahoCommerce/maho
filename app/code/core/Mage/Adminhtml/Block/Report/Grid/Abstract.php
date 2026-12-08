<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @template TCollection of Mage_Reports_Model_Resource_Report_Collection_Abstract = Mage_Sales_Model_Resource_Report_Collection_Abstract
 * @phpstan-import-type GridColumnData from Mage_Adminhtml_Block_Widget_Grid_Column
 */
class Mage_Adminhtml_Block_Report_Grid_Abstract extends Mage_Adminhtml_Block_Widget_Grid
{
    protected string $_resourceCollectionName  = '';

    protected ?string $_currentCurrencyCode     = null;

    /**
     * @var list<string>
     */
    protected array $_storeIds = [];

    /**
     * The aggregate SQL expression of each column ID that has a total
     *
     * @var array<string, string>|null
     */
    protected ?array $_aggregatedColumns = null;

    /**
     * Column for grid to be grouped by
     */
    protected ?string $_columnGroupBy = null;

    /**
     * Mage_Adminhtml_Block_Report_Grid_Abstract constructor.
     */
    public function __construct()
    {
        parent::__construct();
        $this->setFilterVisibility(false);
        $this->setPagerVisibility(false);
        $this->setUseAjax(false);
        if (isset($this->_columnGroupBy)) {
            $this->isColumnGrouped($this->_columnGroupBy, true);
        }
        $this->setEmptyCellLabel(Mage::helper('adminhtml')->__('No records found for this period.'));
    }

    public function getResourceCollectionName(): string
    {
        return $this->_resourceCollectionName;
    }

    #[\Override]
    public function getCollection(): \Maho\Data\Collection
    {
        return $this->_collection ??= Mage::getModel('reports/grouped_collection');
    }

    /**
     * @return array<string, string>
     */
    protected function _getAggregatedColumns(): array
    {
        if (is_null($this->_aggregatedColumns)) {
            $this->_aggregatedColumns = [];
            foreach ($this->getColumns() as $column) {
                if ($column->hasTotal()) {
                    $this->_aggregatedColumns[$column->getId()] = "{$column->getTotal()}({$column->getIndex()})";
                }
            }
        }
        return $this->_aggregatedColumns;
    }

    /**
     * Add column to grid
     * Overridden to add support for visibility_filter column option
     * It stands for conditional visibility of the column depending on filter field values
     * Value of visibility_filter supports (filter_field_name => filter_field_value) pairs
     *
     * @param GridColumnData $column
     */
    #[\Override]
    public function addColumn(string $columnId, array $column): static
    {
        if (array_key_exists('visibility_filter', $column)) {
            $filterData = $this->getFilterData();
            $visibilityFilter = $column['visibility_filter'];
            if (!is_array($visibilityFilter)) {
                $visibilityFilter = [$visibilityFilter];
            }
            foreach ($visibilityFilter as $k => $v) {
                if (is_int($k)) {
                    $filterFieldId = $v;
                    $filterFieldValue = true;
                } else {
                    $filterFieldId = $k;
                    $filterFieldValue = $v;
                }
                if (!$filterData->hasData($filterFieldId)
                    || $filterData->getData($filterFieldId) != $filterFieldValue
                ) {
                    return $this;  // don't add column
                }
            }
        }
        return parent::addColumn($columnId, $column);
    }

    /**
     * Get allowed store ids array intersected with selected scope in store switcher
     *
     * @return list<int>
     */
    protected function _getStoreIds(): array
    {
        $filterData = $this->getFilterData();
        if ($filterData) {
            $storeIds = explode(',', (string) $filterData->getData('store_ids'));
        } else {
            $storeIds = [];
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

        return $storeIds;
    }

    #[\Override]
    protected function _prepareCollection(): static
    {
        $filterData = $this->getFilterData();

        if ($filterData->getData('from') == null || $filterData->getData('to') == null) {
            $this->setCountTotals(false);
            $this->setCountSubTotals(false);
            return parent::_prepareCollection();
        }

        $storeIds = $this->_getStoreIds();

        /** @var Mage_Sales_Model_Resource_Report_Collection_Abstract $resourceCollection */
        $resourceCollection = Mage::getResourceModel($this->getResourceCollectionName());
        $resourceCollection
            ->setPeriod($filterData->getData('period_type'))
            ->setDateRange($filterData->getData('from', null), $filterData->getData('to', null))
            ->addStoreFilter($storeIds)
            ->setAggregatedColumns($this->_getAggregatedColumns());

        $this->_addOrderStatusFilter($resourceCollection, $filterData);
        $this->_addCustomFilter($resourceCollection, $filterData);

        if ($this->_isExport) {
            $this->setCollection($resourceCollection);
            return $this;
        }

        $groupedCollection = Mage::getModel('reports/grouped_collection');
        $this->setCollection($groupedCollection);

        if ($filterData->getData('show_empty_rows', false)) {
            Mage::helper('reports')->prepareIntervalsCollection(
                $groupedCollection,
                $filterData->getData('from', null),
                $filterData->getData('to', null),
                $filterData->getData('period_type'),
            );
        }

        if ($this->getCountSubTotals()) {
            $this->getSubTotals();
        }

        if ($this->getCountTotals()) {
            /** @var Mage_Sales_Model_Resource_Report_Collection_Abstract $totalsCollection */
            $totalsCollection = Mage::getResourceModel($this->getResourceCollectionName());
            $totalsCollection
                ->setPeriod($filterData->getData('period_type'))
                ->setDateRange($filterData->getData('from', null), $filterData->getData('to', null))
                ->addStoreFilter($storeIds)
                ->setAggregatedColumns($this->_getAggregatedColumns())
                ->isTotals(true);

            $this->_addOrderStatusFilter($totalsCollection, $filterData);
            $this->_addCustomFilter($totalsCollection, $filterData);

            foreach ($totalsCollection as $item) {
                $this->setTotals($item);
                break;
            }
        }

        $groupedCollection->setColumnGroupBy($this->_columnGroupBy);
        $groupedCollection->setResourceCollection($resourceCollection);

        return parent::_prepareCollection();
    }

    #[\Override]
    public function getCountTotals(): bool
    {
        if (!$this->getTotals()) {
            $filterData = $this->getFilterData();
            /** @var Mage_Sales_Model_Resource_Report_Collection_Abstract $totalsCollection */
            $totalsCollection = Mage::getResourceModel($this->getResourceCollectionName());
            $totalsCollection
                ->setPeriod($filterData->getData('period_type'))
                ->setDateRange($filterData->getData('from', null), $filterData->getData('to', null))
                ->addStoreFilter($this->_getStoreIds())
                ->setAggregatedColumns($this->_getAggregatedColumns())
                ->isTotals(true);

            $this->_addOrderStatusFilter($totalsCollection, $filterData);
            $this->_addCustomFilter($totalsCollection, $filterData);

            if (count($totalsCollection->getItems()) < 1 || !$filterData->getData('from')) {
                $this->setTotals(new \Maho\DataObject());
            } else {
                foreach ($totalsCollection->getItems() as $item) {
                    $this->setTotals($item);
                    break;
                }
            }
        }
        return parent::getCountTotals();
    }

    #[\Override]
    public function getSubTotals(): array
    {
        $filterData = $this->getFilterData();
        /** @var Mage_Sales_Model_Resource_Report_Collection_Abstract $subTotalsCollection */
        $subTotalsCollection = Mage::getResourceModel($this->getResourceCollectionName());
        $subTotalsCollection
            ->setPeriod($filterData->getData('period_type'))
            ->setDateRange($filterData->getData('from', null), $filterData->getData('to', null))
            ->addStoreFilter($this->_getStoreIds())
            ->setAggregatedColumns($this->_getAggregatedColumns())
            ->isSubTotals(true);

        $this->_addOrderStatusFilter($subTotalsCollection, $filterData);
        $this->_addCustomFilter($subTotalsCollection, $filterData);

        $this->setSubTotals($subTotalsCollection->getItems());
        return parent::getSubTotals();
    }

    /**
     * @param list<string> $storeIds
     */
    public function setStoreIds(array $storeIds): static
    {
        $this->_storeIds = $storeIds;
        return $this;
    }

    public function getCurrentCurrencyCode(): ?string
    {
        $this->_currentCurrencyCode ??= (count($this->_storeIds) > 0)
            ? Mage::app()->getStore(array_shift($this->_storeIds))->getBaseCurrencyCode()
            : Mage::app()->getStore()->getBaseCurrencyCode();
        return $this->_currentCurrencyCode;
    }

    /**
     * Get currency rate (base to given currency)
     *
     * @param string|Mage_Directory_Model_Currency $toCurrency
     */
    public function getRate(Mage_Directory_Model_Currency|string|null $toCurrency): ?float
    {
        return Mage::helper('directory')->getRate(
            Mage::app()->getStore()->getBaseCurrencyCode(),
            $toCurrency instanceof Mage_Directory_Model_Currency ? (string) $toCurrency->getCode() : (string) $toCurrency,
        );
    }

    /**
     * Add order status filter
     *
     * @param TCollection $collection
     */
    protected function _addOrderStatusFilter(Mage_Reports_Model_Resource_Report_Collection_Abstract $collection, ?Maho\DataObject $filterData): static
    {
        if ($collection instanceof Mage_Sales_Model_Resource_Report_Collection_Abstract) {
            $collection->addOrderStatusFilter($filterData?->getData('order_statuses'));
        }
        return $this;
    }

    /**
     * Adds custom filter to resource collection
     * Can be overridden in child classes if custom filter needed
     *
     * @param TCollection $collection
     * @param \Maho\DataObject $filterData
     * @return $this
     */
    protected function _addCustomFilter(Mage_Reports_Model_Resource_Report_Collection_Abstract $collection, ?Maho\DataObject $filterData): static
    {
        return $this;
    }
}
