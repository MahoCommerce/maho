<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2015-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Reports
 */

/**
 * The filter of the abandoned carts grid, with these keys. Each value is the text that the admin user typed.
 * - customer_name: a part of the name of the customer
 * - email: a part of the email address of the customer
 * - subtotal: the lowest and the highest subtotal of the cart
 * @phpstan-type AbandonedCartFilter array{customer_name?: string, email?: string, subtotal?: array{from?: string, to?: string}}
 */
class Mage_Reports_Model_Resource_Quote_Collection extends Mage_Sales_Model_Resource_Quote_Collection
{
    public const int SELECT_COUNT_SQL_TYPE_CART = 1;

    protected int $_selectCountSqlType = 0;

    /**
     * The SQL expression of each joined field, keyed by the field name
     *
     * @var array<string, string|\Maho\Db\Expr>
     */
    protected array $_joinedFields = [];

    /**
     * Map
     *
     * @var array<string, array<string, string|\Maho\Db\Expr>>|null
     */
    #[\Override]
    protected $_map              = ['fields' => ['store_id' => 'main_table.store_id']];

    /**
     * Set type for COUNT SQL select
     *
     * @param int $type
     * @return $this
     */
    public function setSelectCountSqlType($type): static
    {
        $this->_selectCountSqlType = $type;
        return $this;
    }

    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        /**
         * Allow to use analytic function
         */
        $this->_useAnalyticFunction = true;
    }

    /**
     * Prepare for abandoned report
     *
     * @param array<int|string> $storeIds
     * @param AbandonedCartFilter|null $filter
     */
    public function prepareForAbandonedReport(array $storeIds, ?array $filter = null): static
    {
        $this->addFieldToFilter('items_count', ['neq' => '0'])
            ->addFieldToFilter('main_table.is_active', '1')
            ->addSubtotal($storeIds, $filter)
            ->addCustomerData($filter)
            ->setOrder('updated_at');
        if (!empty($storeIds)) {
            $this->addFieldToFilter('store_id', ['in' => $storeIds]);
        }

        return $this;
    }

    /**
     * Prepare select query for products in carts report
     *
     * @return $this
     */
    public function prepareForProductsInCarts(): static
    {
        $productEntity          = Mage::getResourceSingleton('catalog/product_collection');
        $productAttrName        = $productEntity->getAttribute('name');
        $productAttrNameId      = (int) $productAttrName->getAttributeId();
        $productAttrNameTable   = $productAttrName->getBackend()->getTable();
        $productAttrPrice       = $productEntity->getAttribute('price');
        $productAttrPriceId     = (int) $productAttrPrice->getAttributeId();
        $productAttrPriceTable  = $productAttrPrice->getBackend()->getTable();

        $ordersSubSelect = clone $this->getSelect();
        $ordersSubSelect->reset()
            ->from(
                ['oi' => $this->getTable('sales/order_item')],
                [
                    'orders' => new Maho\Db\Expr('COUNT(1)'),
                    'product_id'],
            )
            ->group('oi.product_id');

        $this->getSelect()
            ->useStraightJoin(true)
            ->reset(Maho\Db\Select::COLUMNS)
            ->joinInner(
                ['quote_items' => $this->getTable('sales/quote_item')],
                'quote_items.quote_id = main_table.entity_id',
                [],
            )
            ->joinInner(
                ['e' => $this->getTable('catalog/product')],
                'e.entity_id = quote_items.product_id',
                [],
            )
            ->joinInner(
                ['product_name' => $productAttrNameTable],
                "product_name.entity_id = e.entity_id AND product_name.attribute_id = {$productAttrNameId}",
                ['name' => new Maho\Db\Expr('MAX(product_name.value)')],
            )
            ->joinInner(
                ['product_price' => $productAttrPriceTable],
                "product_price.entity_id = e.entity_id AND product_price.attribute_id = {$productAttrPriceId}",
                ['price' => new Maho\Db\Expr('MAX(product_price.value) * MAX(main_table.base_to_global_rate)')],
            )
            ->joinLeft(
                ['order_items' => new Maho\Db\Expr(sprintf('(%s)', $ordersSubSelect))],
                'order_items.product_id = e.entity_id',
                [],
            )
            ->columns('e.*')
            ->columns(['carts' => new Maho\Db\Expr('COUNT(quote_items.item_id)')])
            ->columns([new Maho\Db\Expr('MAX(order_items.orders) AS orders')])
            ->where('main_table.is_active = ?', 1)
            // Group by e.entity_id (PK) instead of quote_items.product_id so that MySQL
            // recognises the functional dependency e.* → e.entity_id and avoids
            // ONLY_FULL_GROUP_BY violations.  The values are identical because of the
            // JOIN condition e.entity_id = quote_items.product_id.
            ->group('e.entity_id');

        return $this;
    }

    /**
     * Add store ids to filter
     *
     * @param array<int|string> $storeIds
     */
    public function addStoreFilter(array $storeIds): static
    {
        $this->addFieldToFilter('store_id', ['in' => $storeIds]);
        return $this;
    }

    /**
     * Add customer data
     *
     * @param AbandonedCartFilter|null $filter
     */
    public function addCustomerData(?array $filter = null): static
    {
        $customerEntity          = Mage::getResourceSingleton('customer/customer');
        $attrFirstname           = $customerEntity->getAttribute('firstname');
        $attrFirstnameId         = (int) $attrFirstname->getAttributeId();
        $attrFirstnameTableName  = $attrFirstname->getBackend()->getTable();

        $attrLastname            = $customerEntity->getAttribute('lastname');
        $attrLastnameId          = (int) $attrLastname->getAttributeId();
        $attrLastnameTableName   = $attrLastname->getBackend()->getTable();

        $attrMiddlename          = $customerEntity->getAttribute('middlename');
        $attrMiddlenameId        = (int) $attrMiddlename->getAttributeId();
        $attrMiddlenameTableName = $attrMiddlename->getBackend()->getTable();

        $attrEmail       = $customerEntity->getAttribute('email');
        $attrEmailTableName = $attrEmail->getBackend()->getTable();

        $adapter = $this->getSelect()->getAdapter();
        $customerName = $adapter->getConcatSql(['cust_fname.value', 'cust_mname.value', 'cust_lname.value',], ' ');
        $this->getSelect()
            ->joinLeft(
                ['cust_email' => $attrEmailTableName],
                'cust_email.entity_id = main_table.customer_id',
                ['email' => 'cust_email.email'],
            )
            ->joinLeft(
                ['cust_fname' => $attrFirstnameTableName],
                implode(' AND ', [
                    'cust_fname.entity_id = main_table.customer_id',
                    $adapter->quoteInto('cust_fname.attribute_id = ?', (int) $attrFirstnameId),
                ]),
                ['firstname' => 'cust_fname.value'],
            )
            ->joinLeft(
                ['cust_mname' => $attrMiddlenameTableName],
                implode(' AND ', [
                    'cust_mname.entity_id = main_table.customer_id',
                    $adapter->quoteInto('cust_mname.attribute_id = ?', (int) $attrMiddlenameId),
                ]),
                ['middlename' => 'cust_mname.value'],
            )
            ->joinLeft(
                ['cust_lname' => $attrLastnameTableName],
                implode(' AND ', [
                    'cust_lname.entity_id = main_table.customer_id',
                    $adapter->quoteInto('cust_lname.attribute_id = ?', (int) $attrLastnameId),
                ]),
                [
                    'lastname'      => 'cust_lname.value',
                    'customer_name' => $customerName,
                ],
            );

        $this->_joinedFields['customer_name'] = $customerName;
        $this->_joinedFields['email']         = 'cust_email.email';

        if ($filter) {
            if (isset($filter['customer_name'])) {
                $likeExpr = '%' . $filter['customer_name'] . '%';
                $this->getSelect()->where($this->_joinedFields['customer_name'] . ' LIKE ?', $likeExpr);
            }
            if (isset($filter['email'])) {
                $likeExpr = '%' . $filter['email'] . '%';
                $this->getSelect()->where($this->_joinedFields['email'] . ' LIKE ?', $likeExpr);
            }
        }

        return $this;
    }

    /**
     * Add subtotals
     *
     * @param array<int|string>|string $storeIds Convert the subtotal to the global currency when this is an array
     * @param AbandonedCartFilter|null $filter
     */
    public function addSubtotal(array|string $storeIds = '', ?array $filter = null): static
    {
        if (is_array($storeIds)) {
            $this->getSelect()->columns([
                'subtotal' => '(main_table.base_subtotal_with_discount*main_table.base_to_global_rate)',
            ]);
            $this->_joinedFields['subtotal']
                = '(main_table.base_subtotal_with_discount*main_table.base_to_global_rate)';
        } else {
            $this->getSelect()->columns(['subtotal' => 'main_table.base_subtotal_with_discount']);
            $this->_joinedFields['subtotal'] = 'main_table.base_subtotal_with_discount';
        }

        if ($filter && isset($filter['subtotal'])) {
            if (isset($filter['subtotal']['from'])) {
                $this->getSelect()->where(
                    $this->_joinedFields['subtotal'] . ' >= ?',
                    $filter['subtotal']['from'],
                );
            }
            if (isset($filter['subtotal']['to'])) {
                $this->getSelect()->where(
                    $this->_joinedFields['subtotal'] . ' <= ?',
                    $filter['subtotal']['to'],
                );
            }
        }

        return $this;
    }

    /**
     * Get select count sql
     */
    #[\Override]
    public function getSelectCountSql(): Maho\Db\Select
    {
        $countSelect = clone $this->getSelect();
        $countSelect->reset(Maho\Db\Select::ORDER);
        $countSelect->reset(Maho\Db\Select::LIMIT_COUNT);
        $countSelect->reset(Maho\Db\Select::LIMIT_OFFSET);
        $countSelect->reset(Maho\Db\Select::COLUMNS);
        $countSelect->reset(Maho\Db\Select::GROUP);
        $countSelect->resetJoinLeft();

        if ($this->_selectCountSqlType == self::SELECT_COUNT_SQL_TYPE_CART) {
            $countSelect->columns('COUNT(DISTINCT e.entity_id)');
        } else {
            $countSelect->columns('COUNT(DISTINCT main_table.entity_id)');
        }

        return $countSelect;
    }
}
