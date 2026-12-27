<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\Helpers\WeeeDiscountFixture;

uses(Tests\MahoBackendTestCase::class);

const OLD_SALE_PRICE_DESCRIPTION = 'Returns special_price if it exists and is less than regular price, otherwise empty';
const NEW_SALE_PRICE_DESCRIPTION = 'Returns the current price when it is lower than the regular price, otherwise empty';
const NEW_SALE_PRICE_CASES = [
    [
        'output_type' => 'attribute',
        'output_value' => '',
        'output_attribute' => '_sale_price',
        'combined_position' => 'prefix',
        'is_default' => true,
        'conditions' => null,
    ],
];
const SHIPPED_RULE_CODES = ['stock_status', 'availability', 'identifier_exists', 'sale_price'];

function shippedRuleOutput(string $code, array $productData): mixed
{
    $product = Mage::getModel('catalog/product')
        ->setData($productData + ['is_salable' => true])
        ->setId(987654321)
        ->setStoreId(1);
    $rule = Mage::getModel('feedmanager/dynamicRule')->loadByCode($code);
    expect((int) $rule->getId())->toBeGreaterThan(0);

    return $rule->evaluate($product);
}

function runFeedManagerDataScript(string $script): void
{
    (function () use ($script): void {
        include $script;
    })->call(Mage::getResourceModel('core/setup', 'feedmanager_setup'));
}

function upgradeShippedRules(): void
{
    runFeedManagerDataScript(Mage::getModuleDir('data', 'Maho_FeedManager') . '/feedmanager_setup/data-upgrade-1.0.0-1.0.1.php');
}

/** Insert the rules of an old release in place of the current ones, as rules that the merchant saved */
function insertShippedRules(): void
{
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_write');
    $table = $resource->getTableName('feedmanager/dynamic_rule');
    $adapter->delete($table, ['code IN (?)' => SHIPPED_RULE_CODES]);
    runFeedManagerDataScript(dirname(__DIR__, 3) . '/fixtures/feedmanager/shipped-dynamic-rules.php');
    $adapter->update($table, ['created_at' => '2026-01-01 00:00:00'], ['code IN (?)' => SHIPPED_RULE_CODES]);
}

function markShippedRulesAsNeverSaved(string ...$codes): void
{
    $resource = Mage::getSingleton('core/resource');
    $resource->getConnection('core_write')->update(
        $resource->getTableName('feedmanager/dynamic_rule'),
        ['updated_at' => '2026-01-01 00:00:00'],
        ['code IN (?)' => $codes],
    );
}

function insertOldFeed(array $data): int
{
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_write');
    $table = $resource->getTableName('feedmanager/feed');
    $adapter->insert($table, $data + ['name' => 'Old feed', 'platform' => 'google', 'store_id' => 1, 'filename' => 'old-feed']);

    return (int) $adapter->fetchOne($adapter->select()->from($table, ['feed_id'])->where('filename = ?', 'old-feed'));
}

function insertUpgradedShippedRules(): void
{
    insertShippedRules();
    upgradeShippedRules();
}

function shippedRuleRow(string $code): array
{
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_read');

    return $adapter->fetchRow(
        $adapter->select()->from($resource->getTableName('feedmanager/dynamic_rule'))->where('code = ?', $code),
    );
}

/** @return list<string> */
function storedShippedRuleCodes(): array
{
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_write');

    return $adapter->fetchCol(
        $adapter->select()
            ->from($resource->getTableName('feedmanager/dynamic_rule'), ['code'])
            ->where('code IN (?)', SHIPPED_RULE_CODES)
            ->order('code'),
    );
}

function shippedRuleConditions(string $code): array
{
    $cases = Mage::helper('core')->jsonDecode(shippedRuleRow($code)['cases']);

    return array_map(
        fn(array $condition): array => [$condition['attribute'], $condition['operator'], $condition['value']],
        $cases[0]['conditions']['conditions'],
    );
}

/** Render the rule form, and send the fields that a browser submits to the save action */
function submitShippedRuleForm(string $code): void
{
    $rule = Mage::getModel('feedmanager/dynamicRule')->loadByCode($code);
    $request = Mage::app()->getRequest();
    $controller = new Maho_FeedManager_Adminhtml_Feedmanager_DynamicruleController($request, Mage::app()->getResponse());
    Mage::app()->getFrontController()->setAction($controller);
    Mage::getDesign()->setArea('adminhtml')->setPackageName('default')->setTheme('default');
    Mage::unregister('current_dynamic_rule');
    Mage::register('current_dynamic_rule', $rule);
    $html = Mage::app()->getLayout()->createBlock('feedmanager/adminhtml_dynamicrule_edit_tab_cases')->toHtml();

    $fields = ['name' => $rule->getName(), 'code' => $code];
    $document = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
    foreach ($document->querySelectorAll('input[name], select[name]') as $field) {
        $input = $field->localName === 'select'
            ? ($field->querySelector('option[selected]') ?? $field->querySelector('option'))
            : $field;
        $fields[$field->getAttribute('name')] = $input?->getAttribute('value') ?? '';
    }
    parse_str(http_build_query($fields), $post);

    $request->setParam('id', $rule->getId());
    $request->setPost($post);
    $controller->saveAction();
    expect(Mage::getSingleton('adminhtml/session')->getMessages(true)->getErrors())->toBe([]);
}

/**
 * The unchanged save of an installed rule before #2186. The form of that time replaced each operator that it did not
 * offer with "is", and gave a price condition the value 0.
 */
function saveShippedRuleUnchanged(string $code): void
{
    submitShippedRuleForm($code);
    $cases = Mage::helper('core')->jsonDecode(shippedRuleRow($code)['cases']);
    foreach ($cases[0]['conditions']['conditions'] as &$condition) {
        $condition['operator'] = '==';
        if ($condition['attribute'] === 'special_price') {
            $condition['value'] = 0;
        }
    }
    unset($condition);
    storeShippedRuleCases($code, $cases);
}

/**
 * @param list<string> $skus
 * @return array<string, array<string, string>> SKU => the row of the generated feed
 */
