<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 */

namespace Maho\Data\Collection;

use Mage_Core_Model_Cache;
use Maho\Data\Collection;
use Maho\DataObject;
use Maho\Db\Adapter\AdapterInterface;
use Maho\Db\Expr;
use Maho\Db\Select;
use Maho\Db\Statement\Pdo\Mysql;

/**
 * @template TItem of DataObject = DataObject
 * @extends Collection<TItem>
 * @phpstan-import-type BindValue from AdapterInterface
 * @phpstan-import-type SqlCondition from AdapterInterface
 * @phpstan-import-type DbValue from AdapterInterface
 */
class Db extends Collection
{
    /**
     * DB connection
     */
    protected ?AdapterInterface $_conn = null;

    /**
     * Select oblect
     */
    protected ?Select $_select = null;

    /**
     * Cache configuration array
     *
     * @var array{object: Mage_Core_Model_Cache, prefix: string, tags: list<string>}|null
     */
    protected ?array $_cacheConf = null;

    /**
     * Identifier fild name for collection items
     *
     * Can be used by collections with items without defined
     */
    protected ?string $_idFieldName = null;

    /**
     * List of binded variables for select
     *
     * @var array<string, BindValue>
     */
    protected array $_bindParams = [];

    /**
     * All collection data array
     * Used for getData method
     *
     * @var list<array<string, DbValue>>|null
     */
    protected ?array $_data = null;

    /**
     * Fields map for correlation names & real selected fields
     *
     * @var array<string, array<string, string|Expr>>|null
     */
    protected ?array $_map = null;

    /**
     * Database's statement for fetch item one by one
     */
    protected ?\Maho\Db\Statement\StatementInterface $_fetchStmt = null;

    /**
     * Whether orders are rendered
     */
    protected bool $_isOrdersRendered = false;

    public function __construct(?AdapterInterface $conn = null)
    {
        parent::__construct();
        if (!is_null($conn)) {
            $this->setConnection($conn);
        }
    }

    /**
     * Add variable to bind list
     *
     * @return $this
     */
    public function addBindParam(string $name, int|string|null $value): static
    {
        $this->_bindParams[$name] = $value;
        return $this;
    }

    /**
     * Initialize collection cache
     *
     * @param list<string> $tags
     */
    public function initCache(Mage_Core_Model_Cache $object, string $idPrefix, array $tags): static
    {
        $this->_cacheConf = [
            'object'    => $object,
            'prefix'    => $idPrefix,
            'tags'      => $tags,
        ];
        return $this;
    }

    /**
     * Specify collection objects id field name
     *
     * @return $this
     */
    protected function _setIdFieldName(string $fieldName): static
    {
        $this->_idFieldName = $fieldName;
        return $this;
    }

    /**
     * Id field name getter
     *
     * @return string
     */
    public function getIdFieldName(): ?string
    {
        return $this->_idFieldName;
    }

    /**
     * Get collection item identifier
     */
    #[\Override]
    protected function _getItemId(\Maho\DataObject $item): int|string|null
    {
        if ($field = $this->getIdFieldName()) {
            return $item->getData($field);
        }
        return parent::_getItemId($item);
    }

    /**
     * Set database connection adapter
     *
     * @param AdapterInterface $conn
     * @return $this
     */
    public function setConnection(\Maho\Db\Adapter\AdapterInterface|false $conn): static
    {
        if (!$conn instanceof \Maho\Db\Adapter\AdapterInterface) {
            throw new \Mage_Core_Exception('dbModel read resource does not implement AdapterInterface');
        }

        $this->_conn = $conn;
        $this->_select = $this->_conn->select();
        $this->_isOrdersRendered = false;
        return $this;
    }

    /**
     * Get Select instance
     *
     * @return Select
     */
    public function getSelect(): ?Select
    {
        return $this->_select;
    }

    /**
     * Retrieve connection object
     *
     * @return AdapterInterface
     */
    public function getConnection(): ?AdapterInterface
    {
        return $this->_conn;
    }

    /**
     * Get collection size
     */
    #[\Override]
    public function getSize(): int
    {
        if (is_null($this->_totalRecords)) {
            $sql = $this->getSelectCountSql();
            $this->_totalRecords = (int) $this->getConnection()->fetchOne($sql, $this->_bindParams);
        }
        return (int) $this->_totalRecords;
    }

