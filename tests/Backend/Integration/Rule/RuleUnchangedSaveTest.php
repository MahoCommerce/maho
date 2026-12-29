<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Rule
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function ruleEditProduct(string $sku, array $data = []): Mage_Catalog_Model_Product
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
    $product->save();

    return $product;
}

/**
 * @return array{attribute: Mage_Catalog_Model_Resource_Eav_Attribute, code: string, options: list<int>}
 */
function ruleEditSelectAttribute(string $input = 'select', bool $usedForPromoRules = true): array
{
    $code = 'pest_rule_' . substr(uniqid(), -8);
    $attribute = Mage::getModel('catalog/resource_eav_attribute');
    $attribute->addData([
        'attribute_code' => $code,
        'entity_type_id' => Mage::getSingleton('eav/config')->getEntityType(Mage_Catalog_Model_Product::ENTITY)->getId(),
        'frontend_input' => $input,
        'frontend_label' => ['Material'],
        'backend_type' => $input === 'multiselect' ? 'varchar' : 'int',
        'source_model' => 'eav/entity_attribute_source_table',
        'is_global' => Mage_Catalog_Model_Resource_Eav_Attribute::SCOPE_GLOBAL,
        'is_user_defined' => 1,
        'is_used_for_promo_rules' => (int) $usedForPromoRules,
        'option' => [
            'value' => ['option_0' => ['Cotton'], 'option_1' => ['Linen'], 'option_2' => ['Wool']],
            'order' => ['option_0' => 0, 'option_1' => 1, 'option_2' => 2],
        ],
    ]);
    $attribute->save();

    $setup = Mage::getResourceModel('catalog/setup', 'core_setup');
    $setup->addAttributeToSet(
        Mage_Catalog_Model_Product::ENTITY,
        4,
        $setup->getDefaultAttributeGroupId(Mage_Catalog_Model_Product::ENTITY, 4),
        $attribute->getId(),
    );
    ruleEditForgetAttributes();

    $options = Mage::getResourceModel('eav/entity_attribute_option_collection')
        ->setAttributeFilter((int) $attribute->getId())
        ->setPositionOrder('asc')
        ->getAllIds();

    return ['attribute' => $attribute, 'code' => $code, 'options' => array_map(intval(...), $options)];
}

function ruleEditDeleteOption(string $code, int $optionId): void
{
    $attribute = Mage::getModel('catalog/resource_eav_attribute')
        ->loadByCode(Mage_Catalog_Model_Product::ENTITY, $code);
    $attribute->setData('option', ['value' => [$optionId => ['Deleted']], 'delete' => [$optionId => '1']]);
    $attribute->save();
    ruleEditForgetAttributes();
}

/** The next request of the admin loads the attribute and its options again. */
function ruleEditForgetAttributes(): void
{
    Mage::app()->cleanCache();
    Mage::getSingleton('eav/config')->clear();
    Mage::unregister('_singleton/eav/config');
    Mage::unregister('_resource_singleton/catalog/product');
    Mage::unregister('_singleton/catalog/product');
}

/**
 * Set the design and the controller action of an admin request. Mage::getBlockSingleton() takes the layout from the
 * action. An earlier test can leave the admin form renderers set, and their templates exist only in the admin design.
 */
function ruleEditSetAction(): void
{
    Mage::getDesign()->applyAdminDesign();
    Mage::app()->getLayout()->setArea('adminhtml');
    Mage::app()->getFrontController()->setAction(
        new Mage_Adminhtml_Controller_Action(Mage::app()->getRequest(), Mage::app()->getResponse()),
    );
}

/**
 * Render the conditions as the admin form does and return the fields that a browser submits for them.
 * A single select without a selected option submits its first option.
 */
function ruleEditSubmit(Mage_Rule_Model_Abstract $rule, string $tree = 'conditions'): array
{
    ruleEditSetAction();
    $element = new \Maho\Data\Form\Element\Text(['name' => $tree]);
    $element->setRule($rule);
    $html = $tree === 'actions'
        ? Mage::getBlockSingleton('rule/actions')->render($element)
        : Mage::getBlockSingleton('rule/conditions')->render($element);

    return ruleEditFields($html);
}

