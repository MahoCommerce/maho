<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tax
 */

/**
 * @phpstan-type TaxRateRow array{
 *     code: string,
 *     title: string,
 *     position: int,
 *     priority: int,
 *     value?: string,
 *     percent?: string,
 *     tax_calculation_rule_id?: int,
 *     tax_calculation_rate_id?: int,
 *     process?: int,
 *     calculate_subtotal?: int,
 *     hidden?: int,
 *     amount?: string,
 *     base_amount?: string,
 *     base_real_amount?: string,
 *     ...
 * }
 * @phpstan-type AppliedRate array{
 *     code: string,
 *     title: string,
 *     percent: float,
 *     position: int,
 *     priority: int,
 *     rule_id?: int,
 * }
 * @phpstan-type CustomerTaxClassRate array{value: float, country: DbValue, state: DbValue, postcode: DbValue, product_class: DbValue}
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 * @phpstan-type CalculationStep array{
 *     rates: list<AppliedRate>,
 *     percent: float,
 *     id: string,
 *     hidden?: bool,
 *     amount?: string,
 *     base_amount?: string,
 *     base_real_amount?: string,
 * }
 */
class Mage_Tax_Model_Resource_Calculation extends Mage_Core_Model_Resource_Db_Abstract
{
    /**
     * Rates cache
     *
     * @var array<string, list<TaxRateRow>>
     */
    protected array $_ratesCache = [];

    /**
     * Primery key auto increment flag
     *
     * @var bool
     */
    #[\Override]
    protected $_isPkAutoIncrement = false;

    #[\Override]
    protected function _construct(): void
    {
        $this->_setMainTable('tax/tax_calculation');
    }

    /**
     * Delete calculation settings by rule id
     *
     * @param int $ruleId
     * @return $this
     */
    public function deleteByRuleId($ruleId): static
    {
        $conn = $this->_getWriteAdapter();
        $where = $conn->quoteInto('tax_calculation_rule_id = ?', (int) $ruleId);
        $conn->delete($this->getMainTable(), $where);

        return $this;
    }

    /**
     * Retrieve the distinct IDs in the column $field of the calculations of the rule $ruleId
     *
     * @param int $ruleId
     * @return list<int>
     */
    public function getDistinct(string $field, $ruleId): array
    {
        $select = $this->_getReadAdapter()->select();
        $select->from($this->getMainTable(), $field)
            ->where('tax_calculation_rule_id = ?', (int) $ruleId);

        return array_map(intval(...), $this->_getReadAdapter()->fetchCol($select));
    }

    /**
     * Get tax rate information: calculation process data and tax rate
     *
     * @param \Maho\DataObject $request
     * @return array{process: list<CalculationStep>, value: float|int}
     */
    public function getRateInfo($request): array
    {
        $rates = $this->_getRates($request);
        return [
            'process' => $this->buildCalculationProcess($rates),
            'value'   => $this->_calculateRate($rates),
        ];
    }

    /**
     * Get tax rate for specific tax rate request
     *
     * @param \Maho\DataObject $request
     * @return int
     */
    public function getRate($request): float|int
    {
        return $this->_calculateRate($this->_getRates($request));
    }

    /**
     * Retrieve Calculation Process
     *
     * @return list<CalculationStep>
     */
    public function getCalculationProcess(\Maho\DataObject $request): array
    {
        return $this->buildCalculationProcess($this->_getRates($request));
    }

