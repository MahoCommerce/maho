<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Coverage for issue #1140: dynamic categories.
 *
 * 1. Manual product positions must survive a recalculation.
 * 2. Stock lives outside EAV, so it needs its own condition type.
 * 3. A rule that matches simples can be told to assign their parents instead.
 */
function dynProduct(string $sku, array $stockData = [], array $data = []): Mage_Catalog_Model_Product
{
    $product = Mage::getModel('catalog/product');
    $product->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID);
    $product->setName($sku);
    $product->setSku($sku);
    $product->setPrice(10.00);
    $product->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED);
    $product->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH);
    $product->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE);
    $product->setAttributeSetId(4);
    $product->setWebsiteIds([1]);
    $product->addData($data);
    if ($stockData !== []) {
        $product->setStockData($stockData + ['use_config_manage_stock' => 0, 'manage_stock' => 1]);
    }
    $product->save();

    return $product;
}

/**
 * catalog_product_relation is what parent resolution reads, so seed it directly rather than
 * building real configurables with attribute sets the fixture store may not have.
 */
function dynRelate(int $parentId, int $childId): void
{
    Mage::getSingleton('core/resource')->getConnection('core_write')->insert(
        Mage::getSingleton('core/resource')->getTableName('catalog/product_relation'),
        ['parent_id' => $parentId, 'child_id' => $childId],
    );
}

function dynCategory(array $productPositions = [], array $data = []): Mage_Catalog_Model_Category
{
    $category = Mage::getModel('catalog/category');
    $category->setName('dyncat-' . uniqid());
    $category->setPath('1/2');
    $category->setIsActive(1);
    $category->setIncludeInMenu(0);
    $category->setDisplayMode(Mage_Catalog_Model_Category::DM_PRODUCT);
    $category->setAttributeSetId($category->getDefaultAttributeSetId());
    $category->setIsDynamic(1);
    $category->addData($data);
    if ($productPositions !== []) {
        $category->setPostedProducts($productPositions);
    }
    $category->save();

    return Mage::getModel('catalog/category')->load($category->getId());
}

/**
 * Persist a rule for the category. $conditions is the flat condition list of a single "all/true"
 * combine, in the same shape loadArray() gets from the serialized column.
 */
function dynRule(
    Mage_Catalog_Model_Category $category,
    array $conditions,
    string $parentResolution = Mage_Catalog_Model_Category_Dynamic_Rule::PARENT_RESOLUTION_NONE,
): Mage_Catalog_Model_Category_Dynamic_Rule {
    $rule = Mage::getModel('catalog/category_dynamic_rule');
    $rule->setCategoryId((int) $category->getId());
    $rule->setIsActive();
    $rule->setParentResolution($parentResolution);
    $rule->getConditions()->loadArray([
        'type' => 'catalog/category_dynamic_rule_condition_combine',
        'aggregator' => 'all',
        'value' => 1,
        'conditions' => $conditions,
    ]);
    $rule->save();

    return $rule;
}

/**
 * @return array<string, string>
 */
function dynStockCondition(string $attribute, string $operator, string $value): array
{
    return [
        'type' => 'catalog/category_dynamic_rule_condition_stock',
        'attribute' => $attribute,
        'operator' => $operator,
        'value' => $value,
    ];
}

/**
 * @return array<string, string>
 */
function dynSkuCondition(string $operator, string $value): array
{
    return [
        'type' => 'catalog/category_dynamic_rule_condition_product',
        'attribute' => 'sku',
        'operator' => $operator,
        'value' => $value,
    ];
}

function dynProcess(Mage_Catalog_Model_Category $category): void
{
    Mage::getModel('catalog/category_dynamic_processor')
        ->processDynamicCategory(Mage::getModel('catalog/category')->load($category->getId()));
}

/**
 * @return array<int, int> productId => position
 */
function dynPositions(Mage_Catalog_Model_Category $category): array
{
    $category = Mage::getModel('catalog/category')->load($category->getId());
    $positions = $category->getResource()->getProductsPosition($category);

    return is_array($positions) ? array_map(intval(...), $positions) : [];
}

// ---------------------------------------------------------------------------
// 1. Manual positions must survive recalculation
// ---------------------------------------------------------------------------

