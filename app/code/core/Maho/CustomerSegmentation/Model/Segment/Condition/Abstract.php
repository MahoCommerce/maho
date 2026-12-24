<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_CustomerSegmentation
 */

declare(strict_types=1);

abstract class Maho_CustomerSegmentation_Model_Segment_Condition_Abstract extends Mage_Rule_Model_Condition_Abstract
{
    abstract public function getConditionsSql(\Maho\Db\Adapter\AdapterInterface $adapter, ?int $websiteId = null): string|false;

    public function getMappedSqlOperator(): string
    {
        $operator = $this->getOperator();
        $value = $this->getValue();

        // Fallback to default operator if none is set
        if (empty($operator)) {
            return '=';
        }

        return match ($operator) {
            '==' => $this->getEqualityOperator($value),
            '!=' => $this->getInequalityOperator($value),
            '>=' => '>=',
            '<=' => '<=',
            '>' => '>',
            '<' => '<',
            '{}' => 'LIKE',
            '!{}' => 'NOT LIKE',
            '()' => 'IN',
            '!()' => 'NOT IN',
            default => throw new UnexpectedValueException('Unknown condition operator'),
        };
    }

    protected function getEqualityOperator(mixed $value): string
    {
        if (is_array($value) && count($value) > 1) {
            return 'IN';
        }
        return '=';
    }