    /**
     * Group the rates by priority into the steps of the calculation process
     *
     * @param list<TaxRateRow> $rates
     * @return list<CalculationStep>
     */
    public function buildCalculationProcess(array $rates): array
    {
        $result = [];
        $row = [];
        $ids = [];
        $currentRate = 0;
        $totalPercent = 0;
        $countedRates = count($rates);
        for ($i = 0; $i < $countedRates; $i++) {
            $rate = $rates[$i];
            $value = (float) ($rate['value'] ?? $rate['percent']);

            $oneRate = [
                'code' => $rate['code'],
                'title' => $rate['title'],
                'percent' => $value,
                'position' => $rate['position'],
                'priority' => $rate['priority'],
            ];
            if (isset($rate['tax_calculation_rule_id'])) {
                $oneRate['rule_id'] = $rate['tax_calculation_rule_id'];
            }

            if (isset($rate['hidden'])) {
                $row['hidden'] = (bool) $rate['hidden'];
            }

            if (isset($rate['amount'])) {
                $row['amount'] = $rate['amount'];
            }

            if (isset($rate['base_amount'])) {
                $row['base_amount'] = $rate['base_amount'];
            }
            if (isset($rate['base_real_amount'])) {
                $row['base_real_amount'] = $rate['base_real_amount'];
            }
            $row['rates'][] = $oneRate;

            $ruleId = null;
            if (isset($rates[$i + 1]['tax_calculation_rule_id'])) {
                $ruleId = $rate['tax_calculation_rule_id'];
            }
            $priority = $rate['priority'];
            $ids[] = $rate['code'];

            if (isset($rates[$i + 1]['tax_calculation_rule_id'])) {
                while (isset($rates[$i + 1]) && $rates[$i + 1]['tax_calculation_rule_id'] == $ruleId) {
                    $i++;
                }
            }

            $currentRate += $value;

            if (!isset($rates[$i + 1]) || $rates[$i + 1]['priority'] != $priority
                || (isset($rates[$i + 1]['process']) && $rates[$i + 1]['process'] != $rate['process'])
            ) {
                if (!empty($rates[$i]['calculate_subtotal'])) {
                    $row['percent'] = $currentRate;
                    $totalPercent += $currentRate;
                } else {
                    $row['percent'] = $this->_collectPercent($totalPercent, $currentRate);
                    $totalPercent += $row['percent'];
                }
                $row['id'] = implode('', $ids);
                $result[] = $row;
                $row = [];
                $ids = [];

                $currentRate = 0;
            }
        }

        return $result;
    }

    /**
     * Return combined percent value
     *
     * @param float|int $percent
     * @param float|int $rate
     * @return int
     */
    protected function _collectPercent($percent, $rate): int|float
    {
        return (100 + $percent) * ($rate / 100);
    }

    /**
     * Return a condition that is true when the rate has no postcode, the postcode '*', or one of $templates.
     *
     * The comparison with $templates ignores letter case.
     *
     * @param string[] $templates
     */
    protected function _getPostcodeCondition(array $templates): string
    {
        $adapter = $this->_getReadAdapter();
        $conditions = ['rate.tax_postcode IS NULL', "rate.tax_postcode IN('*', '')"];
        foreach ($templates as $template) {
            $conditions[] = (string) $adapter->getCaseInsensitiveEqualsSql('rate.tax_postcode', $adapter->quote($template));
        }

        return '(' . implode(' OR ', $conditions) . ')';
    }

    /**
     * Return the number that a numeric postcode range compares with $postcode, or null when $postcode is not a number.
     *
     * A ZIP+4 postcode such as 90210-1234 compares by its first part.
     */
    protected function _getRangePostcode(string $postcode): ?string
    {
        if (preg_match('/^(\d+)-\d{1,4}$/', $postcode, $matches)) {
            return $matches[1];
        }

        return is_numeric($postcode) ? $postcode : null;
    }

    /**
     * Create search templates for postcode
     *
     * @return list<string>
     */
    protected function _createSearchPostCodeTemplates(string $postcode): array
    {
        $len = Mage::helper('tax')->getPostCodeSubStringLength();
        $strlen = mb_strlen($postcode);
        if ($strlen > $len) {
            $postcode = mb_substr($postcode, 0, $len);
            $strlen = $len;
        }

        $strArr = [(string) $postcode, $postcode . '*'];
        if ($strlen > 1) {
            for ($i = 1; $i < $strlen; $i++) {
                $strArr[] = sprintf('%s*', mb_substr($postcode, 0, - $i));
            }
        }

        return $strArr;
    }

