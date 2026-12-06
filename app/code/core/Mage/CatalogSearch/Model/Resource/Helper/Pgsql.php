<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogSearch
 */

/**
 * @phpstan-import-type InsertRow from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_CatalogSearch_Model_Resource_Helper_Pgsql extends Mage_Eav_Model_Resource_Helper_Pgsql
{
    /**
     * Join information for using full text search
     *
     * PostgreSQL uses ts_rank with to_tsvector/to_tsquery for full-text search
     *
     * @param string $table
     * @param string $alias
     * @param Maho\Db\Select $select
     * @return Maho\Db\Expr $select
     */
    public function chooseFulltext($table, $alias, $select): \Maho\Db\Expr
    {
        // PostgreSQL full-text search using ts_rank
        // Note: This requires the data_index column to be searchable text
        $field = new Maho\Db\Expr(
            'ts_rank(to_tsvector(\'simple\', ' . $alias . '.data_index), plainto_tsquery(\'simple\', :query))',
        );
        $select->columns(['relevance' => $field]);
        return $field;
    }

    /**
     * Split $str into words for plainto_tsquery() in chooseFulltext().
     *
     * A word that is shorter than $minWordLength is dropped.
     *
     * @param string $str The source string
     * @param int $maxWordLength The maximum number of words
     * @return array{0: list<string>, 1: array<int|string, string>} the quoted words, and the terms by word
     */
    public function prepareTerms(string $str, int $maxWordLength = 0, int $minWordLength = 0): array
    {
        $terms = [];
        preg_match_all('/[\w]+/u', $str, $matches);
        foreach ($matches[0] as $word) {
            if (mb_strlen($word) >= $minWordLength) {
                $terms[$word] = $word;
            }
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
     *
     * PostgreSQL doesn't have FIELD() function, use CASE WHEN instead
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
