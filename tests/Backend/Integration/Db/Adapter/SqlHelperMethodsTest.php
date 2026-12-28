<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\Db\Adapter\AdapterInterface;
use Maho\Db\Expr;

uses(Tests\MahoBackendTestCase::class);

beforeEach(function (): void {
    $this->adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
});

describe('SQL Helper Methods - String Functions', function (): void {
    it('generates CONCAT SQL correctly', function (): void {
        $expr = $this->adapter->getConcatSql(['firstname', 'lastname'], ' ');

        $result = $this->adapter->fetchOne(
            "SELECT {$expr} as full_name FROM (SELECT 'John' as firstname, 'Doe' as lastname) as t",
        );

        expect($result)->toBe('John Doe');
    });

    it('concatenates without separator', function (): void {
        $expr = $this->adapter->getConcatSql(['firstname', 'lastname']);

        $result = $this->adapter->fetchOne(
            "SELECT {$expr} as full_name FROM (SELECT 'John' as firstname, 'Doe' as lastname) as t",
        );

        expect($result)->toBe('JohnDoe');
    });

    it('gets string length correctly', function (): void {
        $expr = $this->adapter->getLengthSql('email');

        $result = $this->adapter->fetchOne(
            "SELECT {$expr} as length FROM (SELECT 'test@example.com' as email) as t",
        );

        expect((int) $result)->toBe(16);
    });

    it('extracts substring correctly', function (): void {
        $expr = $this->adapter->getSubstringSql('email', 1, 4);

        $result = $this->adapter->fetchOne(
            "SELECT {$expr} as substr FROM (SELECT 'test@example.com' as email) as t",
        );

        expect($result)->toBe('test');
    });

    it('extracts substring from position to end', function (): void {
        $expr = $this->adapter->getSubstringSql('email', 6);

        $result = $this->adapter->fetchOne(
            "SELECT {$expr} as substr FROM (SELECT 'test@example.com' as email) as t",
        );

        expect($result)->toBe('example.com');
    });
});

describe('SQL Helper Methods - Conditional Logic', function (): void {
    it('picks the value of getCheckSql() by the condition', function (string $condition, string $true, string $false, string $from, string $expected): void {
        $expr = $this->adapter->getCheckSql($condition, $true, $false);

        $result = $this->adapter->fetchOne("SELECT {$expr} AS checked FROM ({$from}) AS t");

        expect((string) $result)->toBe($expected);
    })->with([
        'a true condition' => ['status = 1', "'Active'", "'Inactive'", 'SELECT 1 AS status', 'Active'],
        'a false condition' => ['status = 1', "'Active'", "'Inactive'", 'SELECT 0 AS status', 'Inactive'],
        'numeric values' => ['qty > 0', '1', '0', 'SELECT 5 AS qty', '1'],
    ]);

    it('generates CASE SQL for multiple conditions', function (): void {
        $valueName = 'status';
        $casesResults = [
            1 => $this->adapter->quote('Pending'),
            2 => $this->adapter->quote('Processing'),
            3 => $this->adapter->quote('Complete'),
        ];
        $defaultValue = $this->adapter->quote('Unknown');

        $expr = $this->adapter->getCaseSql($valueName, $casesResults, $defaultValue);

        // Test case 1
        $result = $this->adapter->fetchOne(
            "SELECT {$expr} as status_text FROM (SELECT 1 as status) as t",
        );
        expect($result)->toBe('Pending');

        // Test case 2
        $result = $this->adapter->fetchOne(
            "SELECT {$expr} as status_text FROM (SELECT 2 as status) as t",
        );
        expect($result)->toBe('Processing');

        // Test default
        $result = $this->adapter->fetchOne(
            "SELECT {$expr} as status_text FROM (SELECT 99 as status) as t",
        );
        expect($result)->toBe('Unknown');
    });

    it('handles IFNULL correctly', function (): void {
        $expr = $this->adapter->getIfNullSql('middle_name', $this->adapter->quote('N/A'));

        $result = $this->adapter->fetchOne(
            "SELECT {$expr} as middle FROM (SELECT NULL as middle_name) as t",
        );

        expect($result)->toBe('N/A');
    });

    it('returns value when not null in IFNULL', function (): void {
        $expr = $this->adapter->getIfNullSql('middle_name', $this->adapter->quote('N/A'));

        $result = $this->adapter->fetchOne(
            "SELECT {$expr} as middle FROM (SELECT 'James' as middle_name) as t",
        );

        expect($result)->toBe('James');
    });
});

