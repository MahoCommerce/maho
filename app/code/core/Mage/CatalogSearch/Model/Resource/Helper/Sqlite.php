<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogSearch
 */

/**
 * @phpstan-import-type InsertRow from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_CatalogSearch_Model_Resource_Helper_Sqlite extends Mage_Eav_Model_Resource_Helper_Sqlite
{
    /**
     * Join information for using full text search
     * SQLite uses FTS5 for full text search, but we fall back to LIKE for compatibility
     *
     * @param string $table
     * @param string $alias
     * @param Maho\Db\Select $select
     * @return Maho\Db\Expr $select
     */
    public function chooseFulltext($table, $alias, $select): \Maho\Db\Expr
    {
        // SQLite has no MATCH AGAINST. Wrap the bound :query with % wildcards
        // so LIKE matches the term anywhere inside data_index, without the
        // wildcards LIKE requires an exact full-string match and never hits.
        // NULLIF makes an empty :query match no row, as MATCH AGAINST('') does on MySQL.
        $field = new Maho\Db\Expr('CASE WHEN ' . $alias . ".data_index LIKE '%' || NULLIF(:query, '') || '%' THEN 1 ELSE 0 END");
        $select->columns(['relevance' => $field]);
        return $field;
    }

    /**
     * Split $str into words for the LIKE condition of chooseFulltext().
     *
     * A word that holds only operator or bracket characters, or that is shorter than $minWordLength, is dropped.
     *
     * @param string $str The source string
     * @param int $maxWordLength The maximum number of words
     * @return array{0: list<string>, 1: array<int|string, string>} the quoted words, and the terms by word
     */
    public function prepareTerms(string $str, int $maxWordLength = 0, int $minWordLength = 0): array
    {
        $terms = [];
        preg_match_all('/([\(\)]|[\"\'][^"\']*[\"\']|[^\s\"\(\)]*)/uis', $str, $matches);
        foreach ($matches[1] as $word) {
            $word = str_replace('"', '', trim($word));
            if (strspn($word, '+-|<>~*()') === strlen($word) || mb_strlen($word) < $minWordLength) {
                continue;
            }
            $terms[$word] = $word;
        }
        if ($maxWordLength && count($terms) > $maxWordLength) {
            $terms = array_slice($terms, 0, $maxWordLength);
        }
        return [array_values($terms), $terms];
    }

    /**
     * Use sql compatible with Full Text indexes
     *
     * @param string $table The table to insert data into.
     * @param InsertRow|array<int, InsertRow> $data Column-value pairs or array of column-value pairs.
     * @param array<int|string, string|int|float|\Maho\Db\Expr> $fields update fields pairs or values
     * @return int The number of affected rows.
     */
    public function insertOnDuplicate(string $table, array $data, array $fields = []): int
    {
        return $this->_getWriteAdapter()->insertOnDuplicate($table, $data, $fields);
    }

    /**
     * Get field expression for order by
     * SQLite doesn't have FIELD() function, use CASE expression instead
     *
     * @param list<int> $orderedIds the IDs, in the order of the result
     */
    public function getFieldOrderExpression(string $fieldName, array $orderedIds): string
    {
        if (empty($orderedIds)) {
            return '0';
        }

        $fieldName = $this->_getWriteAdapter()->quoteIdentifier($fieldName);
        $cases = [];
        foreach ($orderedIds as $position => $id) {
            $cases[] = sprintf('WHEN %s = %s THEN %d', $fieldName, $this->_getReadAdapter()->quote($id), $position);
        }
        return 'CASE ' . implode(' ', $cases) . ' ELSE ' . count($orderedIds) . ' END';
    }
}