    /**
     * Returns tax rates for request - either pereforms SELECT from DB, or returns already cached result
     * Notice that productClassId due to optimization can be array of ids
     *
     * @param \Maho\DataObject $request
     * @return list<TaxRateRow>
     */
    protected function _getRates($request): array
    {
        // Extract params that influence our SELECT statement and use them to create cache key
        $storeId = Mage::app()->getStore($request->getStore())->getId();
        $customerClassId = $request->getCustomerClassId();
        $countryId = $request->getCountryId();
        $regionId = $request->getRegionId();
        $postcode = trim((string) $request->getPostcode());

        // Process productClassId as it can be array or usual value. Form best key for cache.
        $productClassId = $request->getProductClassId();
        $ids = is_array($productClassId) ? $productClassId : [$productClassId];
        foreach ($ids as $key => $val) {
            $ids[$key] = (int) $val; // Make it integer for equal cache keys even in case of null/false/0 values
        }
        $ids = array_unique($ids);
        sort($ids);
        $productClassKey = implode(',', $ids);

        // Form cache key and either get data from cache or from DB
        $cacheKey = implode('|', [$storeId, $customerClassId, $productClassKey, $countryId, $regionId, $postcode]);

        if (!isset($this->_ratesCache[$cacheKey])) {
            // Make SELECT and get data
            $select = $this->_getReadAdapter()->select();
            $select
                ->from(
                    ['main_table' => $this->getMainTable()],
                    [
                        // Use explicit table.column format for aliases to avoid ambiguous column errors in SQLite UNION ORDER BY
                        'tax_calculation_rate_id' => 'main_table.tax_calculation_rate_id',
                        'tax_calculation_rule_id' => 'main_table.tax_calculation_rule_id',
                        'customer_tax_class_id' => 'main_table.customer_tax_class_id',
                        'product_tax_class_id' => 'main_table.product_tax_class_id',
                    ],
                )
                ->where('customer_tax_class_id = ?', (int) $customerClassId);
            if ($productClassId) {
                $select->where('product_tax_class_id IN (?)', $productClassId);
            }
            $ifnullTitleValue = $this->_getReadAdapter()->getCheckSql(
                'title_table.value IS NULL',
                'rate.code',
                'title_table.value',
            );
            $ruleTableAliasName = $this->_getReadAdapter()->quoteIdentifier('rule.tax_calculation_rule_id');
            $select
                ->join(
                    ['rule' => $this->getTable('tax/tax_calculation_rule')],
                    $ruleTableAliasName . ' = main_table.tax_calculation_rule_id',
                    [
                        'priority' => 'rule.priority',
                        'position' => 'rule.position',
                        'calculate_subtotal' => 'rule.calculate_subtotal',
                    ],
                )
                ->join(
                    ['rate' => $this->getTable('tax/tax_calculation_rate')],
                    'rate.tax_calculation_rate_id = main_table.tax_calculation_rate_id',
                    [
                        'value' => 'rate.rate',
                        'tax_country_id' => 'rate.tax_country_id',
                        'tax_region_id' => 'rate.tax_region_id',
                        'tax_postcode' => 'rate.tax_postcode',
                        'code' => 'rate.code',
                    ],
                )
                ->joinLeft(
                    ['title_table' => $this->getTable('tax/tax_calculation_rate_title')],
                    'rate.tax_calculation_rate_id = title_table.tax_calculation_rate_id '
                    . "AND title_table.store_id = '{$storeId}'",
                    ['title' => $ifnullTitleValue],
                )
                ->where('rate.tax_country_id = ?', $countryId)
                ->where('rate.tax_region_id IN(?)', [0, (int) $regionId]);
            $rangePostcode = $this->_getRangePostcode($postcode);
            $postcodeIsNumeric = $rangePostcode !== null;
            $postcodeIsRange = false;
            if (!$postcodeIsNumeric && preg_match('/^(\d+)-(\d+)$/', $postcode, $matches)) {
                $postcodeIsRange = true;
                $zipFrom = $matches[1];
                $zipTo = $matches[2];
            }

            if ($postcodeIsNumeric || $postcodeIsRange) {
                $selectClone = clone $select;
                $selectClone->where('rate.zip_is_range IS NOT NULL');
            }
            $select->where('rate.zip_is_range IS NULL');

            if ($postcode != '*' || $postcodeIsRange) {
                $select
                    ->where(
                        $this->_getPostcodeCondition(
                            $postcodeIsRange ? [$postcode] : $this->_createSearchPostCodeTemplates($postcode),
                        ),
                        null,
                        Maho\Db\Select::TYPE_CONDITION,
                    );
                if (isset($selectClone) && $postcodeIsNumeric) {
                    $selectClone
                        ->where('? BETWEEN rate.zip_from AND rate.zip_to', $rangePostcode);
                } elseif (isset($selectClone, $zipFrom, $zipTo) && $postcodeIsRange) {
                    $selectClone->where('rate.zip_from >= ?', $zipFrom)
                        ->where('rate.zip_to <= ?', $zipTo);
                }
            }

            /**
             * @see ZF-7592 issue http://framework.zend.com/issues/browse/ZF-7592
             * Pass Select objects instead of strings to union() for SQLite compatibility.
             * SQLite requires ORDER BY columns to exactly match result set column names,
             * and the Select class adds explicit AS aliases when it knows about UNION context.
             */
            if (isset($selectClone) && ($postcodeIsNumeric || $postcodeIsRange)) {
                $select = $this->_getReadAdapter()->select()->union(
                    [
                        $select,
                        $selectClone,
                    ],
                );
            }

            $select->order('priority ' . Maho\Db\Select::SQL_ASC)
                   ->order('tax_calculation_rule_id ' . Maho\Db\Select::SQL_ASC)
                   ->order('tax_country_id ' . Maho\Db\Select::SQL_DESC)
                   ->order('tax_region_id ' . Maho\Db\Select::SQL_DESC)
                   ->order('tax_postcode ' . Maho\Db\Select::SQL_DESC)
                   ->order('value ' . Maho\Db\Select::SQL_DESC);

            $this->_ratesCache[$cacheKey] = array_map($this->_prepareRateRow(...), $this->_getReadAdapter()->fetchAll($select));
        }

        return $this->_ratesCache[$cacheKey];
    }