describe('SQL Helper Methods - Date Functions', function (): void {
    it('adds days to date', function (): void {
        $expr = $this->adapter->getDateAddSql(
            $this->adapter->quote('2025-01-01'),
            7,
            AdapterInterface::INTERVAL_DAY,
        );

        $result = $this->adapter->fetchOne("SELECT {$expr} as new_date");

        expect($result)->toBe('2025-01-08');
    });

    it('adds months to date', function (): void {
        $expr = $this->adapter->getDateAddSql(
            $this->adapter->quote('2025-01-15'),
            2,
            AdapterInterface::INTERVAL_MONTH,
        );

        $result = $this->adapter->fetchOne("SELECT {$expr} as new_date");

        expect($result)->toContain('2025-03');
    });

    it('adds seconds to a date and time and keeps the time', function (): void {
        $expr = $this->adapter->getDateTimeAddSql(
            $this->adapter->quote('2025-01-01 22:30:00'),
            7200,
            AdapterInterface::INTERVAL_SECOND,
        );

        $result = $this->adapter->fetchOne("SELECT {$expr} as new_date");

        expect(substr((string) $result, 0, 19))->toBe('2025-01-02 00:30:00');
    });

    it('subtracts a negative interval from a date and time and keeps the time', function (): void {
        // A time zone west of UTC gives a negative offset
        $expr = $this->adapter->getDateTimeAddSql(
            $this->adapter->quote('2025-01-02 00:30:00'),
            -7200,
            AdapterInterface::INTERVAL_SECOND,
        );

        $result = $this->adapter->fetchOne("SELECT {$expr} as new_date");

        expect(substr((string) $result, 0, 19))->toBe('2025-01-01 22:30:00');
    });

    it('formats the hour of a date with literal minutes', function (): void {
        $expr = $this->adapter->getDateFormatSql(
            $this->adapter->quote('2025-01-15 14:30:45'),
            '%Y-%m-%d %H:00',
        );

        $result = $this->adapter->fetchOne("SELECT {$expr} as hour");

        expect($result)->toBe('2025-01-15 14:00');
    });

    it('subtracts days from date', function (): void {
        $expr = $this->adapter->getDateSubSql(
            $this->adapter->quote('2025-01-10'),
            5,
            AdapterInterface::INTERVAL_DAY,
        );

        $result = $this->adapter->fetchOne("SELECT {$expr} as new_date");

        expect($result)->toBe('2025-01-05');
    });

    it('formats date correctly', function (): void {
        $expr = $this->adapter->getDateFormatSql(
            $this->adapter->quote('2025-01-15 14:30:45'),
            '%Y-%m-%d',
        );

        $result = $this->adapter->fetchOne("SELECT {$expr} as formatted_date");

        expect($result)->toBe('2025-01-15');
    });

    it('extracts date part from datetime', function (): void {
        $expr = $this->adapter->getDatePartSql(
            $this->adapter->quote('2025-01-15 14:30:45'),
        );

        $result = $this->adapter->fetchOne("SELECT {$expr} as date_only");

        expect($result)->toBe('2025-01-15');
    });

    it('extracts a part of a date', function (string $date, string $unit, int $expected): void {
        $expr = $this->adapter->getDateExtractSql($this->adapter->quote($date), $unit);

        expect((int) $this->adapter->fetchOne("SELECT {$expr} AS part"))->toBe($expected);
    })->with([
        'year' => ['2025-01-15', AdapterInterface::INTERVAL_YEAR, 2025],
        'month' => ['2025-03-15', AdapterInterface::INTERVAL_MONTH, 3],
    ]);

    it('converts to unix timestamp', function (): void {
        $expr = $this->adapter->getUnixTimestamp(
            $this->adapter->quote('2025-01-01 00:00:00'),
        );

        $result = $this->adapter->fetchOne("SELECT {$expr} as timestamp");

        expect((int) $result)->toBe(1735689600);
    });

    it('converts from unix timestamp', function (): void {
        $expr = $this->adapter->fromUnixtime(1735689600);

        $result = $this->adapter->fetchOne("SELECT {$expr} as datetime");

        expect($result)->toContain('2025-01-01');
    });
});

