<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 Tony MageMEGA <https://magemega.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\SchemaEditor;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Schema\TableEditor;
use Doctrine\DBAL\Types\Types;
use Maho\Db\Schema;

return function (SchemaEditor $schema): void {
    $foreignKeys = static function (TableEditor $editor): void {
        foreach (['product_id' => ['catalog_product_entity', 'entity_id'], 'website_id' => ['core_website', 'website_id'], 'customer_group_id' => ['customer_group', 'customer_group_id']] as $column => [$table, $key]) {
            $editor->addForeignKeyConstraint(
                ForeignKeyConstraint::editor()
                    ->setUnquotedReferencingColumnNames($column)
                    ->setUnquotedReferencedTableName($table)
                    ->setUnquotedReferencedColumnNames($key)
                    ->setOnUpdateAction(ReferentialAction::CASCADE)
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            );
        }
    };

    $history = Table::editor()
        ->setUnquotedName('price_history')
        ->addColumn(Schema::column('history_id', Types::INTEGER, unsigned: true, autoincrement: true))
        ->addColumn(Schema::column('product_id', Types::INTEGER, unsigned: true))
        ->addColumn(Schema::column('website_id', Types::SMALLINT, unsigned: true))
        ->addColumn(Schema::column('customer_group_id', Types::SMALLINT, unsigned: true))
        ->addColumn(Schema::column('price', Types::DECIMAL, precision: 12, scale: 4, notNull: false))
        ->addColumn(Schema::column('final_price', Types::DECIMAL, precision: 12, scale: 4, notNull: false))
        ->addColumn(Schema::column('min_price', Types::DECIMAL, precision: 12, scale: 4, notNull: false))
        ->addColumn(Schema::column('is_reduced', Types::SMALLINT, unsigned: true, default: 0))
        ->addColumn(Schema::column('recorded_at', Types::DATETIME_IMMUTABLE))
        ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('history_id')->create())
        ->addIndex(Index::editor()->setUnquotedColumnNames('product_id', 'website_id', 'customer_group_id', 'recorded_at'))
        ->addIndex(Index::editor()->setUnquotedColumnNames('recorded_at'))
        ->setComment('Price History');
    $foreignKeys($history);
    $schema->addTable($history->create());

    $reference = Table::editor()
        ->setUnquotedName('price_history_reference')
        ->addColumn(Schema::column('product_id', Types::INTEGER, unsigned: true))
        ->addColumn(Schema::column('website_id', Types::SMALLINT, unsigned: true))
        ->addColumn(Schema::column('customer_group_id', Types::SMALLINT, unsigned: true))
        ->addColumn(Schema::column('price', Types::DECIMAL, precision: 12, scale: 4, notNull: false))
        ->addColumn(Schema::column('final_price', Types::DECIMAL, precision: 12, scale: 4, notNull: false))
        ->addColumn(Schema::column('min_price', Types::DECIMAL, precision: 12, scale: 4, notNull: false))
        ->addColumn(Schema::column('is_reduced', Types::SMALLINT, unsigned: true, default: 0))
        ->addColumn(Schema::column('compared_price', Types::DECIMAL, precision: 12, scale: 4, notNull: false))
        ->addColumn(Schema::column('lowest_price', Types::DECIMAL, precision: 12, scale: 4, notNull: false))
        ->addColumn(Schema::column('reference_price', Types::DECIMAL, precision: 12, scale: 4, notNull: false))
        ->addColumn(Schema::column('discount_percent', Types::SMALLINT, unsigned: true, notNull: false))
        ->addColumn(Schema::column('reduction_started_at', Types::DATETIME_IMMUTABLE))
        ->addColumn(Schema::column('period_started_at', Types::DATETIME_IMMUTABLE, notNull: false))
        ->addColumn(Schema::column('coverage_complete', Types::SMALLINT, unsigned: true, default: 0))
        ->addColumn(Schema::column('is_noncompliant', Types::SMALLINT, unsigned: true, default: 0))
        ->addColumn(Schema::column('computed_at', Types::DATETIME_IMMUTABLE))
        ->addPrimaryKeyConstraint(
            PrimaryKeyConstraint::editor()->setUnquotedColumnNames('product_id', 'website_id', 'customer_group_id')->create(),
        )
        ->addIndex(Index::editor()->setUnquotedColumnNames('website_id', 'customer_group_id', 'is_noncompliant'))
        ->setComment('Price History Reference Prices');
    $foreignKeys($reference);
    $schema->addTable($reference->create());

    $option = Table::editor()
        ->setUnquotedName('price_history_option')
        ->addColumn(Schema::column('option_history_id', Types::INTEGER, unsigned: true, autoincrement: true))
        ->addColumn(Schema::column('product_id', Types::INTEGER, unsigned: true))
        ->addColumn(Schema::column('website_id', Types::SMALLINT, unsigned: true))
        ->addColumn(Schema::column('customer_group_id', Types::SMALLINT, unsigned: true))
        ->addColumn(Schema::column('attribute_id', Types::SMALLINT, unsigned: true))
        ->addColumn(Schema::column('value_index', Types::INTEGER, unsigned: true))
        ->addColumn(Schema::column('price', Types::DECIMAL, precision: 12, scale: 4, default: '0.0000'))
        ->addColumn(Schema::column('final_price', Types::DECIMAL, precision: 12, scale: 4, default: '0.0000'))
        ->addColumn(Schema::column('recorded_at', Types::DATETIME_IMMUTABLE))
        ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('option_history_id')->create())
        ->addIndex(Index::editor()->setUnquotedColumnNames('product_id', 'website_id', 'customer_group_id', 'recorded_at'))
        ->setComment('Price History of Configurable Options');
    $foreignKeys($option);
    $schema->addTable($option->create());
};