    /**
     * Convert the columns of a rate row that the calculation reads to their PHP types
     *
     * @param array<string, DbValue> $row
     * @return TaxRateRow
     */
    protected function _prepareRateRow(array $row): array
    {
        return [
            ...$row,
            'code' => (string) $row['code'],
            'title' => (string) $row['title'],
            'position' => (int) $row['position'],
            'priority' => (int) $row['priority'],
            'value' => (string) $row['value'],
            'tax_calculation_rule_id' => (int) $row['tax_calculation_rule_id'],
            'tax_calculation_rate_id' => (int) $row['tax_calculation_rate_id'],
            'calculate_subtotal' => (int) $row['calculate_subtotal'],
        ];
    }

    /**
     * Get rate ids applicable for some address
     *
     * @param \Maho\DataObject $request
     * @return list<int>
     */
    public function getApplicableRateIds($request): array
    {
        $countryId = $request->getCountryId();
        $regionId = $request->getRegionId();
        $postcode = $request->getPostcode();

        $select = $this->_getReadAdapter()->select()
            ->from(['rate' => $this->getTable('tax/tax_calculation_rate')], ['tax_calculation_rate_id'])
            ->where('rate.tax_country_id = ?', $countryId)
            ->where('rate.tax_region_id IN(?)', [0, (int) $regionId]);

        $rangePostcode = $this->_getRangePostcode((string) $postcode);
        $expr = $this->_getWriteAdapter()->getCheckSql(
            'zip_is_range is NULL',
            $this->_getPostcodeCondition($this->_createSearchPostCodeTemplates((string) $postcode)),
            $rangePostcode !== null
                ? $this->_getWriteAdapter()->quoteInto('? BETWEEN rate.zip_from AND rate.zip_to', $rangePostcode)
                : '1 = 0',
        );
        $select->where($expr);
        $select->order('tax_calculation_rate_id');
        return array_map(intval(...), $this->_getReadAdapter()->fetchCol($select));
    }