it('keeps manual product positions when the matched set changes', function (): void {
    $token = uniqid();
    $first  = dynProduct("dyn-pos-a-$token");
    $second = dynProduct("dyn-pos-b-$token");

    $category = dynCategory();
    dynRule($category, [dynSkuCondition('{}', 'dyn-pos-')]);

    // Products land in the category, then an admin orders them by hand
    dynProcess($category);
    expect(array_keys(dynPositions($category)))
        ->toEqualCanonicalizing([(int) $first->getId(), (int) $second->getId()]);

    $category->setPostedProducts([(int) $first->getId() => 7, (int) $second->getId() => 3]);
    $category->save();

    // A third product entering the category is what used to trigger the reset
    $third = dynProduct("dyn-pos-c-$token");
    dynProcess($category);

    $positions = dynPositions($category);
    expect($positions[(int) $first->getId()])->toBe(7)
        ->and($positions[(int) $second->getId()])->toBe(3)
        ->and($positions[(int) $third->getId()])->toBe(0);
});

it('still removes products that stop matching', function (): void {
    $token = uniqid();
    $keep = dynProduct("dyn-rm-keep-$token");
    $drop = dynProduct("dyn-rm-drop-$token");

    $category = dynCategory();
    dynRule($category, [dynSkuCondition('{}', 'dyn-rm-')]);
    dynProcess($category);
    expect(dynPositions($category))->toHaveCount(2);

    $drop->setSku("dyn-gone-$token")->save();
    dynProcess($category);

    expect(array_keys(dynPositions($category)))->toBe([(int) $keep->getId()]);
});

// Covers the reindex entry point; dynProcess() only exercises processDynamicCategory()
it('keeps attributes it does not manage when processing every dynamic category', function (): void {
    $token = uniqid();
    $product = dynProduct("dyn-all-$token");

    // Default scope: without a default url_key the URL indexer regenerates it from the name by itself
    $category = dynCategory([], [
        'store_id' => Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID,
        'name' => "Dynamic All $token",
        'url_key' => "kept-url-key-$token",
        'available_sort_by' => ['name', 'price'],
        'default_sort_by' => 'name',
    ]);
    dynRule($category, [dynSkuCondition('==', "dyn-all-$token")]);

    Mage::getModel('catalog/category_dynamic_processor')->processAllDynamicCategories();

    $category = Mage::getModel('catalog/category')->load($category->getId());
    expect(array_keys(dynPositions($category)))->toBe([(int) $product->getId()])
        ->and(['url_key' => $category->getUrlKey(), 'available_sort_by' => $category->getAvailableSortBy()])
        ->toBe(['url_key' => "kept-url-key-$token", 'available_sort_by' => ['name', 'price']]);
});

// ---------------------------------------------------------------------------
// 2. Stock conditions
// ---------------------------------------------------------------------------

it('offers the stock conditions in the dynamic category condition dropdown', function (): void {
    $combine = Mage::getModel('catalog/category_dynamic_rule_condition_combine');

    $stockGroup = null;
    foreach ($combine->getNewChildSelectOptions() as $option) {
        if (($option['label'] ?? null) === 'Stock') {
            $stockGroup = $option['value'];
        }
    }

    expect($stockGroup)->not->toBeNull()
        ->and(array_column($stockGroup, 'value'))->toBe([
            'catalog/category_dynamic_rule_condition_stock|is_salable',
            'catalog/category_dynamic_rule_condition_stock|is_in_stock',
            'catalog/category_dynamic_rule_condition_stock|qty',
            'catalog/category_dynamic_rule_condition_stock|children_qty',
        ]);
});

it('matches on quantity in stock', function (): void {
    $token = uniqid();
    $plenty = dynProduct("dyn-qty-a-$token", ['qty' => 50, 'is_in_stock' => 1]);
    $few    = dynProduct("dyn-qty-b-$token", ['qty' => 2, 'is_in_stock' => 1]);

    $category = dynCategory();
    dynRule($category, [dynSkuCondition('{}', 'dyn-qty-'), dynStockCondition('qty', '>=', '10')]);
    dynProcess($category);

    expect(array_keys(dynPositions($category)))->toBe([(int) $plenty->getId()])
        ->and(array_keys(dynPositions($category)))->not->toContain((int) $few->getId());
});