function ruleEditFields(string $html): array
{
    $pairs = [];
    $document = \Dom\HTMLDocument::createFromString('<!doctype html><form>' . $html . '</form>', LIBXML_NOERROR);
    foreach ($document->querySelectorAll('input[name], select[name]') as $field) {
        $name = $field->getAttribute('name');
        if ($field->localName === 'input') {
            $pairs[] = urlencode($name) . '=' . urlencode((string) $field->getAttribute('value'));
            continue;
        }
        $options = iterator_to_array($field->querySelectorAll('option'));
        $selected = array_values(array_filter($options, fn(\Dom\Element $option): bool => $option->hasAttribute('selected')));
        if (!$field->hasAttribute('multiple')) {
            $selected = $selected === [] ? array_slice($options, 0, 1) : array_slice($selected, -1);
        }
        foreach ($selected as $option) {
            $pairs[] = urlencode($name) . '=' . urlencode((string) $option->getAttribute('value'));
        }
    }
    parse_str(implode('&', $pairs), $post);

    return $post['rule'] ?? [];
}

/**
 * A list and a comma-separated text are the same value for "is one of".
 *
 * @return array{operator: string, value: string}
 */
function ruleEditFirstCondition(Mage_Rule_Model_Abstract $rule, string $tree = 'conditions'): array
{
    $combine = $tree === 'actions' ? $rule->getActions() : $rule->getConditions();
    $condition = $combine->getConditions()[0];

    return ['operator' => (string) $condition->getOperator(), 'value' => implode(',', (array) $condition->getData('value'))];
}

function ruleEditCategory(array $condition): Mage_Catalog_Model_Category
{
    $category = Mage::getModel('catalog/category');
    $category->setName('rule-edit-' . uniqid());
    $category->setPath('1/2');
    $category->setIsActive(1);
    $category->setIncludeInMenu(0);
    $category->setDisplayMode(Mage_Catalog_Model_Category::DM_PRODUCT);
    $category->setAttributeSetId($category->getDefaultAttributeSetId());
    $category->setIsDynamic(1);
    $category->save();

    $rule = Mage::getModel('catalog/category_dynamic_rule');
    $rule->setCategoryId((int) $category->getId());
    $rule->setIsActive();
    $rule->getConditions()->loadArray([
        'type' => 'catalog/category_dynamic_rule_condition_combine',
        'aggregator' => 'all',
        'value' => 1,
        'conditions' => [['type' => 'catalog/category_dynamic_rule_condition_product'] + $condition],
    ]);
    $rule->save();

    return $category;
}

function ruleEditCategoryRule(int $categoryId): Mage_Catalog_Model_Category_Dynamic_Rule
{
    $id = Mage::getResourceModel('catalog/category_dynamic_rule_collection')
        ->addCategoryFilter($categoryId)->getFirstItem()->getId();

    return Mage::getModel('catalog/category_dynamic_rule')->load($id);
}

/** The category form: open it, change nothing, save. */
function ruleEditSaveCategoryUnchanged(int $categoryId): void
{
    $post = ruleEditSubmit(ruleEditCategoryRule($categoryId));
    $category = Mage::getModel('catalog/category')->load($categoryId);
    $category->setDynamicRuleData($post);
    $category->save();
}

/**
 * @return list<int> The products of the category after a recalculation
 */
function ruleEditCategoryProducts(int $categoryId): array
{
    Mage::getModel('catalog/category_dynamic_processor')
        ->processDynamicCategory(Mage::getModel('catalog/category')->load($categoryId));
    $category = Mage::getModel('catalog/category')->load($categoryId);

    return array_map(intval(...), array_keys($category->getResource()->getProductsPosition($category)));
}

function ruleEditCatalogPriceRule(array $condition): Mage_CatalogRule_Model_Rule
{
    $rule = Mage::getModel('catalogrule/rule');
    $rule->addData([
        'name' => 'rule-edit-' . uniqid(),
        'is_active' => 0,
        'website_ids' => [1],
        'customer_group_ids' => [0],
        'simple_action' => 'by_percent',
        'discount_amount' => 10,
    ]);
    $rule->getConditions()->loadArray([
        'type' => 'catalogrule/rule_condition_combine',
        'aggregator' => 'all',
        'value' => 1,
        'conditions' => [['type' => 'catalogrule/rule_condition_product'] + $condition],
    ]);
    $rule->save();

    return Mage::getModel('catalogrule/rule')->load($rule->getId());
}

function ruleEditCartPriceRule(array $actionCondition): Mage_SalesRule_Model_Rule
{
    $rule = Mage::getModel('salesrule/rule');
    $rule->addData([
        'name' => 'rule-edit-' . uniqid(),
        'is_active' => 0,
        'website_ids' => [1],
        'customer_group_ids' => [0],
        'coupon_type' => Mage_SalesRule_Model_Rule::COUPON_TYPE_NO_COUPON,
        'simple_action' => 'by_percent',
        'discount_amount' => 10,
    ]);
    $rule->getActions()->loadArray([
        'type' => 'salesrule/rule_condition_product_combine',
        'aggregator' => 'all',
        'value' => 1,
        'conditions' => [['type' => 'salesrule/rule_condition_product'] + $actionCondition],
    ]);
    $rule->save();

    return Mage::getModel('salesrule/rule')->load($rule->getId());
}