    /**
     * Calculate rate
     *
     * @param list<TaxRateRow> $rates
     */
    protected function _calculateRate(array $rates): float|int
    {
        $result      = 0;
        $currentRate = 0;
        $countedRates = count($rates);
        for ($i = 0; $i < $countedRates; $i++) {
            $rate       = $rates[$i];
            $rule       = $rate['tax_calculation_rule_id'];
            $value      = $rate['value'];
            $priority   = $rate['priority'];

            while (isset($rates[$i + 1]) && $rates[$i + 1]['tax_calculation_rule_id'] == $rule) {
                $i++;
            }

            $currentRate += $value;

            if (!isset($rates[$i + 1]) || $rates[$i + 1]['priority'] != $priority) {
                if (!empty($rates[$i]['calculate_subtotal'])) {
                    $result += $currentRate;
                } else {
                    $result += $this->_collectPercent($result, $currentRate);
                }
                $currentRate = 0;
            }
        }

        return $result;
    }

    /**
     * Retrieve rate ids
     *
     * @param \Maho\DataObject $request
     * @return list<int>
     */
    public function getRateIds($request): array
    {
        $result = [];
        $rates  = $this->_getRates($request);
        $countedRates = count($rates);
        for ($i = 0; $i < $countedRates; $i++) {
            $rate = $rates[$i];
            $rule = $rate['tax_calculation_rule_id'];
            $result[] = $rate['tax_calculation_rate_id'];
            while (isset($rates[$i + 1]) && $rates[$i + 1]['tax_calculation_rule_id'] == $rule) {
                $i++;
            }
        }

        return $result;
    }

    /**
     * Retrieve rates by customer tax class
     *
     * @param int $customerTaxClass
     * @param int|null $productTaxClass
     * @return list<CustomerTaxClassRate>
     */
    public function getRatesByCustomerTaxClass($customerTaxClass, $productTaxClass = null): array
    {
        $adapter = $this->_getReadAdapter();
        $customerTaxClassId = (int) $customerTaxClass;
        $calcJoinConditions = [
            'calc_table.tax_calculation_rate_id = main_table.tax_calculation_rate_id',
            $adapter->quoteInto('calc_table.customer_tax_class_id = ?', $customerTaxClassId),

        ];
        if ($productTaxClass !== null) {
            $productTaxClassId = (int) $productTaxClass;
            $calcJoinConditions[] = $adapter->quoteInto('calc_table.product_tax_class_id = ?', $productTaxClassId);
        }

        $selectCSP = $adapter->select();
        $selectCSP
            ->from(
                ['main_table' => $this->getTable('tax/tax_calculation_rate')],
                ['country' => 'tax_country_id', 'region_id' => 'tax_region_id', 'postcode' => 'tax_postcode'],
            )
            ->joinInner(
                ['calc_table' => $this->getTable('tax/tax_calculation')],
                implode(' AND ', $calcJoinConditions),
                ['product_class' => 'calc_table.product_tax_class_id'],
            )
            ->joinLeft(
                ['state_table' => $this->getTable('directory/country_region')],
                'state_table.region_id = main_table.tax_region_id',
                ['region_code' => 'state_table.code'],
            )
            ->distinct(true);

        $csp = $adapter->fetchAll($selectCSP);

        $result = [];
        foreach ($csp as $one) {
            $request = new \Maho\DataObject();
            $request->setCountryId($one['country'])
                ->setRegionId($one['region_id'])
                ->setPostcode($one['postcode'])
                ->setCustomerClassId($customerTaxClassId)
                ->setProductClassId($one['product_class']);

            $rate = $this->getRate($request);
            if ($rate) {
                $row = [
                    'value'         => $rate / 100,
                    'country'       => $one['country'],
                    'state'         => $one['region_code'],
                    'postcode'      => $one['postcode'],
                    'product_class' => $one['product_class'],
                ];

                $result[] = $row;
            }
        }

        return $result;
    }
}
