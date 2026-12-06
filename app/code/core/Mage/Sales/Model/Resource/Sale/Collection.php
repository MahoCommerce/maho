<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

class Mage_Sales_Model_Resource_Sale_Collection extends \Maho\Data\Collection\Db
{
    /**
     * Totals data
     *
     * @var array{lifetime: int|float, base_lifetime: int|float, base_avgsale: int|float, num_orders: int|float, avgsale?: int|float}
     */
    protected array $_totals = [
        'lifetime' => 0, 'base_lifetime' => 0, 'base_avgsale' => 0, 'num_orders' => 0];

    /**
     * Customer model
     *
     * @var Mage_Customer_Model_Customer
     */
    protected $_customer;

    /**
     * Order state condition
     *
     * @var string
     */
    protected $_orderStateCondition = null;

    /**
     * @var list<string>|null
     */
    protected ?array $_orderStateValue = null;

    /**
     * Set sales order entity and establish read connection
     */
    public function __construct()
    {
        parent::__construct(Mage::getResourceSingleton('sales/order')->getReadConnection());
    }

    /**
     * Set filter by customer
     *
     * @return $this
     */
    public function setCustomerFilter(Mage_Customer_Model_Customer $customer): static
    {
        $this->_customer = $customer;
        return $this;
    }

    /**
     * Add filter by stores
     *
     * @param array<int> $storeIds
     */
    public function addStoreFilter(array $storeIds): static
    {
        return $this->addFieldToFilter('store_id', ['in' => $storeIds]);
    }

    /**
     * Set filter by order state
     */
    public function setOrderStateFilter(string $state, bool $exclude = false): static
    {
        $this->_orderStateCondition = $exclude ? 'NOT IN' : 'IN';
        $this->_orderStateValue     = [$state];
        return $this;
    }

    /**
     * Before load action
     *
     * @return $this
     */
    #[\Override]
    protected function _beforeLoad(): static
    {
        $this->getSelect()
            ->from(
                ['sales' => Mage::getResourceSingleton('sales/order')->getMainTable()],
                [
                    'store_id',
                    'lifetime'      => new Maho\Db\Expr('SUM(sales.base_grand_total)'),
                    'base_lifetime' => new Maho\Db\Expr('SUM(sales.base_grand_total * sales.base_to_global_rate)'),
                    'avgsale'       => new Maho\Db\Expr('AVG(sales.base_grand_total)'),
                    'base_avgsale'  => new Maho\Db\Expr('AVG(sales.base_grand_total * sales.base_to_global_rate)'),
                    'num_orders'    => new Maho\Db\Expr('COUNT(sales.base_grand_total)'),
                ],
            )
            ->group('sales.store_id');

        if ($this->_customer instanceof Mage_Customer_Model_Customer) {
            $this->addFieldToFilter('sales.customer_id', $this->_customer->getId());
        }

        if (!is_null($this->_orderStateValue)) {
            $condition = '';
            switch ($this->_orderStateCondition) {
                case 'IN':
                    $condition = 'in';
                    break;
                case 'NOT IN':
                    $condition = 'nin';
                    break;
            }
            $this->addFieldToFilter('state', [$condition => $this->_orderStateValue]);
        }

        Mage::dispatchEvent('sales_sale_collection_query_before', ['collection' => $this]);
        return $this;
    }

    /**
     * Load data
     *
     * @param bool $printQuery
     * @param bool $logQuery
     * @return $this
     * @throws Mage_Core_Model_Store_Exception
     */
    #[\Override]
    public function load($printQuery = false, $logQuery = false): static
    {
        if ($this->isLoaded()) {
            return $this;
        }

        $this->_beforeLoad();

        $this->_renderFilters()
             ->_renderOrders()
             ->_renderLimit();

        $this->printLogQuery($printQuery, $logQuery);

        $data = $this->getData();
        $this->resetData();

        $stores = Mage::getResourceModel('core/store_collection')
            ->setWithoutDefaultFilter()
            ->load()
            ->toOptionHash();
        $this->_items = [];
        foreach ($data as $v) {
            $storeObject = new \Maho\DataObject($v);
            $storeId     = $v['store_id'];
            $storeName   = $stores[$storeId] ?? null;
            $storeObject->setStoreName($storeName)
                ->setWebsiteId(Mage::app()->getStore($storeId)->getWebsiteId())
                ->setAvgNormalized($v['avgsale'] * $v['num_orders']);
            $this->_items[$storeId] = $storeObject;
            foreach (array_keys($this->_totals) as $key) {
                $this->_totals[$key] += $storeObject->getData($key);
            }
        }

        if ($this->_totals['num_orders']) {
            $this->_totals['avgsale'] = $this->_totals['base_lifetime'] / $this->_totals['num_orders'];
        }

        $this->_setIsLoaded();
        $this->_afterLoad();
        return $this;
    }

    /**
     * Retrieve totals data converted into \Maho\DataObject
     */
    public function getTotals(): \Maho\DataObject
    {
        return new \Maho\DataObject($this->_totals);
    }
}