/** The form of a price rule: open it, change nothing, save. */
function ruleEditSaveRuleUnchanged(Mage_Rule_Model_Abstract $rule, array $trees): Mage_Rule_Model_Abstract
{
    $post = [];
    foreach ($trees as $tree) {
        $post += ruleEditSubmit($rule, $tree);
    }
    $rule->loadPost($post)->save();

    return Mage::getModel($rule instanceof Mage_SalesRule_Model_Rule ? 'salesrule/rule' : 'catalogrule/rule')->load($rule->getId());
}

/*
 * Open a rule in the admin, change nothing and save it. The rule must stay the same, also when the form
 * does not offer the stored operator or the stored value.
 */

it('keeps the operator and the products of a dynamic category on an unchanged save', function (bool $asList): void {
    ['code' => $code, 'options' => $options] = ruleEditSelectAttribute();
    $cotton = ruleEditProduct('rule-edit-a-' . uniqid(), [$code => $options[0]]);
    $linen = ruleEditProduct('rule-edit-b-' . uniqid(), [$code => $options[1]]);
    ruleEditProduct('rule-edit-c-' . uniqid(), [$code => $options[2]]);

    $stored = $asList ? [(string) $options[0], (string) $options[1]] : $options[0] . ',' . $options[1];
    $categoryId = (int) ruleEditCategory(['attribute' => $code, 'operator' => '()', 'value' => $stored])->getId();
    $products = [(int) $cotton->getId(), (int) $linen->getId()];
    expect(ruleEditCategoryProducts($categoryId))->toEqualCanonicalizing($products);

    ruleEditSaveCategoryUnchanged($categoryId);

    expect(ruleEditFirstCondition(ruleEditCategoryRule($categoryId)))->toBe(['operator' => '()', 'value' => $options[0] . ',' . $options[1]])
        ->and(ruleEditCategoryProducts($categoryId))->toEqualCanonicalizing($products);
})->with(['value as text' => false, 'value as list' => true]);

it('keeps a deleted attribute option in a dynamic category on an unchanged save', function (): void {
    ['code' => $code, 'options' => $options] = ruleEditSelectAttribute();
    $categoryId = (int) ruleEditCategory(['attribute' => $code, 'operator' => '==', 'value' => (string) $options[0]])->getId();
    ruleEditDeleteOption($code, $options[0]);
    expect(ruleEditCategoryProducts($categoryId))->toBe([]);

    ruleEditSaveCategoryUnchanged($categoryId);

    expect(ruleEditFirstCondition(ruleEditCategoryRule($categoryId)))->toBe(['operator' => '==', 'value' => (string) $options[0]])
        ->and(ruleEditCategoryProducts($categoryId))->toBe([]);
});

it('keeps a deleted attribute option in a catalog price rule on an unchanged save', function (): void {
    ['code' => $code, 'options' => $options] = ruleEditSelectAttribute();
    $rule = ruleEditCatalogPriceRule(['attribute' => $code, 'operator' => '==', 'value' => (string) $options[0]]);
    ruleEditDeleteOption($code, $options[0]);

    $saved = ruleEditSaveRuleUnchanged(Mage::getModel('catalogrule/rule')->load($rule->getId()), ['conditions']);

    expect(ruleEditFirstCondition($saved))->toBe(['operator' => '==', 'value' => (string) $options[0]]);
});

it('keeps a deleted attribute option in the actions of a cart price rule on an unchanged save', function (): void {
    ['code' => $code, 'options' => $options] = ruleEditSelectAttribute();
    $rule = ruleEditCartPriceRule(['attribute' => $code, 'operator' => '==', 'value' => (string) $options[0]]);
    ruleEditDeleteOption($code, $options[0]);

    $saved = ruleEditSaveRuleUnchanged(Mage::getModel('salesrule/rule')->load($rule->getId()), ['conditions', 'actions']);

    expect(ruleEditFirstCondition($saved, 'actions'))->toBe(['operator' => '==', 'value' => (string) $options[0]]);
});

