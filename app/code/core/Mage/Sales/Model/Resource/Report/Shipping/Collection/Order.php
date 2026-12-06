<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

class Mage_Sales_Model_Resource_Report_Shipping_Collection_Order extends Mage_Sales_Model_Resource_Report_Collection_Abstract
{
    /**
     * Period format
     *
     * @var Maho\Db\Expr
     */
    protected $_periodFormat;

    /**
     * Selected columns
     *
     * @var array<string, string|\Maho\Db\Expr>
     */
    protected array $_selectedColumns = [];

    protected string $_aggregationTable = 'sales/shipping_aggregated_order';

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
     * Get selected columns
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

        if (!$this->isTotals() && !$this->isSubTotals()) {
            $this->_selectedColumns = [
                'period'                => $this->_periodFormat,
                'shipping_description'  => 'shipping_description',
                'orders_count'          => 'SUM(orders_count)',
                'total_shipping'        => 'SUM(total_shipping)',
                'total_shipping_actual' => 'SUM(total_shipping_actual)',
            ];
        }

        if ($this->isTotals()) {
            $this->_selectedColumns = $this->getAggregatedColumns();
        }

        if ($this->isSubTotals()) {
            $this->_selectedColumns = $this->getAggregatedColumns() + ['period' => $this->_periodFormat];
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

        $this->getSelect()->from(
            $this->getResource()->getMainTable(),
            $this->_getSelectedColumns(),
        );

        if (!$this->isTotals() && !$this->isSubTotals()) {
            $this->getSelect()->group([
                $this->_periodFormat,
                'shipping_description',
            ]);
        }
        if ($this->isSubTotals()) {
            $this->getSelect()->group([
                $this->_periodFormat,
            ]);
        }
        return $this;
    }
}