describe('SQL Helper Methods - Aggregate Functions', function (): void {
    it('calculates LEAST of multiple values', function (): void {
        $expr = $this->adapter->getLeastSql(['10', '5', '20', '3']);

        $result = $this->adapter->fetchOne("SELECT {$expr} as min_value");

        expect((int) $result)->toBe(3);
    });

    it('calculates GREATEST of multiple values', function (): void {
        $expr = $this->adapter->getGreatestSql(['10', '5', '20', '3']);

        $result = $this->adapter->fetchOne("SELECT {$expr} as max_value");

        expect((int) $result)->toBe(20);
    });

    it('calculates standard deviation', function (): void {
        $expr = $this->adapter->getStandardDeviationSql('value');

        $result = $this->adapter->fetchOne(
            "SELECT {$expr} as stddev FROM (
                SELECT 10 as value UNION ALL
                SELECT 20 UNION ALL
                SELECT 30 UNION ALL
                SELECT 40 UNION ALL
                SELECT 50
            ) as t",
        );

        // Standard deviation should be calculated (MySQL may use population or sample stddev)
        // SQLite doesn't have native STDDEV, so it may return NULL or 0
        if ($this->adapter instanceof \Maho\Db\Adapter\Pdo\Sqlite) {
            // SQLite doesn't support STDDEV natively
            expect($result === null || (float) $result === 0.0)->toBeTrue();
        } else {
            expect((float) $result)->toBeGreaterThan(10.0);
            expect((float) $result)->toBeLessThan(20.0);
        }
    });
});

describe('SQL Helper Methods - Expr Objects', function (): void {
    it('does not quote Expr objects', function (): void {
        $expr = new Expr('COUNT(*)');
        $quoted = $this->adapter->quote($expr);

        expect($quoted)->toBe('COUNT(*)');
    });

    it('handles Expr in quoteInto', function (): void {
        $expr = new Expr('NOW()');
        $sql = $this->adapter->quoteInto('created_at < ?', $expr);

        expect($sql)->toBe('created_at < NOW()');
    });

    it('uses Expr in complex queries', function (): void {
        // Use database-agnostic helper method for Unix timestamp
        $expr = $this->adapter->getUnixTimestampExpr();

        $result = $this->adapter->fetchOne("SELECT {$expr} as ts");

        expect((int) $result)->toBeGreaterThan(1700000000); // After 2023
    });
});