it('keeps the options of a multiple select that are deleted, next to the ones that still exist', function (): void {
    ['code' => $code, 'options' => $options] = ruleEditSelectAttribute('multiselect');
    $rule = ruleEditCatalogPriceRule(['attribute' => $code, 'operator' => '()', 'value' => [(string) $options[0], (string) $options[1]]]);
    ruleEditDeleteOption($code, $options[0]);

    $condition = Mage::getModel('catalogrule/rule')->load($rule->getId())->getConditions()->getConditions()[0];
    $saved = ruleEditSaveRuleUnchanged(Mage::getModel('catalogrule/rule')->load($rule->getId()), ['conditions']);

    $values = explode(',', ruleEditFirstCondition($saved)['value']);
    expect($values)->toEqualCanonicalizing([(string) $options[0], (string) $options[1]])
        ->and(ruleEditFirstCondition($saved)['operator'])->toBe('()')
        ->and($condition->getValueElement()->getValueName())->toBe($options[0] . ' (no longer available), Linen');
});

it('keeps a deleted customer group in a customer segment on an unchanged save', function (): void {
    $group = Mage::getModel('customer/group')->setCustomerGroupCode('rule-edit-' . substr(uniqid(), -8))->setTaxClassId(3)->save();
    $groupId = (string) $group->getId();
    $conditions = Mage::helper('core')->jsonEncode([
        'type' => 'customersegmentation/segment_condition_combine',
        'aggregator' => 'all',
        'value' => 1,
        'conditions' => [[
            'type' => 'customersegmentation/segment_condition_customer_attributes',
            'attribute' => 'group_id',
            'operator' => '==',
            'value' => $groupId,
        ]],
    ]);
    $group->delete();

    $segment = Mage::getModel('customersegmentation/segment')->setConditionsSerialized($conditions);
    $segment->loadPost(ruleEditSubmit($segment));
    $condition = Mage::getModel('customersegmentation/segment')->setConditionsSerialized($conditions)
        ->getConditions()->getConditions()[0];

    expect(ruleEditFirstCondition($segment))->toBe(['operator' => '==', 'value' => $groupId])
        ->and($condition->getValueElement()->getValueName())->toBe($groupId . ' (no longer available)');
});

it('keeps a list of a single select that the operator does not take, so that the rule still matches nothing', function (string $operator): void {
    ['code' => $code, 'options' => $options] = ruleEditSelectAttribute();
    $product = ruleEditProduct('rule-edit-' . uniqid(), [$code => $options[2]]);
    $list = [(string) $options[0], (string) $options[1]];
    $rule = ruleEditCatalogPriceRule(['attribute' => $code, 'operator' => $operator, 'value' => $list]);
    expect($rule->getConditions()->validate($product))->toBeFalse();

    $saved = ruleEditSaveRuleUnchanged($rule, ['conditions']);
    $condition = $saved->getConditions()->getConditions()[0];

    expect($condition->getOperator())->toBe($operator)
        ->and($condition->getData('value'))->toBe($list)
        ->and($saved->getConditions()->validate($product))->toBeFalse();
})->with(['is' => '==', 'is not' => '!=']);

it('labels a stored list and shows that a deleted option is no longer available', function (): void {
    ['code' => $code, 'options' => $options] = ruleEditSelectAttribute();
    $list = ruleEditCatalogPriceRule(['attribute' => $code, 'operator' => '()', 'value' => $options[0] . ',' . $options[1]]);
    ruleEditDeleteOption($code, $options[0]);

    $condition = Mage::getModel('catalogrule/rule')->load($list->getId())->getConditions()->getConditions()[0];
    ruleEditSetAction();

    expect($condition->getOperatorElement()->getValueName())->toBe('is one of')
        ->and($condition->getValueElement()->getValueName())->toBe($options[0] . ' (no longer available), Linen');
});

it('names the stored IDs when all selected options of a multiple select are deleted', function (): void {
    ['code' => $code, 'options' => $options] = ruleEditSelectAttribute('multiselect');
    $rule = ruleEditCatalogPriceRule(['attribute' => $code, 'operator' => '()', 'value' => [(string) $options[0]]]);
    ruleEditDeleteOption($code, $options[0]);
    $condition = Mage::getModel('catalogrule/rule')->load($rule->getId())->getConditions()->getConditions()[0];

    expect($condition->asString())->toEndWith('is one of ' . $options[0]);

    $saved = ruleEditSaveRuleUnchanged(Mage::getModel('catalogrule/rule')->load($rule->getId()), ['conditions']);

    expect(ruleEditFirstCondition($saved))->toBe(['operator' => '()', 'value' => (string) $options[0]]);
});