function generateSalePriceFeed(array $skus): array
{
    $feed = Mage::getModel('feedmanager/feed')
        ->setName('Sale price ' . uniqid())
        ->setFilename('sale-price-' . uniqid())
        ->setPlatform('custom')
        ->setStoreId(1)
        ->setIsEnabled(1)
        ->setTaxMode(Mage::helper('tax')->priceIncludesTax(1) ? 'incl' : 'excl')
        ->setFileFormat('csv')
        ->setCsvDelimiter(',')
        ->setCsvEnclosure('"')
        ->setCsvIncludeHeader(1)
        ->setCsvColumns(Mage::helper('core')->jsonEncode([
            ['name' => 'id', 'source_type' => 'attribute', 'source_value' => 'sku'],
            ['name' => 'rule', 'source_type' => 'rule', 'source_value' => 'sale_price'],
            ['name' => 'computed', 'source_type' => 'attribute', 'source_value' => '_sale_price'],
            ['name' => 'preset'] + new Maho_FeedManager_Model_Platform_Google()->getDefaultMappings()['sale_price'],
        ]));
    $feed->getConditions()->setConditions([])->loadArray([
        'type' => 'feedmanager/rule_condition_combine',
        'aggregator' => 'all',
        'value' => '1',
        'conditions' => [[
            'type' => 'feedmanager/rule_condition_product',
            'attribute' => 'sku',
            'operator' => '()',
            'value' => implode(',', $skus),
        ]],
    ]);
    $feed->save();
    $file = null;
    try {
        $log = Mage::getService('feedmanager/feed')->generate($feed);
        expect($log->getStatus())->toBe(Maho_FeedManager_Model_Log::STATUS_COMPLETED);
        $file = current(glob(Mage::getBaseDir('media') . '/feeds/' . $feed->getFilename() . '*'));
        $rows = array_map(fn(string $line): array => str_getcsv($line, escape: ''), file($file, FILE_IGNORE_NEW_LINES));
        $header = array_shift($rows);
        $rows = array_map(fn(array $row): array => array_combine($header, $row), $rows);

        return array_column($rows, null, 'id');
    } finally {
        if ($file) {
            unlink($file);
        }
        $feed->delete();
    }
}

function createSaleProduct(string $name, array $data): Mage_Catalog_Model_Product
{
    $product = Mage::getModel('catalog/product')->setData($data + [
        'store_id' => 0,
        'type_id' => 'simple',
        'attribute_set_id' => (int) Mage::getModel('catalog/product')->getDefaultAttributeSetId(),
        'website_ids' => [1],
        'sku' => "SALE-FEED-$name",
        'name' => "Sale $name",
        'price' => 10,
        'status' => 1,
        'visibility' => 4,
        'tax_class_id' => 0,
        'stock_data' => ['use_config_manage_stock' => 1, 'qty' => 5, 'is_in_stock' => 1],
    ]);

    return $product->save();
}

/** Put back the operators of the installed rule: the layout of a form that keeps an operator it does not offer */
function saveShippedRuleWithOldOperators(string $code): array
{
    $operators = array_column(shippedRuleConditions($code), 1);
    saveShippedRuleUnchanged($code);
    $cases = Mage::helper('core')->jsonDecode(shippedRuleRow($code)['cases']);
    foreach ($operators as $i => $operator) {
        $cases[0]['conditions']['conditions'][$i]['operator'] = $operator;
    }

    return $cases;
}

function storeShippedRuleCases(string $code, array $cases): void
{
    $resource = Mage::getSingleton('core/resource');
    $resource->getConnection('core_write')->update(
        $resource->getTableName('feedmanager/dynamic_rule'),
        ['cases' => Mage::helper('core')->jsonEncode($cases)],
        ['code = ?' => $code],
    );
}

/** The product selection of the feed generator, and the row that the mapper reads from each selected product */
class ShippedRulesProductSelection extends Maho_FeedManager_Model_Generator
{
    private int $queries = 0;

    public function countQuery(): void
    {
        $this->queries++;
    }

    /** @return array{rows: array<string, array<string, mixed>>, queries: int} */
    public function select(Maho_FeedManager_Model_Feed $feed): array
    {
        $this->_feed = $feed;
        $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
        $collection = $this->_getProductCollection()->addAttributeToFilter('sku', ['like' => 'QTY-FILTER-%']);
        $hook = $adapter->setQueryHook(['object' => $this, 'method' => 'countQuery']);
        $products = [];
        try {
            foreach ($collection as $product) {
                if ($this->_validateProductConditions($product)) {
                    $products[] = $product;
                }
            }
        } finally {
            $adapter->setQueryHook($hook);
        }

        $mapper = new Maho_FeedManager_Model_Mapper($feed);
        $rows = [];
        foreach ($products as $product) {
            // As _writeProduct() does
            $product->setStockItem(Mage::getModel('cataloginventory/stock_item')->loadByProduct($product));
            $rows[$product->getSku()] = $mapper->extractProductData($product);
        }
        ksort($rows);

        return ['rows' => $rows, 'queries' => $this->queries];
    }
}

function createFilterProduct(string $name, ?int $qty, bool $withIndexRow = true): void
{
    $product = Mage::getModel('catalog/product')
        ->setStoreId(0)
        ->setTypeId('simple')
        ->setAttributeSetId((int) Mage::getModel('catalog/product')->getDefaultAttributeSetId())
        ->setWebsiteIds([1])
        ->setSku("QTY-FILTER-$name")
        ->setName("Quantity $name")
        ->setPrice(10)
        ->setStatus(1)
        ->setVisibility(4)
        ->setTaxClassId(0);
    if ($qty !== null) {
        $product->setStockData(['use_config_manage_stock' => 0, 'manage_stock' => 1, 'qty' => $qty, 'is_in_stock' => (int) ($qty > 0)]);
    }
    $product->save();
    if ($withIndexRow) {
        // The indexer does not run by itself inside an open transaction
        Mage::getResourceModel('cataloginventory/indexer_stock')->reindexProducts([(int) $product->getId()]);
    }
}

function selectFilterProducts(Maho_FeedManager_Model_Feed $feed): array
{
    return new ShippedRulesProductSelection()->select($feed);
}