describe('SQL Helper Methods - JSON Functions', function (): void {
    beforeEach(function (): void {
        $table = $this->adapter->newTable('test_json_helpers');
        $table->addColumn('id', \Maho\Db\Ddl\Table::TYPE_INTEGER, null, [
            'identity' => true,
            'unsigned' => true,
            'nullable' => false,
            'primary'  => true,
        ]);
        $table->addColumn('data', \Maho\Db\Ddl\Table::TYPE_TEXT, null, [
            'nullable' => false,
        ]);
        $this->adapter->dropTemporaryTable('test_json_helpers');
        $this->adapter->createTemporaryTable($table);

        $this->adapter->insertMultiple('test_json_helpers', [
            ['data' => '{"name":"Alice","age":30}'],
            ['data' => '{"address":{"city":"Paris","zip":"75001"}}'],
            ['data' => '{"tags":["php","js","sql"]}'],
            ['data' => '{"attribute":"sku","value":"ABC123"}'],
            ['data' => '{"type":"combine","conditions":[{"type":"condition","attribute":"sku","value":"ABC"}]}'],
            ['data' => '{"conditions":[{"conditions":[{"conditions":[{"attribute":"weight"}]}]}]}'],
            ['data' => '{"status":"active","name":"Test"}'],
            ['data' => '{"scores":[10,20,30]}'],
            ['data' => '["apple","banana","cherry"]'],
            ['data' => '{"conditions":[{"attribute":"8\\" bolt","value":"test"}]}'],
            ['data' => '{"conditions":[{"attribute":"back\\\\slash","value":"test"}]}'],
            ['data' => '{"conditions":[{"attribute":"special_price","value":"99"}]}'],
        ]);
    });

    afterEach(function (): void {
        $this->adapter->dropTemporaryTable('test_json_helpers');
    });

    // --- getJsonExtractExpr ---

    it('extracts a top-level string value from JSON', function (): void {
        $expr = $this->adapter->getJsonExtractExpr('data', '$.name');

        $result = $this->adapter->fetchOne(
            "SELECT {$expr} AS val FROM test_json_helpers WHERE id = 1",
        );

        expect($result)->toBe('Alice');
    });

    it('extracts a numeric value from JSON', function (): void {
        $expr = $this->adapter->getJsonExtractExpr('data', '$.age');

        $result = $this->adapter->fetchOne(
            "SELECT {$expr} AS val FROM test_json_helpers WHERE id = 1",
        );

        expect((int) $result)->toBe(30);
    });

    it('extracts a nested value from JSON', function (): void {
        $expr = $this->adapter->getJsonExtractExpr('data', '$.address.city');

        $result = $this->adapter->fetchOne(
            "SELECT {$expr} AS val FROM test_json_helpers WHERE id = 2",
        );

        expect($result)->toBe('Paris');
    });

    it('returns null for missing JSON path', function (): void {
        $expr = $this->adapter->getJsonExtractExpr('data', '$.missing');

        $result = $this->adapter->fetchOne(
            "SELECT {$expr} AS val FROM test_json_helpers WHERE id = 1",
        );

        expect($result)->toBeNull();
    });

    it('extracts a value by array index from JSON', function (): void {
        $expr = $this->adapter->getJsonExtractExpr('data', '$.tags[1]');

        $result = $this->adapter->fetchOne(
            "SELECT {$expr} AS val FROM test_json_helpers WHERE id = 3",
        );

        expect($result)->toBe('js');
    });

    // --- getJsonSearchExpr ---

    it('finds a value at an exact JSON path', function (): void {
        $expr = $this->adapter->getJsonSearchExpr('data', 'sku', '$.attribute');

        $result = $this->adapter->fetchOne(
            "SELECT id FROM test_json_helpers WHERE id = 4 AND {$expr}",
        );

        expect((int) $result)->toBe(4);
    });

    it('does not find a non-matching value at exact path', function (): void {
        $expr = $this->adapter->getJsonSearchExpr('data', 'color', '$.attribute');

        $result = $this->adapter->fetchOne(
            "SELECT id FROM test_json_helpers WHERE id = 4 AND {$expr}",
        );

        expect($result)->toBeFalsy();
    });

    it('finds a value with recursive wildcard search', function (): void {
        $expr = $this->adapter->getJsonSearchExpr('data', 'sku', '$**.attribute');

        $result = $this->adapter->fetchOne(
            "SELECT id FROM test_json_helpers WHERE id = 5 AND {$expr}",
        );

        expect((int) $result)->toBe(5);
    });

    it('does not find a missing value with recursive wildcard', function (): void {
        $expr = $this->adapter->getJsonSearchExpr('data', 'color', '$**.attribute');

        $result = $this->adapter->fetchOne(
            "SELECT id FROM test_json_helpers WHERE id = 5 AND {$expr}",
        );

        expect($result)->toBeFalsy();
    });

    it('finds a deeply nested value with recursive wildcard', function (): void {
        $expr = $this->adapter->getJsonSearchExpr('data', 'weight', '$**.attribute');

        $result = $this->adapter->fetchOne(
            "SELECT id FROM test_json_helpers WHERE id = 6 AND {$expr}",
        );

        expect((int) $result)->toBe(6);
    });

    it('filters rows using recursive wildcard in WHERE clause', function (): void {
        $expr = $this->adapter->getJsonSearchExpr('data', 'sku', '$**.attribute');

        $results = $this->adapter->fetchCol(
            "SELECT id FROM test_json_helpers WHERE {$expr} ORDER BY id",
        );

        expect(array_map(intval(...), $results))->toBe([4, 5]);
    });

    it('finds a value containing double quotes with recursive wildcard', function (): void {
        $expr = $this->adapter->getJsonSearchExpr('data', '8" bolt', '$**.attribute');

        $result = $this->adapter->fetchOne(
            "SELECT id FROM test_json_helpers WHERE id = 10 AND {$expr}",
        );

        expect((int) $result)->toBe(10);
    });

    it('finds a value containing backslashes with recursive wildcard', function (): void {
        $expr = $this->adapter->getJsonSearchExpr('data', 'back\\slash', '$**.attribute');

        $result = $this->adapter->fetchOne(
            "SELECT id FROM test_json_helpers WHERE id = 11 AND {$expr}",
        );

        expect((int) $result)->toBe(11);
    });

    // --- getJsonContainsExpr ---

    it('checks if JSON contains a string at a path', function (): void {
        $expr = $this->adapter->getJsonContainsExpr('data', '"active"', '$.status');

        $result = $this->adapter->fetchOne(
            "SELECT id FROM test_json_helpers WHERE id = 7 AND {$expr}",
        );

        expect((int) $result)->toBe(7);
    });

    it('checks if JSON array contains a value', function (): void {
        $expr = $this->adapter->getJsonContainsExpr('data', '"js"', '$.tags');

        $result = $this->adapter->fetchOne(
            "SELECT id FROM test_json_helpers WHERE id = 3 AND {$expr}",
        );

        expect((int) $result)->toBe(3);
    });

    it('does not find a missing value in JSON array', function (): void {
        $expr = $this->adapter->getJsonContainsExpr('data', '"ruby"', '$.tags');

        $result = $this->adapter->fetchOne(
            "SELECT id FROM test_json_helpers WHERE id = 3 AND {$expr}",
        );

        expect($result)->toBeFalsy();
    });

    it('checks if top-level JSON array contains a value', function (): void {
        $expr = $this->adapter->getJsonContainsExpr('data', '"banana"');

        $result = $this->adapter->fetchOne(
            "SELECT id FROM test_json_helpers WHERE id = 9 AND {$expr}",
        );

        expect((int) $result)->toBe(9);
    });

    it('checks if JSON contains a numeric value', function (): void {
        $expr = $this->adapter->getJsonContainsExpr('data', '20', '$.scores');

        $result = $this->adapter->fetchOne(
            "SELECT id FROM test_json_helpers WHERE id = 8 AND {$expr}",
        );

        expect((int) $result)->toBe(8);
    });

    it('does not false-positive on substring attribute matches with recursive wildcard', function (): void {
        // "price" should NOT match row 12 which has "special_price"
        // This was a bug with the old LIKE '%"attribute":"price"%' approach
        $expr = $this->adapter->getJsonSearchExpr('data', 'price', '$**.attribute');

        $result = $this->adapter->fetchOne(
            "SELECT id FROM test_json_helpers WHERE id = 12 AND {$expr}",
        );

        expect($result)->toBeFalsy();
    });

    it('throws on wildcard path in getJsonContainsExpr', function (): void {
        expect(fn() => $this->adapter->getJsonContainsExpr('data', '"test"', '$**.key'))
            ->toThrow(\InvalidArgumentException::class);
    });

    it('throws on wildcard path in getJsonExtractExpr on PostgreSQL', function (): void {
        if (!$this->adapter instanceof \Maho\Db\Adapter\Pdo\Pgsql) {
            $this->markTestSkipped('PostgreSQL-specific test');
        }
        expect(fn() => $this->adapter->getJsonExtractExpr('data', '$**.key'))
            ->toThrow(\InvalidArgumentException::class);
    });
});
