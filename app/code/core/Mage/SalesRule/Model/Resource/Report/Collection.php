<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_SalesRule
 */

class Mage_SalesRule_Model_Resource_Report_Collection extends Mage_Sales_Model_Resource_Report_Collection_Abstract
{
    /**
     * Period format for report (day, month, year)
     *
     * @var Maho\Db\Expr
     */
    protected $_periodFormat;

    /**
     * Aggregated Data Table
     *
     * @var string
     */
    protected $_aggregationTable = 'salesrule/coupon_aggregated';

    /**
     * array of columns that should be aggregated
     *
     * @var array<int|string, string|\Maho\Db\Expr>
     */
    protected array $_selectedColumns = [];

    /**
     * The positions in getUniqRulesNamesList() of the rules to show
     *
     * @var array<int>|null
     */
    protected ?array $_rulesIdsFilter = null;

    private bool $isConstructed = false;

    /**
     * Initialize custom resource model
     */
    public function __construct()
    {
        parent::__construct(Mage::getResourceModel('sales/report')->init($this->_aggregationTable));
        $this->isConstructed = true;
        $this->setModel('adminhtml/report_item');
    }

    /**
     * collect columns for collection
     *
     * @return array<int|string, string|\Maho\Db\Expr>
     */
    protected function _getSelectedColumns(): array
    {
        $adapter = $this->getConnection();
        if ($this->_period == 'month') {
            $this->_periodFormat = $adapter->getDateFormatSql('period', '%Y-%m');
        } elseif ($this->_period == 'year') {
            $this->_periodFormat
                = $adapter->getDateExtractSql('period', Maho\Db\Adapter\AdapterInterface::INTERVAL_YEAR);
        } else {
            $this->_periodFormat = $adapter->getDateFormatSql('period', '%Y-%m-%d');
        }

        if (!$this->isTotals() && !$this->isSubTotals()) {
            $this->_selectedColumns = [
                'period'                  => $this->_periodFormat,
                'coupon_code',
                'rule_name'               => 'MAX(rule_name)',
                'coupon_uses'             => 'SUM(coupon_uses)',
                'subtotal_amount'         => 'SUM(subtotal_amount)',
                'discount_amount'         => 'SUM(discount_amount)',
                'total_amount'            => 'SUM(total_amount)',
                'subtotal_amount_actual'  => 'SUM(subtotal_amount_actual)',
                'discount_amount_actual'  => 'SUM(discount_amount_actual)',
                'total_amount_actual'     => 'SUM(total_amount_actual)',
            ];
        }

        if ($this->isTotals()) {
            $this->_selectedColumns = $this->getAggregatedColumns();
        }

        if ($this->isSubTotals()) {
            $this->_selectedColumns
                = $this->getAggregatedColumns()
                    + ['period' => $this->_periodFormat];
        }

        return $this->_selectedColumns;
    }

    /**
     * Add selected data
     *
     * @return $this
     */
    #[\Override]
    protected function _initSelect(): static
    {
        // The parent constructor calls this method before the caller sets the period and the filters
        if (!$this->isConstructed) {
            return $this;
        }

        $this->getSelect()->from($this->getResource()->getMainTable(), $this->_getSelectedColumns());
        if ($this->isSubTotals()) {
            $this->getSelect()->group($this->_periodFormat);
        } elseif (!$this->isTotals()) {
            $this->getSelect()->group([
                $this->_periodFormat,
                'coupon_code',
            ]);
        }

        return $this;
    }

    /**
     * Add filtering by rules ids
     *
     * @param array<int> $rulesList The positions in getUniqRulesNamesList() of the rules to show
     */
    public function addRuleFilter(array $rulesList): static
    {
        $this->_rulesIdsFilter = $rulesList;
        return $this;
    }

    /**
     * Apply filtering by rules ids
     *
     * @return $this
     */
    protected function _applyRulesFilter(): static
    {
        if (empty($this->_rulesIdsFilter)) {
            return $this;
        }

        $rulesList = Mage::getResourceModel('salesrule/report_rule')->getUniqRulesNamesList();

        $rulesFilterSqlParts = [];

        foreach ($this->_rulesIdsFilter as $ruleId) {
            if (!isset($rulesList[$ruleId])) {
                continue;
            }
            $ruleName = $rulesList[$ruleId];
            $rulesFilterSqlParts[] = $this->getConnection()->quoteInto('rule_name = ?', $ruleName);
        }

        if (!empty($rulesFilterSqlParts)) {
            $this->getSelect()->where(implode(' OR ', $rulesFilterSqlParts));
        }

        return $this;
    }

    /**
     * Apply collection custom filter
     *
     * @return $this
     */
    #[\Override]
    protected function _applyCustomFilter(): static
    {
        $this->_applyRulesFilter();
        return parent::_applyCustomFilter();
    }
}