/** @param array{string, string, string} ...$conditions attribute, operator and value */
function feedWithFilter(array ...$conditions): Maho_FeedManager_Model_Feed
{
    $feed = Mage::getModel('feedmanager/feed')->setPlatform('google')->setStoreId(1);
    $feed->getConditions()->setConditions([])->loadArray([
        'type' => 'feedmanager/rule_condition_combine',
        'aggregator' => 'all',
        'value' => '1',
        'conditions' => array_map(fn(array $condition): array => [
            'type' => 'feedmanager/rule_condition_product',
            'attribute' => $condition[0],
            'operator' => $condition[1],
            'value' => $condition[2],
        ], $conditions),
    ]);

    return $feed;
}

describe('The shipped dynamic rules that a merchant keeps', function (): void {
    beforeEach(function (): void {
        $this->adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
        $this->adapter->beginTransaction();
        insertUpgradedShippedRules();
    });

    afterEach(function (): void {
        $this->adapter->rollBack();
    });

    it('returns the output of the matching case', function (string $code, array $productData, string $expected): void {
        expect(shippedRuleOutput($code, $productData))->toBe($expected);
    })->with([
        'stock status, in stock' => ['stock_status', ['is_salable' => true], 'in_stock'],
        'stock status, out of stock' => ['stock_status', ['is_salable' => false], 'out_of_stock'],
        'availability, in stock' => ['availability', ['is_salable' => true], 'in stock'],
        'availability, out of stock' => ['availability', ['is_salable' => false], 'out of stock'],
        'identifier exists, with a GTIN' => ['identifier_exists', ['gtin' => '4006381333931'], 'yes'],
        'identifier exists, with an MPN' => ['identifier_exists', ['mpn' => 'AB-1'], 'yes'],
        'identifier exists, with neither' => ['identifier_exists', ['gtin' => '', 'mpn' => null], 'no'],
        'sale price, no special price' => ['sale_price', ['price' => '10', 'special_price' => null], ''],
        'sale price, lower' => ['sale_price', ['price' => '10', 'special_price' => '9'], '9.00'],
        'sale price, higher' => ['sale_price', ['price' => '10', 'special_price' => '12'], ''],
        'sale price, equal' => ['sale_price', ['price' => '10', 'special_price' => '10'], ''],
        'sale price, lower by less than a cent' => ['sale_price', ['price' => '10.004', 'special_price' => '10.001'], ''],
        'sale price, ended' => ['sale_price', ['price' => '10', 'special_price' => '9', 'special_to_date' => '2020-01-01'], ''],
        'sale price, not started' => ['sale_price', ['price' => '10', 'special_price' => '9', 'special_from_date' => '2099-01-01'], ''],
    ]);
});

describe('A condition combine without a prefix', function (): void {
    it('keeps its children', function (): void {
        $combine = Mage::getModel('feedmanager/rule_condition_combine');
        $combine->addCondition(Mage::getModel('feedmanager/rule_condition_product'));

        expect($combine->getConditions())->toHaveCount(1);
    });
});

describe('A feed filter', function (): void {
    beforeEach(function (): void {
        // A feed is generated in the admin store
        Mage::app()->setCurrentStore(Mage_Core_Model_App::ADMIN_STORE_ID);
        $this->adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
        $this->adapter->beginTransaction();
        foreach ([10, 3, 8, 0] as $qty) {
            createFilterProduct((string) $qty, $qty);
        }
    });

    afterEach(function (): void {
        $this->adapter->rollBack();
    });

    it('lets in the products that match', function (array $conditions, array $names): void {
        $rows = selectFilterProducts(feedWithFilter(...$conditions))['rows'];

        expect(array_keys($rows))->toBe(array_map(fn(string $name): string => "QTY-FILTER-$name", $names));
    })->with([
        'quantity below 5' => [[['qty', '<', '5']], ['0', '3']],
        'quantity 0' => [[['qty', '==', '0']], ['0']],
        'quantity above 0' => [[['qty', '>', '0']], ['10', '3', '8']],
        'two quantity conditions' => [[['qty', '>', '0'], ['qty', '<', '9']], ['3', '8']],
        'in stock' => [[['is_in_stock', '==', '1']], ['10', '3', '8']],
        'out of stock' => [[['is_in_stock', '==', '0']], ['0']],
    ]);

    it('fails on a product attribute that does not exist', function (): void {
        expect(fn(): array => selectFilterProducts(feedWithFilter(['deleted_attribute', '!=', '1'])))->toThrow(Error::class);
    });

    it('changes no value of the feed row when it reads the quantity', function (): void {
        createFilterProduct('no-stock-item', null);
        createFilterProduct('no-index-row', 0, false);

        $filtered = selectFilterProducts(feedWithFilter(['qty', '>=', '0']))['rows'];

        expect($filtered)->toHaveCount(6)
            ->and($filtered)->toBe(selectFilterProducts(feedWithFilter())['rows']);
    });

    it('reads a product without a stock item as quantity 0 and keeps it out of stock', function (): void {
        createFilterProduct('no-stock-item', null);

        $rows = selectFilterProducts(feedWithFilter(['qty', '==', '0']))['rows'];

        expect(array_keys($rows))->toBe(['QTY-FILTER-0', 'QTY-FILTER-no-stock-item'])
            ->and($rows['QTY-FILTER-no-stock-item']['is_in_stock'])->toBe(0);
    });

    it('leaves a sold-out product without a stock index row out of the products in stock', function (): void {
        createFilterProduct('no-index-row', 0, false);

        $inStock = selectFilterProducts(feedWithFilter(['is_in_stock', '==', '1']))['rows'];
        $all = selectFilterProducts(feedWithFilter())['rows'];

        expect($inStock)->not->toHaveKey('QTY-FILTER-no-index-row')
            ->and($all['QTY-FILTER-no-index-row']['is_in_stock'])->toBe(0);
    });

    it('needs no query for each product', function (string $attribute): void {
        $feed = feedWithFilter([$attribute, '>=', '0']);
        $small = selectFilterProducts($feed);
        foreach (range(11, 15) as $qty) {
            createFilterProduct((string) $qty, $qty);
        }
        $large = selectFilterProducts($feed);

        expect($small['rows'])->toHaveCount(4)
            ->and($large['rows'])->toHaveCount(9)
            ->and($small['queries'])->toBeGreaterThan(0)
            ->and($large['queries'])->toBe($small['queries']);
    })->with(['qty', 'is_in_stock']);
});