    /**
     * Get SQL for get record count
     */
    public function getSelectCountSql(): Select
    {
        $this->_renderFilters();

        $countSelect = clone $this->getSelect();
        $countSelect->reset(Select::ORDER);
        $countSelect->reset(Select::LIMIT_COUNT);
        $countSelect->reset(Select::LIMIT_OFFSET);
        $countSelect->reset(Select::COLUMNS);

        if (count($this->getSelect()->getPart(Select::GROUP)) > 0) {
            $countSelect->reset(Select::GROUP);
            $countSelect->distinct(true);
            $group = $this->getSelect()->getPart(Select::GROUP);
            $group = array_map(fn(Expr|string $identifier) => $this->getSelect()->getAdapter()->quoteIdentifier($identifier, true), $group);
            $countSelect->columns('COUNT(DISTINCT ' . implode(', ', $group) . ')');
        } else {
            $countSelect->columns('COUNT(*)');
        }

        return $countSelect;
    }

    /**
     * Get sql select string or object
     *
     * @return  string|Select
     */
    public function getSelectSql(bool $stringMode = false): Select|string|null
    {
        if ($stringMode) {
            return $this->_select->__toString();
        }
        return $this->_select;
    }

    /**
     * Add select order
     *
     * @param   array<mixed>|string|null $field
     * @param   string $direction
     * @return  $this
     */
    #[\Override]
    public function setOrder($field, $direction = self::SORT_ORDER_DESC): static
    {
        return $this->_setOrder($field, $direction);
    }

    /**
     * self::setOrder() alias
     *
     * @return $this
     */
    public function addOrder(string $field, string $direction = self::SORT_ORDER_DESC): static
    {
        return $this->_setOrder($field, $direction);
    }

    /**
     * Add select order to the beginning
     *
     * @return $this
     */
    public function unshiftOrder(string $field, string $direction = self::SORT_ORDER_DESC): static
    {
        return $this->_setOrder($field, $direction, true);
    }

    /**
     * Add ORDERBY to the end or to the beginning
     *
     * @return $this
     */
    private function _setOrder(string $field, string $direction, bool $unshift = false): static
    {
        $this->_isOrdersRendered = false;
        $field = (string) $this->_getMappedField($field);
        $direction = (strtoupper($direction) == self::SORT_ORDER_ASC) ? self::SORT_ORDER_ASC : self::SORT_ORDER_DESC;

        unset($this->_orders[$field]); // avoid ordering by the same field twice
        if ($unshift) {
            $orders = [$field => $direction];
            foreach ($this->_orders as $key => $dir) {
                $orders[$key] = $dir;
            }
            $this->_orders = $orders;
        } else {
            $this->_orders[$field] = $direction;
        }
        return $this;
    }

    /**
     * Render sql select conditions
     *
     * @return  $this
     */
    #[\Override]
    protected function _renderFilters(): static
    {
        if ($this->_isFiltersRendered) {
            return $this;
        }

        $this->_renderFiltersBefore();

        foreach ($this->_filters as $filter) {
            switch ($filter['type']) {
                case 'or':
                    $condition = $this->_conn->quoteInto($filter['field'] . '=?', $filter['value']);
                    $this->_select->orWhere($condition);
                    break;
                case 'string':
                    $this->_select->where($filter['value']);
                    break;
                case 'public':
                    $field = $this->_getMappedField($filter['field']);
                    $condition = $filter['value'];
                    $this->_select->where(
                        $this->_getConditionSql($field, $condition),
                        null,
                        Select::TYPE_CONDITION,
                    );
                    break;
                default:
                    $condition = $this->_conn->quoteInto($filter['field'] . '=?', $filter['value']);
                    $this->_select->where($condition);
            }
        }
        $this->_isFiltersRendered = true;
        return $this;
    }

    /**
     * Hook for operations before rendering filters
     */
    protected function _renderFiltersBefore(): void {}

    /**
     * Add field filter to collection
     *
     * @see self::_getConditionSql for $condition
     *
     * @param   string|list<string> $field
     * @param   int|string|SqlCondition|null $condition
     * @return  $this
     */
    public function addFieldToFilter(string|array|null $field, array|int|string|null $condition = null): static
    {
        if (!is_array($field)) {
            $resultCondition = $this->_translateCondition($field, $condition);
        } else {
            $conditions = [];
            foreach ($field as $key => $currField) {
                $conditions[] = $this->_translateCondition(
                    $currField,
                    $condition[$key] ?? null,
                );
            }

            $resultCondition = '(' . implode(') ' . Select::SQL_OR . ' (', $conditions) . ')';
        }

        $this->_select->where($resultCondition);

        return $this;
    }

    /**
     * Build sql where condition part
     *
     * @param   string $field
     * @param   int|string|SqlCondition|null $condition
     */
    protected function _translateCondition(?string $field, mixed $condition): string
    {
        $mappedField = $this->_getMappedField($field);

        $quotedField = $mappedField;
        if ($mappedField === $field) {
            $quotedField = $this->getConnection()->quoteIdentifier($field);
        }

        return $this->_getConditionSql($quotedField, $condition);
    }