    protected function getInequalityOperator(mixed $value): string
    {
        if (is_array($value) && count($value) > 1) {
            return 'NOT IN';
        }
        return '!=';
    }

<<<<<<< HEAD
    public function prepareValueForSql(mixed $value, string $operator): mixed
    {
        return match ($operator) {
            'LIKE', 'NOT LIKE' => '%' . $value . '%',
            'IN', 'NOT IN' => is_array($value) ? array_map(trim(...), $value) : array_map(trim(...), explode(',', $value)),
=======
    /**
     * @param array<float|int|string>|bool|float|int|string|null $value
     * @return array<float|int|string>|bool|float|int|string|null
     */
    public function prepareValueForSql(array|bool|float|int|string|null $value, string $operator): array|bool|float|int|string|null
    {
        return match ($operator) {
            'LIKE', 'NOT LIKE' => '%' . (is_array($value) ? implode(',', $value) : (string) $value) . '%',
            // A number stays a number: SQLite does not find a total that is equal to the text '10.5'
            'IN', 'NOT IN' => $this->getInputType() === 'numeric' ? $this->prepareNumericValue($value, $operator) : array_map(
                fn(float|int|string $item): float|int|string => is_string($item) ? trim($item) : $item,
                is_array($value) ? $value : explode(',', (string) $value),
            ),
>>>>>>> 1ae9cb37 (Fixed customer segments accepting an operator that the form does not offer, and "is one of" lists of numbers failing or using only one number (#2194))
            default => $value,
        };
    }

    /**
     * Prepare numeric value for SQL (cast string to float for SQLite compatibility).
     * For "is one of" and "is not one of", return each number of the list, and skip an item that is not a number.
     * A list without a number throws an exception.
     * A comma or a semicolon separates the items, as in other rule conditions.
     *
     * @param array<float|int|string>|bool|float|int|string|null $value
     * @return float|int|list<float|int>
     */
<<<<<<< HEAD
    protected function prepareNumericValue(mixed $value): float|int
=======
    protected function prepareNumericValue(array|bool|float|int|string|null $value, string $operator = '='): float|int|array
>>>>>>> 1ae9cb37 (Fixed customer segments accepting an operator that the form does not offer, and "is one of" lists of numbers failing or using only one number (#2194))
    {
        $toNumber = function (bool|float|int|string|null $item): float|int {
            $number = is_numeric($item) ? $item + 0 : (float) $item;
            return is_finite($number) ? $number : 0;
        };
        if (in_array($operator, ['IN', 'NOT IN'], true)) {
            $items = is_array($value) ? $value : preg_split('/[,;]/', (string) $value);
            $numbers = array_map($toNumber, array_values(array_filter($items, is_numeric(...))));
            // An empty list matches nothing, so a "FALSE" group around it would match every customer
            if (!$numbers) {
                Mage::throwException(Mage::helper('customersegmentation')->__('A segment condition has a list without a number.'));
            }
            return $numbers;
        }
        return $toNumber(is_array($value) ? (reset($value) ?: 0) : $value);
    }

<<<<<<< HEAD
    protected function buildSqlCondition(\Maho\Db\Adapter\AdapterInterface $adapter, string $field, string $operator, mixed $value): string
=======
    /**
     * @param array<float|int|string>|bool|float|int|string|null $value
     */
    protected function buildSqlCondition(\Maho\Db\Adapter\AdapterInterface $adapter, string $field, string $operator, array|bool|float|int|string|null $value): string
>>>>>>> 1ae9cb37 (Fixed customer segments accepting an operator that the form does not offer, and "is one of" lists of numbers failing or using only one number (#2194))
    {
        if (empty($operator)) {
            $operator = '=';
        }

        $value = $this->prepareValueForSql($value, $operator);

<<<<<<< HEAD
        return match ($operator) {
            'IN', 'NOT IN' => $adapter->quoteInto("{$field} {$operator} (?)", $value),
            // The adapter ignores case on every engine: a plain LIKE does on MySQL and SQLite, but not on PostgreSQL.
            'LIKE' => $adapter->prepareSqlCondition($field, ['like' => $value]),
            'NOT LIKE' => $adapter->prepareSqlCondition($field, ['nlike' => $value]),
            'IS', 'IS NOT' => "{$field} {$operator} {$value}",
            default => $adapter->quoteInto("{$field} {$operator} ?", $value),
=======
        // The adapter writes the operator, so $operator never becomes a part of the SQL
        $key = match ($operator) {
            '=' => 'eq',
            '!=' => 'neq',
            '>=' => 'gteq',
            '<=' => 'lteq',
            '>' => 'gt',
            '<' => 'lt',
            'LIKE' => 'like',
            'NOT LIKE' => 'nlike',
            'IN' => 'in',
            'NOT IN' => 'nin',
            default => throw new UnexpectedValueException('Unknown SQL operator'),
>>>>>>> 1ae9cb37 (Fixed customer segments accepting an operator that the form does not offer, and "is one of" lists of numbers failing or using only one number (#2194))
        };
        return $adapter->prepareSqlCondition($field, [$key => $value]);
    }

    protected function getCustomerTable(): string
    {
        return Mage::getSingleton('core/resource')->getTableName('customer/entity');
    }

    protected function getCustomerAttributeTable(string $attributeCode): array|false
    {
        $attribute = Mage::getSingleton('eav/config')
            ->getAttribute('customer', $attributeCode);

        if (!$attribute) {
            return false;
        }

        return [
            'table' => $attribute->getBackendTable(),
            'attribute_id' => $attribute->getId(),
        ];
    }

    protected function getOrderTable(): string
    {
        return Mage::getSingleton('core/resource')->getTableName('sales/order');
    }

    protected function getQuoteTable(): string
    {
        return Mage::getSingleton('core/resource')->getTableName('sales/quote');
    }

    protected function getCustomerAddressAttributeTable(string $attributeCode): array|false
    {
        $attribute = Mage::getSingleton('eav/config')
            ->getAttribute('customer_address', $attributeCode);

        if (!$attribute) {
            return false;
        }

        return [
            'table' => $attribute->getBackendTable(),
            'attribute_id' => $attribute->getId(),
        ];
    }

    #[\Override]
    public function asHtml(): string
    {
        $html = $this->getTypeElement()->getHtml()
                . Mage::helper('customersegmentation')->__(
                    'If %s %s %s',
                    $this->getAttributeElement()->getHtml(),
                    $this->getOperatorElement()->getHtml(),
                    $this->getValueElement()->getHtml(),
                );

        if ($this->getId() != '1') {
            $html .= $this->getRemoveLinkHtml();
        }

        return $html;
    }

    /**
     * Keep only the rows of the stores that use the base currency of the website, so that the amounts add up in one currency.
     */
    protected function filterCurrencyStores(\Maho\Db\Select $select, string $alias, ?int $websiteId): void
    {
        if ($websiteId) {
            $select->where("{$alias}.store_id IN (?)", $this->getCurrencyStoreIds($websiteId));
        }
    }

    /**
     * Return the IDs of the stores of all websites that use the base currency of the website.
     * With a global price scope, every website uses the same base currency.
     *
     * @return list<int>
     */
    protected function getCurrencyStoreIds(int $websiteId): array
    {
        $currency = Mage::app()->getWebsite($websiteId)->getBaseCurrencyCode();
        $storeIds = [];
        foreach (Mage::app()->getWebsites() as $website) {
            if ($website->getBaseCurrencyCode() === $currency) {
                array_push($storeIds, ...array_map(intval(...), $website->getStoreIds()));
            }
        }
        return $storeIds;
    }

    /**
     * Return the value name with the base currency code after it, when all websites of the segment use the same base currency.
     * An amount condition compares the base currency amounts of the orders of each website.
     */
    protected function getAmountValueName(): string
    {
        $valueName = $this->getValueName();
        $websites = Mage::app()->getWebsites();
        $rule = $this->getRule();
        if ($rule instanceof Maho_CustomerSegmentation_Model_Segment && $rule->getWebsiteIds() !== []) {
            $websites = array_intersect_key($websites, array_flip($rule->getWebsiteIds()));
        }
        $codes = array_unique(array_map(fn(Mage_Core_Model_Website $website): string => (string) $website->getBaseCurrencyCode(), $websites));
        return count($codes) === 1 ? $valueName . ' ' . reset($codes) : $valueName;
    }

    #[\Override]
    public function loadArray($arr, string $key = 'conditions'): self
    {
        $this->setData($key, $arr);

        return parent::loadArray($arr);
    }
}