describe('The Sale Price rule in a generated feed', function (): void {
    beforeEach(function (): void {
        Mage::app()->setCurrentStore(Mage_Core_Model_App::ADMIN_STORE_ID);
        Mage::register('isSecureArea', true, true);
        $this->rules = [];
        insertUpgradedShippedRules();
    });

    afterEach(function (): void {
        $resource = Mage::getSingleton('core/resource');
        $resource->getConnection('core_write')->delete(
            $resource->getTableName('feedmanager/dynamic_rule'),
            ['code IN (?)' => SHIPPED_RULE_CODES],
        );
        foreach ($this->rules as $rule) {
            $rule->delete();
        }
        foreach (Mage::getResourceModel('catalog/product_collection')->addAttributeToFilter('sku', ['like' => 'SALE-FEED-%']) as $product) {
            $product->delete();
        }
        Mage::unregister('isSecureArea');
    });

    it('gives the same amount as the default sale price of a preset', function (): void {
        createSaleProduct('none', []);
        createSaleProduct('lower', ['special_price' => 9]);
        createSaleProduct('higher', ['special_price' => 12]);
        createSaleProduct('equal', ['special_price' => 10]);
        createSaleProduct('ended', ['special_price' => 9, 'special_to_date' => '2020-01-01']);
        createSaleProduct('future', ['special_price' => 9, 'special_from_date' => '2099-01-01']);
        $discounted = createSaleProduct('catalog-rule', []);
        $this->rules[] = $rule = WeeeDiscountFixture::createRule($discounted, 'Sale feed', 'by_percent', 25.0);
        $rule->applyAll();
        $option = createSaleProduct('option', []);
        createSaleProduct('bundle', [
            'type_id' => 'bundle',
            'price' => 100,
            'price_type' => 1,
            'sku_type' => 1,
            'weight_type' => 1,
            'price_view' => 0,
            'shipment_type' => 0,
            // The bundle price index is wrong on SQLite for a whole number of percent and for a start date of today
            'special_price' => 62.5,
            'special_from_date' => '2020-01-01',
            'can_save_bundle_selections' => true,
            'bundle_options_data' => [['title' => 'Option', 'type' => 'select', 'required' => 1, 'position' => 1, 'delete' => '']],
            'bundle_selections_data' => [[[
                'product_id' => $option->getId(),
                'selection_qty' => 1,
                'selection_can_change_qty' => 0,
                'selection_price_value' => 0,
                'selection_price_type' => 0,
                'is_default' => 1,
                'position' => 1,
                'delete' => '',
            ]]],
        ]);

        $expected = [
            'SALE-FEED-none' => '',
            'SALE-FEED-lower' => '9.00 USD',
            'SALE-FEED-higher' => '',
            'SALE-FEED-equal' => '',
            'SALE-FEED-ended' => '',
            'SALE-FEED-future' => '',
            'SALE-FEED-catalog-rule' => '7.50 USD',
            'SALE-FEED-bundle' => '62.50 USD',
        ];

        $rows = generateSalePriceFeed(array_keys($expected));

        expect(array_column($rows, 'rule', 'id'))->toEqual($expected)
            ->and(array_column($rows, 'computed', 'id'))->toEqual($expected)
            ->and(array_column($rows, 'preset', 'id'))->toEqual($expected);
    });

    it('gives the price of the parent for a variant of a configurable product', function (): void {
        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_write');
        $links = $resource->getTableName('catalog/product_super_link');
        $attributes = $resource->getTableName('catalog/product_super_attribute');
        $pricing = $resource->getTableName('catalog/product_super_attribute_pricing');
        // A variant with one parent, whose options have no price of their own
        $variants = $adapter->fetchPairs(
            "SELECT product_id, MIN(parent_id) FROM $links WHERE parent_id NOT IN (
                SELECT attribute.product_id FROM $attributes attribute
                INNER JOIN $pricing pricing ON pricing.product_super_attribute_id = attribute.product_super_attribute_id
            ) GROUP BY product_id HAVING COUNT(*) = 1 ORDER BY product_id LIMIT 1",
        );
        expect($variants)->toHaveCount(1);
        $child = Mage::getModel('catalog/product')->load(array_key_first($variants));
        $parent = Mage::getModel('catalog/product')->load(current($variants));
        $specialPrice = round((float) $parent->getPrice() * 0.8, 2);
        $action = Mage::getSingleton('catalog/product_action');
        $action->updateAttributes([(int) $parent->getId()], ['special_price' => $specialPrice], 0);
        try {
            $row = generateSalePriceFeed([$child->getSku()])[$child->getSku()];
        } finally {
            $action->updateAttributes([(int) $parent->getId()], ['special_price' => $parent->getData('special_price')], 0);
        }

        expect($child->getData('special_price'))->toBeNull()
            ->and($row['rule'])->toBe(number_format($specialPrice, 2, '.', '') . ' USD')
            ->and($row['computed'])->toBe($row['rule'])
            ->and($row['preset'])->toBe($row['rule']);
    });
});

describe('A Quantity condition of a dynamic rule', function (): void {
    it('reads the real quantity of a product from a product collection', function (): void {
        $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
        $adapter->beginTransaction();
        try {
            createFilterProduct('10', 10);
            $product = Mage::getResourceModel('catalog/product_collection')
                ->addAttributeToFilter('sku', 'QTY-FILTER-10')
                ->getFirstItem();
            expect($product->getStockItem()->getId())->toBeNull();

            $rule = Mage::getModel('feedmanager/dynamicRule')->setIsEnabled(1)->setCases([[
                'conditions' => feedWithFilter(['qty', '>', '5'])->getConditions()->asArray(),
                'output_type' => 'static',
                'output_value' => 'many',
                'output_attribute' => null,
                'combined_position' => 'prefix',
                'is_default' => false,
            ]]);
            expect($rule->evaluate($product))->toBe('many');
        } finally {
            $adapter->rollBack();
        }
    });
});