    /**
     * Try to get mapped field name for filter to collection
     *
     * @param   string $field
     * @return  string
     */
    protected function _getMappedField(?string $field): Expr|string
    {
        $mapper = $this->_getMapper();

        if (isset($mapper['fields'][$field])) {
            $mappedFiled = $mapper['fields'][$field];
        } else {
            $mappedFiled = $field;
        }

        return $mappedFiled;
    }

    /**
     * Retrieve mapper data
     *
     * @return array<string, array<string, string|Expr>>|bool|null
     */
    protected function _getMapper(): array|bool|null
    {
        return $this->_map ?? false;
    }

    /**
     * Build SQL statement for condition
     *
     * If $condition integer or string - exact value will be filtered ('eq' condition)
     *
     * If $condition is array - one of the following structures is expected:
     * - array("from" => $fromValue, "to" => $toValue)
     * - array("eq" => $equalValue)
     * - array("neq" => $notEqualValue)
     * - array("like" => $likeValue)
     * - array("in" => array($inValues))
     * - array("nin" => array($notInValues))
     * - array("notnull" => $valueIsNotNull)
     * - array("null" => $valueIsNull)
     * - array("moreq" => $moreOrEqualValue)
     * - array("gt" => $greaterValue)
     * - array("lt" => $lessValue)
     * - array("gteq" => $greaterOrEqualValue)
     * - array("lteq" => $lessOrEqualValue)
     * - array("finset" => $valueInSet)
     * - array("regexp" => $regularExpression)
     * - array("seq" => $stringValue)
     * - array("sneq" => $stringValue)
     *
     * If non matched - sequential array is expected and OR conditions
     * will be built using above mentioned structure
     *
     * @param string $fieldName Field name must be already escaped with AdapterInterface::quoteIdentifier()
     * @param integer|string|SqlCondition|null $condition
     */
    protected function _getConditionSql(Expr|string|null $fieldName, array|int|string|null $condition): string
    {
        return $this->getConnection()->prepareSqlCondition($fieldName, $condition);
    }

    protected function _getConditionFieldName(string $fieldName): string
    {
        return $fieldName;
    }

    /**
     * Render sql select orders
     *
     * @return  $this
     */
    #[\Override]
    protected function _renderOrders(): static
    {
        if (!$this->_isOrdersRendered) {
            foreach ($this->_orders as $field => $direction) {
                $this->_select->order(new Expr($field . ' ' . $direction));
            }
            $this->_isOrdersRendered = true;
        }

        return $this;
    }

    /**
     * Render sql select limit
     *
     * @return  $this
     */
    #[\Override]
    protected function _renderLimit(): static
    {
        if ($this->_pageSize) {
            $this->_select->limitPage($this->getCurPage(), $this->_pageSize);
        }

        return $this;
    }

    /**
     * Set select distinct
     *
     * @param   bool $flag
     *
     * @return  $this
     */
    #[\Override]
    public function distinct($flag): static
    {
        $this->_select->distinct($flag);
        return $this;
    }

    /**
     * Before load action
     *
     * @return $this
     */
    protected function _beforeLoad(): static
    {
        return $this;
    }

    /**
     * Load data
     *
     * @param   bool $printQuery
     * @param   bool $logQuery
     *
     * @return  $this
     */
    #[\Override]
    public function load($printQuery = false, $logQuery = false): mixed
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

        if (is_array($data)) {
            foreach ($data as $row) {
                $item = $this->getNewEmptyItem();
                if ($this->getIdFieldName()) {
                    $item->setIdFieldName($this->getIdFieldName());
                }
                $item->addData($row);
                $item->setDataChanges(false);
                $this->addItem($item);
            }
        }