it('matches on in stock', function (): void {
    $token = uniqid();
    $inStock  = dynProduct("dyn-instock-a-$token", ['qty' => 5, 'is_in_stock' => 1]);
    $outStock = dynProduct("dyn-instock-b-$token", ['qty' => 0, 'is_in_stock' => 0]);

    $category = dynCategory();
    dynRule($category, [dynSkuCondition('{}', 'dyn-instock-'), dynStockCondition('is_in_stock', '==', '1')]);
    dynProcess($category);

    expect(array_keys(dynPositions($category)))->toBe([(int) $inStock->getId()])
        ->and(array_keys(dynPositions($category)))->not->toContain((int) $outStock->getId());
});

it('matches on salability from the stock status index', function (): void {
    $token = uniqid();
    $salable    = dynProduct("dyn-sal-a-$token", ['qty' => 5, 'is_in_stock' => 1]);
    $notSalable = dynProduct("dyn-sal-b-$token", ['qty' => 0, 'is_in_stock' => 0]);

    Mage::getSingleton('index/indexer')->getProcessByCode('cataloginventory_stock')->reindexEverything();

    $category = dynCategory();
    dynRule($category, [dynSkuCondition('{}', 'dyn-sal-'), dynStockCondition('is_salable', '==', '1')]);
    dynProcess($category);

    expect(array_keys(dynPositions($category)))->toBe([(int) $salable->getId()])
        ->and(array_keys(dynPositions($category)))->not->toContain((int) $notSalable->getId());
});

it('matches on the summed quantity of child products', function (): void {
    $token = uniqid();
    $parent = dynProduct("dyn-childqty-p-$token", ['qty' => 0, 'is_in_stock' => 1]);
    $lonely = dynProduct("dyn-childqty-l-$token", ['qty' => 0, 'is_in_stock' => 1]);
    $childA = dynProduct("dyn-childqty-c1-$token", ['qty' => 4, 'is_in_stock' => 1]);
    $childB = dynProduct("dyn-childqty-c2-$token", ['qty' => 6, 'is_in_stock' => 1]);
    dynRelate((int) $parent->getId(), (int) $childA->getId());
    dynRelate((int) $parent->getId(), (int) $childB->getId());

    $category = dynCategory();
    dynRule($category, [dynSkuCondition('{}', 'dyn-childqty-'), dynStockCondition('children_qty', '>=', '10')]);
    dynProcess($category);

    // The parent's own qty is 0; only the summed children clear the threshold
    expect(array_keys(dynPositions($category)))->toBe([(int) $parent->getId()])
        ->and(array_keys(dynPositions($category)))->not->toContain((int) $lonely->getId());
});

it('treats a product with no children as having zero child quantity', function (): void {
    $token = uniqid();
    $lonely = dynProduct("dyn-zeroqty-$token", ['qty' => 99, 'is_in_stock' => 1]);

    $category = dynCategory();
    dynRule($category, [dynSkuCondition('{}', 'dyn-zeroqty-'), dynStockCondition('children_qty', '==', '0')]);
    dynProcess($category);

    expect(array_keys(dynPositions($category)))->toBe([(int) $lonely->getId()]);
});

it('does not let a joined stock column shadow a product attribute of the same name', function (): void {
    $token = uniqid();
    $product = dynProduct("dyn-shadow-$token", ['qty' => 3, 'is_in_stock' => 1]);

    // sku is selected on the collection alongside the stock join; both must survive
    $category = dynCategory();
    dynRule($category, [
        dynSkuCondition('==', "dyn-shadow-$token"),
        dynStockCondition('qty', '==', '3'),
    ]);
    dynProcess($category);

    expect(array_keys(dynPositions($category)))->toBe([(int) $product->getId()]);
});

// ---------------------------------------------------------------------------
// 3. Replace matched products with their parents
// ---------------------------------------------------------------------------

it('leaves the matched set alone by default', function (): void {
    $token = uniqid();
    $parent = dynProduct("dyn-none-p-$token");
    $child  = dynProduct("dyn-none-c-$token");
    dynRelate((int) $parent->getId(), (int) $child->getId());

    $category = dynCategory();
    dynRule($category, [dynSkuCondition('==', "dyn-none-c-$token")]);
    dynProcess($category);

    expect(array_keys(dynPositions($category)))->toBe([(int) $child->getId()]);
});

