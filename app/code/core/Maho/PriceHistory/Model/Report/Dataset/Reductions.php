<?php

/**
 * The current price reductions, as a data set of Analytics.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

use Maho\Db\Adapter\AdapterInterface;
use Maho\Report\Context;
use Maho\Report\DatasetProvider;
use Maho\Report\Definition\Aggregate;
use Maho\Report\Definition\ChartType;
use Maho\Report\Definition\Dataset;
use Maho\Report\Definition\Dimension;
use Maho\Report\Definition\Field;
use Maho\Report\Definition\FieldType;
use Maho\Report\Definition\Join;
use Maho\Report\Definition\JoinType;
use Maho\Report\Definition\Metric;
use Maho\Report\Definition\MetricFormat;
use Maho\Report\Definition\Preset;
use Maho\Report\Definition\Records;

class Maho_PriceHistory_Model_Report_Dataset_Reductions implements DatasetProvider
{
    public const string CODE = 'price_reductions';

    /** The data set has no price amounts: the websites can have different currencies, and a sum of them has no meaning. */
    #[\Override]
    public function build(AdapterInterface $adapter): Dataset
    {
        $helper = Mage::helper('pricehistory');
        $resource = Mage::getSingleton('core/resource');

        $dataset = new Dataset(self::CODE, $helper->__('Price reductions'), 'products', 'report/products/price_reductions', $resource->getTableName('pricehistory/reference'), 'main', null, true);
        $dataset->setRecords(new Records(['sku', 'product_type', 'website_id', 'customer_group_id', 'status', 'discount_percent'], 'product_id', 'catalog/products', 'products', 'adminhtml/catalog_product/edit', 'id'));
        $dataset->addJoin(new Join('product', $resource->getTableName('catalog/product'), 'product.entity_id = main.product_id', JoinType::Inner));
        $dataset->addCondition('main.is_reduced = 1');
        $dataset->addCondition(static function (Context $context): string {
            if ($context->storeIds === null) {
                return '1 = 1';
            }
            $websiteIds = [-1];
            foreach (Mage::app()->getStores() as $store) {
                if (in_array((int) $store->getId(), $context->storeIds, true)) {
                    $websiteIds[] = (int) $store->getWebsiteId();
                }
            }
            return 'main.website_id IN (' . implode(', ', array_unique($websiteIds)) . ')';
        });

        $types = [];
        foreach (Mage::getSingleton('catalog/product_type')->getOptionArray() as $value => $label) {
            $types[(string) $value] = (string) $label;
        }
        foreach ([
            new Field('product_id', $helper->__('Product'), FieldType::Id, 'main.product_id', labels: 'product'),
            new Field('sku', $helper->__('SKU'), FieldType::String, 'product.sku', ['product']),
            new Field('product_type', $helper->__('Product type'), FieldType::String, 'product.type_id', ['product'], options: $types),
            new Field('website_id', $helper->__('Website'), FieldType::Id, 'main.website_id', labels: 'website'),
            new Field('customer_group_id', $helper->__('Customer Group'), FieldType::Id, 'main.customer_group_id', labels: 'customer_group'),
            new Field('status', $helper->__('Rule Result'), FieldType::String, (string) Maho_PriceHistory_Model_Source_Status::getExpression('main'), options: Mage::getSingleton('pricehistory/source_status')->toOptionHash()),
            new Field('discount_percent', $helper->__('Discount (%)'), FieldType::Integer, 'main.discount_percent'),
            new Field('is_allowed', $helper->__('Reduction is allowed'), FieldType::Boolean, 'CASE WHEN main.reference_price IS NOT NULL THEN 1 ELSE 0 END'),
            new Field('is_not_allowed', $helper->__('Reduction is not allowed'), FieldType::Boolean, 'CASE WHEN main.reference_price IS NULL THEN 1 ELSE 0 END'),
            new Field('is_noncompliant', $helper->__('Regular Price Above the Lowest Price'), FieldType::Boolean, 'main.is_noncompliant'),
        ] as $field) {
            $dataset->addField($field);
        }

        // A product has one row for each website and customer group, so the metrics count distinct products
        foreach ([
            Metric::aggregate('products', $helper->__('Reduced products'), Aggregate::CountDistinct, 'product_id'),
            Metric::aggregate('allowed_products', $helper->__('Products with an allowed reduction'), Aggregate::CountDistinct, 'product_id', condition: 'is_allowed'),
            Metric::aggregate('not_allowed_products', $helper->__('Products with a reduction that is not allowed'), Aggregate::CountDistinct, 'product_id', condition: 'is_not_allowed', higherIsBetter: false),
            Metric::aggregate('average_discount', $helper->__('Average discount %'), Aggregate::Avg, 'discount_percent', MetricFormat::Percent),
        ] as $metric) {
            $dataset->addMetric($metric);
        }
        foreach (['status', 'product_id', 'sku', 'product_type', 'website_id', 'customer_group_id'] as $code) {
            $dataset->addDimension(new Dimension($code, $dataset->getField($code)->label, $code));
        }

        $group = Mage::helper('sales')->__('Products');
        $dataset->addPreset(new Preset('price_reductions', $helper->__('Price reductions'), $group, [
            'metrics' => ['products', 'average_discount'],
            'dimensions' => ['status'],
            'sort' => '-products',
        ], ChartType::Bar, $helper->__('The products with a reduced price now, by the result of the lowest price rule.')));
        $dataset->addPreset(new Preset('price_reductions_not_allowed', $helper->__('Price reductions that are not allowed'), $group, [
            'metrics' => ['not_allowed_products'],
            'dimensions' => ['status', 'product_id'],
            'filters' => [['field' => 'is_not_allowed', 'operator' => 'eq', 'value' => 1]],
        ], ChartType::None, $helper->__('The products with a reduced price for which the store must announce no reduction.')));

        return $dataset;
    }
}