        $this->_setIsLoaded();
        $this->_afterLoad();
        return $this;
    }

    /**
     * Returns a collection item that corresponds to the fetched row
     * and moves the internal data pointer ahead
     *
     * @return TItem|false
     */
    public function fetchItem(): DataObject|false
    {
        $this->_fetchStmt ??= $this->getConnection()
            ->query($this->getSelect());
        $data = $this->_fetchStmt->fetch();
        if (!empty($data)) {
            $item = $this->getNewEmptyItem();
            if ($this->getIdFieldName()) {
                $item->setIdFieldName($this->getIdFieldName());
            }
            $item->setData($data);

            return $item;
        }
        return false;
    }

    /**
     * Convert items array to hash for select options
     * unsing fetchItem method
     *
     * The difference between _toOptionHash() and this one is that this
     * method fetch items one by one and does not load all collection items at once
     * return items hash
     * array($value => $label)
     *
     * @see     fetchItem()
     *
     * @return  array<array-key, mixed>
     */
    protected function _toOptionHashOptimized(string $valueField = 'id', string $labelField = 'name'): array
    {
        $result = [];
        while ($item = $this->fetchItem()) {
            $result[$item->getData($valueField)] = $item->getData($labelField);
        }
        return $result;
    }

    /**
     * Get all data array for collection
     *
     * @return list<array<string, DbValue>>
     */
    public function getData(): mixed
    {
        if ($this->_data === null) {
            $this->_renderFilters()
                 ->_renderOrders()
                 ->_renderLimit();
            $this->_data = $this->_fetchAll($this->_select);
            $this->_afterLoadData();
        }
        return $this->_data;
    }

    /**
     * Process loaded collection data
     *
     * @return $this
     */
    protected function _afterLoadData(): static
    {
        return $this;
    }

    /**
     * Reset loaded for collection data array
     *
     * @return $this
     */
    public function resetData(): static
    {
        $this->_data = null;
        return $this;
    }

    /**
     * @return $this
     */
    protected function _afterLoad(): static
    {
        return $this;
    }

    /**
     * @param bool $printQuery
     * @param bool $logQuery
     * @return $this
     */
    #[\Override]
    public function loadData($printQuery = false, $logQuery = false): static
    {
        return $this->load($printQuery, $logQuery);
    }

    /**
     * Print and/or log query
     *
     * @param   string $sql
     *
     * @return  $this
     */
    public function printLogQuery(bool $printQuery = false, bool $logQuery = false, ?string $sql = null): static
    {
        if ($printQuery) {
            echo $sql ?? $this->getSelect()->__toString();
        }

        if ($logQuery) {
            \Mage::log($sql ?? $this->getSelect()->__toString());
        }
        return $this;
    }

    /**
     * Add the FROM part to the select. A subclass that has a main table overrides this method.
     *
     * @return $this
     */
    protected function _initSelect(): static
    {
        return $this;
    }

    /**
     * Reset collection
     *
     * @return $this
     */
    protected function _reset(): static
    {
        $this->getSelect()->reset();
        $this->_initSelect();
        $this->_setIsLoaded(false);
        $this->_items = [];
        $this->_data = null;
        return $this;
    }

    /**
     * Fetch collection data
     *
     * @param   Select|string $select
     * @return  list<array<string, DbValue>>
     */
    protected function _fetchAll(Select|string|null $select): ?array
    {
        if ($this->_canUseCache()) {
            $data = $this->_loadCache($select);
            if ($data) {
                $data = unserialize($data, ['allowed_classes' => false]);
            } else {
                $data = $this->getConnection()->fetchAll($select, $this->_bindParams);
                $this->_saveCache($data, $select);
            }
        } else {
            $data = $this->getConnection()->fetchAll($select, $this->_bindParams);
        }
        return $data;
    }

    /**
     * Load cached data for select
     *
     * @param Select $select
     * @return string|false
     */
    protected function _loadCache(Select|string $select): false|string|null
    {
        $data = false;
        $object = $this->getCache();
        if ($object) {
            $data = $object->load($this->_getSelectCacheId($select));
        }
        return $data;
    }

    /**
     * Save collection data to cache
     *
     * @param list<array<string, DbValue>> $data
     * @param Select $select
     * @return $this
     */
    protected function _saveCache(array $data, Select|string $select): static
    {
        $object = $this->getCache();
        $object->save(serialize($data), $this->_getSelectCacheId($select), $this->_getCacheTags());
        return $this;
    }

    /**
     * Check if cache can be used for collection data
     */
    protected function _canUseCache(): bool
    {
        return $this->getCache() !== null;
    }

    /**
     * Get cache identifier base on select
     */
    protected function _getSelectCacheId(Select|string $select): string
    {
        $id = md5((string) $select);
        if (isset($this->_cacheConf['prefix'])) {
            $id = $this->_cacheConf['prefix'] . '_' . $id;
        }
        return $id;
    }

    protected function getCache(): ?Mage_Core_Model_Cache
    {
        return $this->_cacheConf['object'] ?? null;
    }

    /**
     * Get cache tags list
     *
     * @return list<string>
     */
    protected function _getCacheTags(): array
    {
        return $this->_cacheConf['tags'] ?? [];
    }

    /**
     * Add filter to Map
     *
     * @param string $group default 'fields'
     *
     * @return $this
     */
    public function addFilterToMap(string $filter, string $alias, string $group = 'fields'): static
    {
        if (is_null($this->_map)) {
            $this->_map = [$group => []];
        } elseif (is_null($this->_map[$group])) {
            $this->_map[$group] = [];
        }
        $this->_map[$group][$filter] = $alias;

        return $this;
    }

    /**
     * Magic clone function
     *
     * Clone also Select
     *
     * @return void
     */
    public function __clone()
    {
        $this->_select = clone $this->_select;
    }
}