it('replaces a matched child with its parent', function (): void {
    $token = uniqid();
    $parent = dynProduct("dyn-parent-p-$token");
    $child  = dynProduct("dyn-parent-c-$token");
    dynRelate((int) $parent->getId(), (int) $child->getId());

    $category = dynCategory();
    dynRule(
        $category,
        [dynSkuCondition('==', "dyn-parent-c-$token")],
        Mage_Catalog_Model_Category_Dynamic_Rule::PARENT_RESOLUTION_KEEP_ORPHANS,
    );
    dynProcess($category);

    expect(array_keys(dynPositions($category)))->toBe([(int) $parent->getId()]);
});

it('returns every parent of a child that belongs to more than one', function (): void {
    $token = uniqid();
    $parentA = dynProduct("dyn-multi-p1-$token");
    $parentB = dynProduct("dyn-multi-p2-$token");
    $child   = dynProduct("dyn-multi-c-$token");
    dynRelate((int) $parentA->getId(), (int) $child->getId());
    dynRelate((int) $parentB->getId(), (int) $child->getId());

    $rule = Mage::getModel('catalog/category_dynamic_rule')
        ->setParentResolution(Mage_Catalog_Model_Category_Dynamic_Rule::PARENT_RESOLUTION_KEEP_ORPHANS);

    expect($rule->resolveParents([(int) $child->getId()]))
        ->toEqualCanonicalizing([(int) $parentA->getId(), (int) $parentB->getId()]);
});

it('dedupes two matched children that share a parent', function (): void {
    $token = uniqid();
    $parent = dynProduct("dyn-dedup-p-$token");
    $childA = dynProduct("dyn-dedup-c1-$token");
    $childB = dynProduct("dyn-dedup-c2-$token");
    dynRelate((int) $parent->getId(), (int) $childA->getId());
    dynRelate((int) $parent->getId(), (int) $childB->getId());

    $rule = Mage::getModel('catalog/category_dynamic_rule')
        ->setParentResolution(Mage_Catalog_Model_Category_Dynamic_Rule::PARENT_RESOLUTION_KEEP_ORPHANS);

    expect($rule->resolveParents([(int) $childA->getId(), (int) $childB->getId()]))
        ->toBe([(int) $parent->getId()]);
});

it('keeps a matched product with no parent when orphans are kept', function (): void {
    $token = uniqid();
    $orphan = dynProduct("dyn-keep-o-$token");

    $rule = Mage::getModel('catalog/category_dynamic_rule')
        ->setParentResolution(Mage_Catalog_Model_Category_Dynamic_Rule::PARENT_RESOLUTION_KEEP_ORPHANS);

    expect($rule->resolveParents([(int) $orphan->getId()]))->toBe([(int) $orphan->getId()]);
});

it('drops a matched simple with no parent when orphans are discarded', function (): void {
    $token = uniqid();
    $parent = dynProduct("dyn-disc-p-$token");
    $child  = dynProduct("dyn-disc-c-$token");
    $orphan = dynProduct("dyn-disc-o-$token");
    dynRelate((int) $parent->getId(), (int) $child->getId());

    $rule = Mage::getModel('catalog/category_dynamic_rule')
        ->setParentResolution(Mage_Catalog_Model_Category_Dynamic_Rule::PARENT_RESOLUTION_DISCARD_ORPHANS);

    expect($rule->resolveParents([(int) $child->getId(), (int) $orphan->getId()]))
        ->toBe([(int) $parent->getId()]);
});

it('keeps a composite product that matched the rule directly even when orphans are discarded', function (): void {
    $token = uniqid();
    // A configurable that matched on its own data is parentless by nature, not an orphan simple
    $configurable = dynProduct("dyn-comp-$token", [], ['type_id' => Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE]);

    $rule = Mage::getModel('catalog/category_dynamic_rule')
        ->setParentResolution(Mage_Catalog_Model_Category_Dynamic_Rule::PARENT_RESOLUTION_DISCARD_ORPHANS);

    expect($rule->resolveParents([(int) $configurable->getId()]))->toBe([(int) $configurable->getId()]);
});