describe('A date condition of a product rule', function (): void {
    it('compares the day of the product with the day of the condition', function (string $model, string $operator, ?string $date, bool $matches): void {
        $condition = Mage::getModel($model)
            ->setAttribute('news_from_date')
            ->setOperator($operator)
            ->setValue('2020-01-01');
        $product = Mage::getModel('catalog/product')->setData('news_from_date', $date)->setStoreId(1);

        expect($condition->validate($product))->toBe($matches)
            ->and($product->getData('news_from_date'))->toBe($date);
    })->with(['feedmanager/rule_condition_product', 'catalogrule/rule_condition_product'])->with([
        'a later day' => ['>', '2026-01-01 00:00:00', true],
        'an earlier day' => ['>', '2019-12-31 00:00:00', false],
        'the same day' => ['==', '2020-01-01 00:00:00', true],
        'no date' => ['<', null, false],
    ]);
});

describe('The rule form', function (): void {
    it('shows a shipped rule, and an unchanged save keeps its conditions', function (string $code): void {
        $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
        $adapter->beginTransaction();
        try {
            insertUpgradedShippedRules();
            $before = Mage::helper('core')->jsonDecode(shippedRuleRow($code)['cases'])[0]['conditions'];
            submitShippedRuleForm($code);
            $saved = Mage::helper('core')->jsonDecode(shippedRuleRow($code)['cases'])[0]['conditions'];

            $pairs = fn(array $conditions): array => array_map(
                fn(array $condition): array => [$condition['attribute'], $condition['operator']],
                $conditions['conditions'],
            );
            expect($pairs($saved))->toBe($pairs($before))
                ->and($saved['aggregator'])->toBe($before['aggregator']);
            foreach ($before['conditions'] as $i => $condition) {
                if ($condition['operator'] === '==') {
                    expect((string) $saved['conditions'][$i]['value'])->toBe($condition['value']);
                }
            }
        } finally {
            $adapter->rollBack();
        }
    })->with(['stock_status', 'availability', 'identifier_exists']);

    it('keeps the output of the shipped rules after an unchanged save', function (string $code, array $match, string $output, array $noMatch, string $default): void {
        $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
        $adapter->beginTransaction();
        try {
            insertUpgradedShippedRules();
            submitShippedRuleForm($code);

            expect(shippedRuleOutput($code, $match))->toBe($output)
                ->and(shippedRuleOutput($code, $noMatch))->toBe($default);
        } finally {
            $adapter->rollBack();
        }
    })->with([
        'stock status' => ['stock_status', ['is_salable' => true], 'in_stock', ['is_salable' => false], 'out_of_stock'],
        'availability' => ['availability', ['is_salable' => true], 'in stock', ['is_salable' => false], 'out of stock'],
        'identifier exists' => ['identifier_exists', ['mpn' => 'AB-1'], 'yes', ['gtin' => null, 'mpn' => null], 'no'],
        'sale price' => ['sale_price', ['price' => '10', 'special_price' => '9'], '9.00', ['price' => '10', 'special_price' => '12'], ''],
    ]);
});