it('shows and keeps an existing product attribute that is not used for promo rules', function (): void {
    ['code' => $code, 'options' => $options] = ruleEditSelectAttribute(usedForPromoRules: false);
    $rule = ruleEditCatalogPriceRule(['attribute' => $code, 'operator' => '==', 'value' => (string) $options[1]]);

    ruleEditSetAction();
    $condition = Mage::getModel('catalogrule/rule')->load($rule->getId())->getConditions()->getConditions()[0];
    expect(array_key_exists($code, $condition->getAttributeOption()))->toBeFalse()
        ->and($condition->getAttributeElement()->getHtml())->toEndWith('value="' . $code . '"/> ' . $code . '&nbsp;');

    $saved = ruleEditSaveRuleUnchanged(Mage::getModel('catalogrule/rule')->load($rule->getId()), ['conditions']);

    expect($saved->getConditions()->getConditions()[0]->getAttribute())->toBe($code)
        ->and(ruleEditFirstCondition($saved))->toBe(['operator' => '==', 'value' => (string) $options[1]]);
});

it('keeps a deleted customer attribute and its list of values in a customer segment on an unchanged save', function (string $operator, array|string $posted): void {
    $conditions = Mage::helper('core')->jsonEncode([
        'type' => 'customersegmentation/segment_condition_combine',
        'aggregator' => 'all',
        'value' => 1,
        'conditions' => [[
            'type' => 'customersegmentation/segment_condition_customer_attributes',
            'attribute' => 'pest_deleted_attribute',
            'operator' => $operator,
            'value' => ['5', '7'],
        ]],
    ]);

    $segment = Mage::getModel('customersegmentation/segment')->setConditionsSerialized($conditions);
    $post = ruleEditSubmit($segment);

    expect($post['conditions']['1--1'])->toMatchArray(['attribute' => 'pest_deleted_attribute', 'operator' => $operator, 'value' => $posted]);
})->with([
    'operator that takes one value' => ['==', ['5', '7']],
    'operator that takes a list' => ['()', '5,7'],
]);

it('adds no second option for an offered option of a group, and keeps a shipping method that is gone', function (string $method): void {
    $rule = Mage::getModel('salesrule/rule');
    $rule->getConditions()->loadArray([
        'type' => 'salesrule/rule_condition_combine',
        'aggregator' => 'all',
        'value' => 1,
        'conditions' => [[
            'type' => 'salesrule/rule_condition_address',
            'attribute' => 'shipping_method',
            'operator' => '==',
            'value' => $method,
        ]],
    ]);
    // A form takes each field only one time, so render one time
    ruleEditSetAction();
    $element = new \Maho\Data\Form\Element\Text(['name' => 'conditions']);
    $element->setRule($rule);
    $html = Mage::getBlockSingleton('rule/conditions')->render($element);

    expect(substr_count($html, 'value="' . $method . '"'))->toBe(1)
        ->and(ruleEditFields($html)['conditions']['1--1']['value'])->toBe($method);
})->with(['offered' => 'flatrate_flatrate', 'gone' => 'gone_express']);

it('renders the same fields as before for a new condition and for an offered operator and value', function (array $condition, array $selected): void {
    ['code' => $code, 'options' => $options] = ruleEditSelectAttribute();
    $condition = array_map(fn(string $value): string => $value === 'linen' ? (string) $options[1] : $value, $condition);
    $rule = ruleEditCatalogPriceRule(['attribute' => $code] + $condition);
    $leaf = $rule->getConditions()->getConditions()[0];

    ruleEditSetAction();

    $mark = fn(bool $on): string => $on ? ' selected="selected"' : '';
    expect($leaf->getOperatorElement()->getElementHtml())->toBe(
        '<select id="conditions__1--1__operator" name="rule[conditions][1--1][operator]" class=" select">' . "\n"
        . '<option value="=="' . $mark($selected[0] === '==') . '>is</option>' . "\n"
        . '<option value="!="' . $mark($selected[0] === '!=') . '>is not</option>' . "\n"
        . '</select>' . "\n",
    )->and($leaf->getValueElement()->getElementHtml())->toBe(
        '<select id="conditions__1--1__value" name="rule[conditions][1--1][value]" class=" select">' . "\n"
        . '<option value=""' . $mark($selected[1] === '') . '></option>' . "\n"
        . '<option value="' . $options[0] . '">Cotton</option>' . "\n"
        . '<option value="' . $options[1] . '"' . $mark($selected[1] === 'linen') . '>Linen</option>' . "\n"
        . '<option value="' . $options[2] . '">Wool</option>' . "\n"
        . '</select>' . "\n",
    );
})->with([
    'new condition' => [[], ['', '']],
    'empty value' => [['operator' => '==', 'value' => ''], ['==', '']],
    'offered operator and value' => [['operator' => '!=', 'value' => 'linen'], ['!=', 'linen']],
]);