it('persists the parent resolution setting through the category save path', function (): void {
    $category = dynCategory();
    $category->setDynamicRuleData([
        'conditions' => [1 => ['type' => 'catalog/category_dynamic_rule_condition_combine', 'aggregator' => 'all', 'value' => 1]],
        'parent_resolution' => Mage_Catalog_Model_Category_Dynamic_Rule::PARENT_RESOLUTION_DISCARD_ORPHANS,
    ]);
    $category->save();

    $rule = Mage::getResourceModel('catalog/category_dynamic_rule_collection')
        ->addCategoryFilter((int) $category->getId())
        ->getFirstItem();

    expect($rule->getParentResolution())
        ->toBe(Mage_Catalog_Model_Category_Dynamic_Rule::PARENT_RESOLUTION_DISCARD_ORPHANS);
});

it('falls back to no replacement when the posted setting is not a known option', function (): void {
    $category = dynCategory();
    $category->setDynamicRuleData([
        'conditions' => [1 => ['type' => 'catalog/category_dynamic_rule_condition_combine', 'aggregator' => 'all', 'value' => 1]],
        'parent_resolution' => 'drop everything',
    ]);
    $category->save();

    $rule = Mage::getResourceModel('catalog/category_dynamic_rule_collection')
        ->addCategoryFilter((int) $category->getId())
        ->getFirstItem();

    expect($rule->getParentResolution())
        ->toBe(Mage_Catalog_Model_Category_Dynamic_Rule::PARENT_RESOLUTION_NONE);
});

/**
 * The admin form splits the rule across two POST keys: the conditions tree renders against the
 * rule's own form so it posts at the top level as rule[conditions], while plain fieldset fields go
 * through the category form's "general" name suffix and land in general[rule]. saveAction() has to
 * merge both — reading only one key silently drops half the rule.
 */
it('merges both posted rule keys when saving through the category controller', function (): void {
    $category = dynCategory();
    $sku = 'dyn-post-' . uniqid();

    $request = new Mage_Core_Controller_Request_Http();
    $request->setParam('id', (int) $category->getId());
    $request->setPost([
        'general' => [
            'name' => $category->getName(),
            'is_active' => 1,
            'rule' => [
                'parent_resolution' => Mage_Catalog_Model_Category_Dynamic_Rule::PARENT_RESOLUTION_KEEP_ORPHANS,
            ],
        ],
        'rule' => [
            'conditions' => [
                1 => ['type' => 'catalog/category_dynamic_rule_condition_combine', 'aggregator' => 'all', 'value' => 1],
                '1--1' => dynSkuCondition('==', $sku),
            ],
        ],
        'use_config' => ['available_sort_by', 'default_sort_by'],
    ]);

    $controller = new Mage_Adminhtml_Catalog_CategoryController(
        $request,
        new Mage_Core_Controller_Response_Http(),
    );
    $controller->saveAction();

    $rule = Mage::getResourceModel('catalog/category_dynamic_rule_collection')
        ->addCategoryFilter((int) $category->getId())
        ->getFirstItem();

    expect($rule->getParentResolution())
        ->toBe(Mage_Catalog_Model_Category_Dynamic_Rule::PARENT_RESOLUTION_KEEP_ORPHANS)
        ->and($rule->getConditionsSerialized())->toContain($sku);
});

// ---------------------------------------------------------------------------
// Multi-rule intersection
// ---------------------------------------------------------------------------

it('empties the category when one of several rules matches nothing', function (): void {
    $token = uniqid();
    $product = dynProduct("dyn-inter-$token");

    $category = dynCategory();
    dynRule($category, [dynSkuCondition('==', "dyn-no-such-sku-$token")]);
    dynRule($category, [dynSkuCondition('==', "dyn-inter-$token")]);
    dynProcess($category);

    expect(dynPositions($category))->toBe([]);
});

/**
 * Create a multiselect attribute with the options A and B in every product attribute set.
 *
 * @return array{code: string, optionA: int}
 */