describe('The upgrade of the shipped rules', function (): void {
    beforeEach(function (): void {
        $resource = Mage::getSingleton('core/resource');
        $this->table = $resource->getTableName('feedmanager/dynamic_rule');
        $this->adapter = $resource->getConnection('core_write');
        $this->adapter->beginTransaction();
        insertShippedRules();
    });

    afterEach(function (): void {
        $this->adapter->rollBack();
    });

    it('deletes the rules that nobody saved', function (): void {
        markShippedRulesAsNeverSaved(...SHIPPED_RULE_CODES);

        upgradeShippedRules();

        expect(storedShippedRuleCodes())->toBe([]);
    });

    it('changes a feed that uses a rule that nobody saved to the value in code', function (string $column, string $before, string $after): void {
        markShippedRulesAsNeverSaved(...SHIPPED_RULE_CODES);
        $feedId = insertOldFeed([$column => $before]);

        upgradeShippedRules();

        expect(storedShippedRuleCodes())->toBe([])
            ->and(Mage::getModel('feedmanager/feed')->load($feedId)->getData($column))->toBe($after);
    })->with([
        'in a nested XML element' => [
            'xml_structure',
            '[{"tag":"group","children":[{"tag":"stock","source_type":"rule","source_value":"stock_status","use_parent":"always"}]}]',
            '[{"tag":"group","children":[{"tag":"stock","source_type":"attribute","source_value":"_availability_underscore","use_parent":"always"}]}]',
        ],
        'in two CSV columns' => [
            'csv_columns',
            '[{"name":"sale","source_type":"rule","source_value":"sale_price"},{"name":"id","source_type":"rule","source_value":"identifier_exists"}]',
            '[{"name":"sale","source_type":"attribute","source_value":"_sale_price"},{"name":"id","source_type":"attribute","source_value":"_identifier_exists"}]',
        ],
        'in a nested JSON property, next to an empty group' => [
            'json_structure',
            '{"empty":{"type":"object","properties":{}},"offer":{"type":"object","properties":{"stock":{"source_type":"rule","source_value":"availability"}}}}',
            '{"empty":{"type":"object","properties":{}},"offer":{"type":"object","properties":{"stock":{"source_type":"attribute","source_value":"_availability"}}}}',
        ],
        'not for a rule of the merchant' => [
            'csv_columns',
            '[ {"name":"label","source_type":"rule","source_value":"my_rule"} ]',
            '[ {"name":"label","source_type":"rule","source_value":"my_rule"} ]',
        ],
        'not for an attribute with the same name' => [
            'csv_columns',
            '[ {"name":"sale_price","source_type":"attribute","source_value":"sale_price"} ]',
            '[ {"name":"sale_price","source_type":"attribute","source_value":"sale_price"} ]',
        ],
        'not in a definition that is not readable' => ['csv_columns', '[{"name":', '[{"name":'],
    ]);

    it('uses the stock text of the platform', function (string $platform, string $value): void {
        markShippedRulesAsNeverSaved(...SHIPPED_RULE_CODES);
        $table = Mage::getSingleton('core/resource')->getTableName('feedmanager/attribute_mapping');
        $feedId = insertOldFeed([
            'platform' => $platform,
            'xml_structure' => '[{"tag":"g:availability","source_type":"rule","source_value":"stock_status"}]',
        ]);
        $this->adapter->insert($table, [
            'feed_id' => $feedId, 'platform_attribute' => 'availability', 'source_type' => 'rule', 'source_value' => 'stock_status',
        ]);

        upgradeShippedRules();

        expect(Mage::getModel('feedmanager/feed')->load($feedId)->getXmlStructure())
            ->toBe('[{"tag":"g:availability","source_type":"attribute","source_value":"' . $value . '"}]')
            ->and($this->adapter->fetchOne($this->adapter->select()->from($table, 'source_value')->where('feed_id = ?', $feedId)))
            ->toBe($value);
    })->with([
        ['bing', '_availability'],
        ['facebook', '_availability'],
        ['pinterest', '_availability'],
        ['google', '_availability_underscore'],
        ['openai', '_availability_underscore'],
    ]);

    it('keeps the underscore text for a stock field with a transformer of the merchant', function (): void {
        markShippedRulesAsNeverSaved(...SHIPPED_RULE_CODES);
        $table = Mage::getSingleton('core/resource')->getTableName('feedmanager/attribute_mapping');
        $transformer = 'conditional:operator=eq,compare_value=in_stock,true_value=in stock,false_value=out of stock';
        $feedId = insertOldFeed([
            'platform' => 'facebook',
            'csv_columns' => '[{"name":"stock","source_type":"rule","source_value":"stock_status","transformers":"' . $transformer . '"}]',
        ]);
        $this->adapter->insert($table, [
            'feed_id' => $feedId, 'platform_attribute' => 'availability', 'source_type' => 'rule', 'source_value' => 'stock_status',
            'transformers' => $transformer,
        ]);

        upgradeShippedRules();

        expect(Mage::getModel('feedmanager/feed')->load($feedId)->getCsvColumns())
            ->toBe('[{"name":"stock","source_type":"attribute","source_value":"_availability_underscore","transformers":"' . $transformer . '"}]')
            ->and($this->adapter->fetchOne($this->adapter->select()->from($table, 'source_value')->where('feed_id = ?', $feedId)))
            ->toBe('_availability_underscore');
    });

    it('gives the stock field of a Trovaprezzi feed Y or N', function (): void {
        markShippedRulesAsNeverSaved(...SHIPPED_RULE_CODES);
        $feedId = insertOldFeed([
            'platform' => 'trovaprezzi',
            'xml_structure' => '[{"tag":"Stock","source_type":"rule","source_value":"stock_status"}]',
        ]);

        upgradeShippedRules();

        expect(Mage::getModel('feedmanager/feed')->load($feedId)->getXmlStructure())->toBe(
            '[{"tag":"Stock","source_type":"attribute","source_value":"_availability_underscore","transformers":"conditional:operator=eq,compare_value=in_stock,true_value=Y,false_value=N"}]',
        );
    });

    it('changes an attribute mapping that uses a rule that nobody saved', function (): void {
        markShippedRulesAsNeverSaved(...SHIPPED_RULE_CODES);
        $table = Mage::getSingleton('core/resource')->getTableName('feedmanager/attribute_mapping');
        $feedId = insertOldFeed([]);
        foreach (['availability' => 'stock_status', 'label' => 'my_rule'] as $attribute => $code) {
            $this->adapter->insert($table, [
                'feed_id' => $feedId, 'platform_attribute' => $attribute, 'source_type' => 'rule', 'source_value' => $code,
            ]);
        }

        upgradeShippedRules();

        expect($this->adapter->fetchAll(
            $this->adapter->select()->from($table, ['source_type', 'source_value'])->where('feed_id = ?', $feedId)->order('mapping_id'),
        ))->toBe([
            ['source_type' => 'attribute', 'source_value' => '_availability_underscore'],
            ['source_type' => 'rule', 'source_value' => 'my_rule'],
        ]);
    });

    it('keeps a rule that the merchant saved, and the feed that uses it', function (): void {
        markShippedRulesAsNeverSaved('availability', 'identifier_exists', 'sale_price');
        $columns = '[{"name":"stock","source_type":"rule","source_value":"stock_status"}]';
        $feedId = insertOldFeed(['platform' => 'facebook', 'csv_columns' => $columns]);

        upgradeShippedRules();

        expect(storedShippedRuleCodes())->toBe(['stock_status'])
            ->and(shippedRuleConditions('stock_status'))->toBe([['is_in_stock', '==', '1']])
            ->and(Mage::getModel('feedmanager/feed')->load($feedId)->getCsvColumns())->toBe($columns);
    });

    it('gives the same feed value from the code as from the repaired rule', function (string $code, string $value, string $useParent): void {
        upgradeShippedRules();
        $links = Mage::getSingleton('core/resource')->getTableName('catalog/product_super_link');
        $childId = (int) $this->adapter->fetchOne("SELECT product_id FROM $links GROUP BY product_id HAVING COUNT(*) = 1 ORDER BY product_id");
        expect($childId)->toBeGreaterThan(0);
        $product = Mage::getModel('catalog/product')->setStoreId(1)->load($childId);
        $feed = Mage::getModel('feedmanager/feed')->setPlatform('custom')->setStoreId(1)
            ->setTaxMode(Mage::helper('tax')->priceIncludesTax(1) ? 'incl' : 'excl');

        foreach ([[true, false], [false, true]] as [$isChildInStock, $isParentInStock]) {
            $mapper = new Maho_FeedManager_Model_Mapper($feed);
            $mapper->getParentProduct($product)
                ->setIsSalable($isParentInStock)
                ->setData('mpn', $isParentInStock ? 'AB-1' : null)
                ->setSpecialPrice(1.0)->setSpecialFromDate(null)->setSpecialToDate(null);
            $product->setIsSalable($isChildInStock)->setData('mpn', $isChildInStock ? 'AB-1' : null);
            $row = $mapper->extractProductData($product);
            $resolve = fn(string $type, string $source): mixed => $mapper->resolveFieldValue(
                ['source_type' => $type, 'source_value' => $source, 'use_parent' => $useParent],
                $row,
                $product,
            );

            // The rule reads one product, but with a parent mode the feed exports the MPN that the other product has
            $expected = $code === 'identifier_exists' && $useParent !== '' ? 'yes' : $resolve('rule', $code);
            expect($resolve('attribute', $value))->toBe($expected)->not->toBe('');
        }
    })->with([
        ['stock_status', '_availability_underscore'],
        ['availability', '_availability'],
        ['identifier_exists', '_identifier_exists'],
        ['sale_price', '_sale_price'],
    ])->with(['', 'if_empty', 'always']);

    it('converts the rules in the old form', function (): void {
        expect(shippedRuleConditions('stock_status'))->toBe([['is_in_stock', 'eq', '1']]);

        upgradeShippedRules();

        expect(shippedRuleConditions('stock_status'))->toBe([['is_in_stock', '==', '1']])
            ->and(shippedRuleConditions('availability'))->toBe([['is_in_stock', '==', '1']])
            ->and(shippedRuleConditions('identifier_exists'))->toBe([
                ['gtin', 'is_not_empty', ''],
                ['mpn', 'is_not_empty', ''],
            ])
            ->and(Mage::helper('core')->jsonDecode(shippedRuleRow('sale_price')['cases']))->toBe(NEW_SALE_PRICE_CASES)
            ->and(shippedRuleRow('sale_price')['description'])->toBe(NEW_SALE_PRICE_DESCRIPTION);
    });

    it('keeps a description that the merchant changed', function (): void {
        $this->adapter->update($this->table, ['description' => 'My sale price'], ['code = ?' => 'sale_price']);

        upgradeShippedRules();

        expect(shippedRuleRow('sale_price')['description'])->toBe('My sale price')
            ->and(Mage::helper('core')->jsonDecode(shippedRuleRow('sale_price')['cases']))->toBe(NEW_SALE_PRICE_CASES);
    });

    it('leaves no price comparison and no empty combination in a changed rule', function (Closure $change, array $expected): void {
        $cases = Mage::helper('core')->jsonDecode(shippedRuleRow('sale_price')['cases']);
        $cases[0]['conditions']['conditions'] = $change(...$cases[0]['conditions']['conditions']);
        storeShippedRuleCases('sale_price', $cases);

        upgradeShippedRules();
        $row = shippedRuleRow('sale_price');
        upgradeShippedRules();

        $summary = function (array $conditions) use (&$summary): array {
            return array_map(fn(array $condition): array => isset($condition['conditions'])
                ? $summary($condition['conditions'])
                : [$condition['attribute'], $condition['operator'], $condition['value']], $conditions);
        };
        $cases = Mage::helper('core')->jsonDecode($row['cases']);
        expect($cases[0]['output_attribute'])->toBe('special_price')
            ->and($summary($cases[0]['conditions']['conditions']))->toBe($expected)
            ->and($row['description'])->toBe(OLD_SALE_PRICE_DESCRIPTION)
            ->and(shippedRuleRow('sale_price'))->toBe($row)
            ->and(shippedRuleOutput('sale_price', ['price' => '20', 'special_price' => null]))->toBe('');
    })->with([
        'comparison only' => [fn(array $notNull, array $lower): array => [$lower], [['special_price', 'is_not_empty', '']]],
        'comparison first' => [fn(array $notNull, array $lower): array => [$lower, $notNull], [['special_price', 'is_not_empty', ''], ['special_price', 'is_not_empty', '']]],
        'comparison in a nested combination' => [
            fn(array $notNull, array $lower): array => [$notNull, ['type' => 'feedmanager/rule_condition_combine', 'aggregator' => 'all', 'value' => '1', 'conditions' => [$lower]]],
            [['special_price', 'is_not_empty', ''], [['special_price', 'is_not_empty', '']]],
        ],
        'another condition added' => [
            fn(array $notNull, array $lower): array => [$notNull, $lower, ['attribute' => 'price', 'operator' => '>', 'value' => '5'] + $lower],
            [['special_price', 'is_not_empty', ''], ['special_price', 'is_not_empty', ''], ['price', '>', '5']],
        ],
    ]);

    it('gives the same result when it runs twice', function (): void {
        upgradeShippedRules();
        $first = array_map(shippedRuleRow(...), SHIPPED_RULE_CODES);
        upgradeShippedRules();

        expect(array_map(shippedRuleRow(...), SHIPPED_RULE_CODES))->toBe($first);
    });

    it('converts a disabled rule and keeps its name and status', function (): void {
        $this->adapter->update($this->table, ['is_enabled' => 0, 'name' => 'My stock'], ['code = ?' => 'stock_status']);

        upgradeShippedRules();

        $row = shippedRuleRow('stock_status');
        expect($row['name'])->toBe('My stock')
            ->and((int) $row['is_enabled'])->toBe(0)
            ->and(shippedRuleConditions('stock_status'))->toBe([['is_in_stock', '==', '1']]);
    });

    it('repairs a rule that the merchant saved unchanged', function (string $code, array $savedConditions, array $match, string $output, array $noMatch, string $default): void {
        saveShippedRuleUnchanged($code);
        expect(shippedRuleConditions($code))->toBe($savedConditions);

        upgradeShippedRules();
        $row = shippedRuleRow($code);
        upgradeShippedRules();

        expect(shippedRuleOutput($code, $match))->toBe($output)
            ->and(shippedRuleOutput($code, $noMatch))->toBe($default)
            ->and(shippedRuleRow($code))->toBe($row);
    })->with([
        'identifier exists' => [
            'identifier_exists', [['gtin', '==', ''], ['mpn', '==', '']],
            ['gtin' => '4006381333931', 'mpn' => 'AB-1'], 'yes', ['gtin' => null, 'mpn' => null], 'no',
        ],
        'sale price' => [
            'sale_price', [['special_price', '==', 0], ['special_price', '==', 0]],
            ['price' => '10', 'special_price' => '9'], '9.00', ['price' => '10', 'special_price' => null], '',
        ],
    ]);

    it('repairs the conditions of a saved rule and keeps the output that the merchant changed', function (string $code, int $case, array $change, array $match, string $output, array $noMatch, string $default): void {
        saveShippedRuleUnchanged($code);
        $cases = Mage::helper('core')->jsonDecode(shippedRuleRow($code)['cases']);
        $cases[$case] = $change + $cases[$case];
        storeShippedRuleCases($code, $cases);

        upgradeShippedRules();
        $row = shippedRuleRow($code);
        upgradeShippedRules();

        expect(shippedRuleOutput($code, $match))->toBe($output)
            ->and(shippedRuleOutput($code, $noMatch))->toBe($default)
            ->and(shippedRuleRow($code))->toBe($row);
    })->with([
        'identifier exists' => ['identifier_exists', 0, ['output_value' => 'true'], ['mpn' => 'AB-1'], 'true', ['gtin' => null, 'mpn' => null], 'no'],
        'sale price' => ['sale_price', 1, ['output_value' => '0'], ['price' => '10', 'special_price' => '9'], '9.00', ['price' => '10', 'special_price' => null], '0'],
        'identifier exists with the special price as output' => [
            'identifier_exists', 0, ['output_type' => 'attribute', 'output_attribute' => 'special_price'],
            ['mpn' => 'AB-1', 'price' => '10', 'special_price' => '12'], '12', ['gtin' => null, 'mpn' => null], 'no',
        ],
        'another sale price attribute' => [
            'sale_price', 0, ['output_attribute' => 'msrp'],
            ['price' => '10', 'special_price' => '9', 'msrp' => '7'], '7', ['price' => '10', 'special_price' => null, 'msrp' => '7'], '',
        ],
        'combined sale price' => [
            'sale_price', 0, ['output_type' => 'combined', 'output_value' => ' USD', 'combined_position' => 'suffix'],
            ['price' => '10', 'special_price' => '9'], '9 USD', ['price' => '10', 'special_price' => null], '',
        ],
    ]);

    it('leaves a rule alone that the merchant saved with a change', function (string $code, Closure $change): void {
        saveShippedRuleUnchanged($code);
        $cases = $change(Mage::helper('core')->jsonDecode(shippedRuleRow($code)['cases']));
        storeShippedRuleCases($code, $cases);
        $before = shippedRuleRow($code);

        upgradeShippedRules();

        expect(shippedRuleRow($code))->toBe($before);
    })->with([
        'another condition value' => ['identifier_exists', function (array $cases): array {
            $cases[0]['conditions']['conditions'][0]['value'] = '123';
            return $cases;
        }],
        'another aggregator' => ['identifier_exists', function (array $cases): array {
            $cases[0]['conditions']['aggregator'] = 'all';
            return $cases;
        }],
        'one condition changed' => ['sale_price', function (array $cases): array {
            $cases[0]['conditions']['conditions'][1]['operator'] = '>';
            return $cases;
        }],
    ]);

    it('replaces the old operators in a rule that the merchant saved with them', function (string $code, array $match, string $output, array $noMatch, string $default): void {
        storeShippedRuleCases($code, saveShippedRuleWithOldOperators($code));

        upgradeShippedRules();
        $row = shippedRuleRow($code);
        upgradeShippedRules();

        expect(shippedRuleOutput($code, $match))->toBe($output)
            ->and(shippedRuleOutput($code, $noMatch))->toBe($default)
            ->and(shippedRuleRow($code))->toBe($row);
    })->with([
        'stock status' => ['stock_status', ['is_salable' => true], 'in_stock', ['is_salable' => false], 'out_of_stock'],
        'availability' => ['availability', ['is_salable' => true], 'in stock', ['is_salable' => false], 'out of stock'],
        'identifier exists' => ['identifier_exists', ['mpn' => 'AB-1'], 'yes', ['gtin' => null, 'mpn' => null], 'no'],
        'sale price' => ['sale_price', ['special_price' => '20'], '20', ['special_price' => null], ''],
    ]);

    it('keeps the output that the merchant changed in a saved rule with old operators', function (): void {
        $cases = saveShippedRuleWithOldOperators('stock_status');
        $cases[0]['output_value'] = 'available';
        storeShippedRuleCases('stock_status', $cases);

        upgradeShippedRules();

        expect(shippedRuleOutput('stock_status', ['is_salable' => true]))->toBe('available')
            ->and(shippedRuleOutput('stock_status', ['is_salable' => false]))->toBe('out_of_stock');
    });

    it('replaces an old operator in a nested combination', function (): void {
        $cases = Mage::helper('core')->jsonDecode(shippedRuleRow('stock_status')['cases']);
        $cases[0]['conditions']['conditions'] = [$cases[0]['conditions']];
        storeShippedRuleCases('stock_status', $cases);
        $cases[0]['conditions']['conditions'][0]['conditions'][0]['operator'] = '==';

        upgradeShippedRules();

        expect(Mage::helper('core')->jsonDecode(shippedRuleRow('stock_status')['cases']))->toBe($cases)
            ->and(shippedRuleOutput('stock_status', ['is_salable' => true]))->toBe('in_stock')
            ->and(shippedRuleOutput('stock_status', ['is_salable' => false]))->toBe('out_of_stock');
    });

    it('does not touch a rule with another code', function (): void {
        $this->adapter->insert($this->table, ['code' => 'my_rule', 'name' => 'My rule', 'cases' => shippedRuleRow('stock_status')['cases']]);
        $before = shippedRuleRow('my_rule');

        upgradeShippedRules();

        expect(shippedRuleRow('my_rule'))->toBe($before);
    });

    it('replaces only the old operators in an installed rule that the merchant changed', function (string $code, Closure $change): void {
        $cases = $change(Mage::helper('core')->jsonDecode(shippedRuleRow($code)['cases']));
        storeShippedRuleCases($code, $cases);
        foreach ($cases as &$case) {
            foreach ($case['conditions']['conditions'] ?? [] as $i => $condition) {
                $case['conditions']['conditions'][$i]['operator'] = ['eq' => '==', 'notnull' => 'is_not_empty'][$condition['operator']];
            }
        }
        unset($case);

        upgradeShippedRules();

        expect(Mage::helper('core')->jsonDecode(shippedRuleRow($code)['cases']))->toBe($cases);
    })->with([
        'another output' => ['stock_status', function (array $cases): array {
            $cases[0]['output_value'] = 'available';
            return $cases;
        }],
        'another condition value' => ['availability', function (array $cases): array {
            $cases[0]['conditions']['conditions'][0]['value'] = '0';
            return $cases;
        }],
        'one condition less' => ['sale_price', function (array $cases): array {
            array_pop($cases[0]['conditions']['conditions']);
            return $cases;
        }],
        'one more case' => ['identifier_exists', function (array $cases): array {
            array_unshift($cases, $cases[1]);
            return $cases;
        }],
    ]);
});
