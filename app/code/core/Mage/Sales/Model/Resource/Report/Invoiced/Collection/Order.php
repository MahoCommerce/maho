<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

class Mage_Sales_Model_Resource_Report_Invoiced_Collection_Order extends Mage_Sales_Model_Resource_Report_Collection_Abstract
{
    /**
     * Period format
     *
     * @var Maho\Db\Expr
     */
    protected $_periodFormat;

    /**
     * Columns for select
     *
     * @var array<string, string|\Maho\Db\Expr>
     */
    protected array $_selectedColumns = [];

    protected string $_aggregationTable = 'sales/invoiced_aggregated_order';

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
     * Retrieve columns for select
     *
     * @return array<string, string|\Maho\Db\Expr>
     */
    protected function _getSelectedColumns(): array
    {
        $adapter = $this->getConnection();
        if ($this->_period == 'month') {
            $this->_periodFormat = $adapter->getDateFormatSql('period', '%Y-%m');
        } elseif ($this->_period == 'year') {
            $this->_periodFormat = $adapter->getDateExtractSql('period', Maho\Db\Adapter\AdapterInterface::INTERVAL_YEAR);
        } else {
            $this->_periodFormat = $adapter->getDateFormatSql('period', '%Y-%m-%d');
        }

        if (!$this->isTotals()) {
            $this->_selectedColumns = [
                'period'                => $this->_periodFormat,
                'orders_count'          => 'SUM(orders_count)',
                'orders_invoiced'       => 'SUM(orders_invoiced)',
                'invoiced'              => 'SUM(invoiced)',
                'invoiced_captured'     => 'SUM(invoiced_captured)',
                'invoiced_not_captured' => 'SUM(invoiced_not_captured)',
            ];
        }

        if ($this->isTotals()) {
            $this->_selectedColumns = $this->getAggregatedColumns();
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
        if (!$this->isTotals()) {
            $this->getSelect()->group($this->_periodFormat);
            $this->getSelect()->having('orders_count > 0');
        }
        return $this;
    }
}