function dynMultiselectAttribute(bool $global): array
{
    $code = 'dyn_ms_' . uniqid();
    Mage::getResourceModel('catalog/setup', 'catalog_setup')->addAttribute(Mage_Catalog_Model_Product::ENTITY, $code, [
        'group' => 'General',
        'type' => 'varchar',
        'backend' => 'eav/entity_attribute_backend_array',
        'input' => 'multiselect',
        'label' => $code,
        'source' => 'eav/entity_attribute_source_table',
        'global' => $global
            ? Mage_Catalog_Model_Resource_Eav_Attribute::SCOPE_GLOBAL
            : Mage_Catalog_Model_Resource_Eav_Attribute::SCOPE_STORE,
        'required' => false,
        'user_defined' => true,
        'option' => ['values' => ['A', 'B']],
    ]);
    // The setup writes the options with raw SQL, so the cached attribute does not have them
    Mage::getSingleton('eav/config')->clear();

    $attribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, $code);
    $options = array_column($attribute->getSource()->getAllOptions(false), 'value', 'label');

    return ['code' => $code, 'optionA' => (int) $options['A']];
}

/**
 * @param array{code: string, optionA: int} $attribute
 */
function dynMultiselectCondition(string $type, array $attribute): array
{
    return [
        'type' => $type,
        'attribute' => $attribute['code'],
        'operator' => '()',
        'value' => (string) $attribute['optionA'],
    ];
}

/**
 * Run $callback and return the deprecations that the rule condition classes raise.
 *
 * @return list<string>
 */
function dynConditionDeprecations(callable $callback): array
{
    $deprecations = [];
    set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline) use (&$deprecations): bool {
        if (str_contains($errfile, '/Rule/Condition/')) {
            $deprecations[] = "$errstr in $errfile:$errline";
        }
        return true;
    }, E_DEPRECATED);

    try {
        $callback();
    } finally {
        restore_error_handler();
    }

    return $deprecations;
}

function dynDeleteMultiselectFixture(string $code, Mage_Catalog_Model_Product ...$products): void
{
    foreach ($products as $product) {
        $product->delete();
    }
    Mage::getModel('catalog/resource_eav_attribute')
        ->loadByCode(Mage_Catalog_Model_Product::ENTITY, $code)
        ->delete();
}

it('matches a multiselect attribute without a deprecation for a product that has no value', function (bool $global): void {
    $attribute = dynMultiselectAttribute($global);
    $token = uniqid();
    $with = dynProduct("dyn-ms-with-$token", [], [$attribute['code'] => [$attribute['optionA']]]);
    $without = dynProduct("dyn-ms-without-$token");

    try {
        $category = dynCategory();
        dynRule($category, [dynMultiselectCondition('catalog/category_dynamic_rule_condition_product', $attribute)]);

        $deprecations = dynConditionDeprecations(fn() => dynProcess($category));

        expect(array_keys(dynPositions($category)))->toBe([(int) $with->getId()])
            ->and($deprecations)->toBe([]);
    } finally {
        dynDeleteMultiselectFixture($attribute['code'], $with, $without);
    }
})->with(['global' => [true], 'store view' => [false]]);

it('matches a multiselect attribute in a catalog price rule without a deprecation for a product that has no value', function (bool $global): void {
    $attribute = dynMultiselectAttribute($global);
    $token = uniqid();
    $with = dynProduct("dyn-ms-cr-with-$token", [], [$attribute['code'] => [$attribute['optionA']]]);
    $without = dynProduct("dyn-ms-cr-without-$token");

    try {
        $rule = Mage::getModel('catalogrule/rule');
        $rule->setWebsiteIds([1]);
        $rule->getConditions()->loadArray([
            'type' => 'catalogrule/rule_condition_combine',
            'aggregator' => 'all',
            'value' => 1,
            'conditions' => [dynMultiselectCondition('catalogrule/rule_condition_product', $attribute)],
        ]);
        $rule->setProductsFilter([(int) $with->getId(), (int) $without->getId()]);

        $matches = [];
        $deprecations = dynConditionDeprecations(function () use ($rule, &$matches): void {
            $matches = $rule->getMatchingProductIds();
        });

        expect($matches[(int) $with->getId()][1])->toBe(1)
            ->and($matches[(int) $without->getId()][1])->toBe(0)
            ->and($deprecations)->toBe([]);
    } finally {
        dynDeleteMultiselectFixture($attribute['code'], $with, $without);
    }
})->with(['global' => [true], 'store view' => [false]]);
