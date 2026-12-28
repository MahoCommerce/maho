<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Tests\Helpers\AdminRoleFixture;

uses(Tests\MahoBackendTestCase::class);

/**
 * Run one action of an admin controller with the given request parameters.
 */
function categoryAttributeAdminRun(string $class, string $controllerName, string $action, array $params): void
{
    $request = new Mage_Core_Controller_Request_Http(
        SymfonyRequest::create("/index.php/admin/{$controllerName}/{$action}", 'POST', $params + ['entity_type' => Mage_Catalog_Model_Category::ENTITY]),
    );
    $request->setRouteName('adminhtml')
        ->setControllerName($controllerName)
        ->setActionName($action)
        ->setDispatched(true);
    Mage::app()->setRequest($request);

    $controller = new $class($request, new Mage_Core_Controller_Response_Http());
    try {
        $controller->{$action . 'Action'}();
    } catch (Throwable) {
        // The trailing redirect builds an admin url that needs no assertion here
    }
}

/**
 * @return array{errors: list<string>, success: list<string>}
 */
function categoryAttributeAdminMessages(): array
{
    $messages = Mage::getSingleton('adminhtml/session')->getMessages(true);
    return [
        'errors' => array_map(fn($m) => $m->getText(), $messages->getErrors()),
        'success' => array_map(fn($m) => $m->getText(), $messages->getItemsByType('success')),
    ];
}

function categoryAttributeAdminTypeId(): int
{
    return (int) Mage::getSingleton('eav/config')->getEntityType(Mage_Catalog_Model_Category::ENTITY)->getId();
}

function categoryAttributeAdminDefaultSetId(): int
{
    return (int) Mage::getSingleton('eav/config')->getEntityType(Mage_Catalog_Model_Category::ENTITY)->getDefaultAttributeSetId();
}

function categoryAttributeAdminCreateSet(string $name): Mage_Eav_Model_Entity_Attribute_Set
{
    $set = Mage::getModel('eav/entity_attribute_set')
        ->setEntityTypeId(categoryAttributeAdminTypeId())
        ->setAttributeSetName($name);
    $set->save();
    $set->initFromSkeleton(categoryAttributeAdminDefaultSetId())->save();
    return $set;
}

beforeEach(function (): void {
    $this->user = AdminRoleFixture::login([
        'admin/system/attributes/catalog_category',
    ]);
    $this->code = 'pest_cat_' . substr(uniqid(), -6);
    $this->setIds = [];
    Mage::getSingleton('adminhtml/session')->getMessages(true);
});

afterEach(function (): void {
    $attribute = Mage::getModel('catalog/resource_eav_attribute')
        ->loadByCode(Mage_Catalog_Model_Category::ENTITY, $this->code);
    if ($attribute->getId()) {
        $attribute->delete();
    }
    foreach ($this->setIds as $setId) {
        Mage::getModel('eav/entity_attribute_set')->setId($setId)->delete();
    }
    Mage::getSingleton('eav/config')->clear();
    AdminRoleFixture::delete($this->user);
});

it('creates a category dropdown attribute with its options', function (): void {
    categoryAttributeAdminRun(Mage_Adminhtml_Eav_AttributeController::class, 'eav_attribute', 'save', [
        'attribute_code' => $this->code,
        'frontend_input' => 'select',
        'frontend_label' => ['Pest <b>Color</b>'],
        'is_global' => Mage_Catalog_Model_Resource_Eav_Attribute::SCOPE_GLOBAL,
        'is_visible_on_front' => 1,
        'option' => [
            'value' => ['option_0' => ['Red']],
            'order' => ['option_0' => 1],
            'delete' => ['option_0' => ''],
        ],
    ]);

    expect(categoryAttributeAdminMessages()['success'])->toBe(['The attribute has been saved.']);

    $attribute = Mage::getModel('catalog/resource_eav_attribute')
        ->loadByCode(Mage_Catalog_Model_Category::ENTITY, $this->code);
    $labels = array_column($attribute->setStoreId(0)->getSource()->getAllOptions(false), 'label');

    expect((int) $attribute->getEntityTypeId())->toBe(categoryAttributeAdminTypeId())
        ->and($attribute->getIsUserDefined())->toBeTrue()
        ->and($attribute->getBackendType())->toBe('int')
        ->and($attribute->getFrontendLabel())->toBe('Pest Color')
        ->and((int) $attribute->getIsVisibleOnFront())->toBe(1)
        ->and($labels)->toBe(['Red']);
});

it('adds a new category attribute to the first group of the default set', function (): void {
    categoryAttributeAdminRun(Mage_Adminhtml_Eav_AttributeController::class, 'eav_attribute', 'save', [
        'attribute_code' => $this->code,
        'frontend_input' => 'text',
        'frontend_label' => ['Pest Text'],
    ]);

    $attributeId = (int) Mage::getModel('catalog/resource_eav_attribute')
        ->loadByCode(Mage_Catalog_Model_Category::ENTITY, $this->code)
        ->getId();
    $firstGroupId = (int) Mage::getResourceModel('eav/entity_attribute_group_collection')
        ->setAttributeSetFilter(categoryAttributeAdminDefaultSetId())
        ->setSortOrder()
        ->getFirstItem()
        ->getId();
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');
    $rows = $adapter->fetchAll($adapter->select()
        ->from(Mage::getSingleton('core/resource')->getTableName('eav/entity_attribute'), ['attribute_set_id', 'attribute_group_id'])
        ->where('attribute_id = ?', $attributeId));

    expect($rows)->toBe([[
        'attribute_set_id' => categoryAttributeAdminDefaultSetId(),
        'attribute_group_id' => $firstGroupId,
    ]]);
});

it('rejects an input type that the category entity does not offer', function (): void {
    categoryAttributeAdminRun(Mage_Adminhtml_Eav_AttributeController::class, 'eav_attribute', 'save', [
        'attribute_code' => $this->code,
        'frontend_input' => 'price',
        'frontend_label' => ['Pest Price'],
    ]);

    $attribute = Mage::getModel('catalog/resource_eav_attribute')
        ->loadByCode(Mage_Catalog_Model_Category::ENTITY, $this->code);

    expect(categoryAttributeAdminMessages()['errors'])->toBe(['Input type "price" not found in the input types list.'])
        ->and($attribute->getId())->toBeNull();
});

it('offers the image input type for categories, not for products', function (): void {
    $category = Mage::getModel('catalog/resource_eav_attribute')
        ->setEntityTypeId(categoryAttributeAdminTypeId());
    $product = Mage::getModel('catalog/resource_eav_attribute')
        ->setEntityTypeId((int) Mage::getSingleton('eav/config')->getEntityType(Mage_Catalog_Model_Product::ENTITY)->getId());

    expect($category->getInputTypes())->toHaveKey('image')
        ->and($product->getInputTypes())->not->toHaveKey('image');
});

it('ignores the entity type, the storage and the models in the posted data', function (): void {
    $productTypeId = (int) Mage::getSingleton('eav/config')->getEntityType(Mage_Catalog_Model_Product::ENTITY)->getId();
    $posted = [
        'entity_type_id' => $productTypeId,
        'backend_type' => 'decimal',
        'backend_model' => 'eav/entity_attribute_backend_array',
        'source_model' => 'eav/entity_attribute_source_boolean',
        'frontend_model' => 'eav/entity_attribute_frontend_datetime',
    ];
    categoryAttributeAdminRun(Mage_Adminhtml_Eav_AttributeController::class, 'eav_attribute', 'save', $posted + [
        'attribute_code' => $this->code,
        'frontend_input' => 'text',
        'frontend_label' => ['Pest Text'],
    ]);
    $attribute = Mage::getModel('catalog/resource_eav_attribute')
        ->loadByCode(Mage_Catalog_Model_Category::ENTITY, $this->code);

    categoryAttributeAdminRun(Mage_Adminhtml_Eav_AttributeController::class, 'eav_attribute', 'save', $posted + [
        'attribute_id' => $attribute->getId(),
        'frontend_label' => ['Pest Text'],
    ]);
    $reloaded = Mage::getModel('catalog/resource_eav_attribute')->load($attribute->getId());

    expect((int) $reloaded->getEntityTypeId())->toBe(categoryAttributeAdminTypeId())
        ->and($reloaded->getBackendType())->toBe('varchar')
        ->and($reloaded->getData('backend_model'))->toBeEmpty()
        ->and($reloaded->getData('source_model'))->toBeEmpty()
        ->and($reloaded->getData('frontend_model'))->toBeEmpty();
});

it('does not update a product attribute through the category page', function (): void {
    $name = Mage::getModel('catalog/resource_eav_attribute')
        ->loadByCode(Mage_Catalog_Model_Product::ENTITY, 'name');

    categoryAttributeAdminRun(Mage_Adminhtml_Eav_AttributeController::class, 'eav_attribute', 'save', [
        'attribute_id' => $name->getId(),
        'frontend_label' => ['Hijacked'],
    ]);

    $reloaded = Mage::getModel('catalog/resource_eav_attribute')->load($name->getId());
    expect(categoryAttributeAdminMessages()['errors'])->toBe(['This attribute no longer exists.'])
        ->and($reloaded->getFrontendLabel())->toBe($name->getFrontendLabel());
});

it('deletes a user-defined category attribute and refuses a system one', function (): void {
    $system = Mage::getModel('catalog/resource_eav_attribute')
        ->loadByCode(Mage_Catalog_Model_Category::ENTITY, 'name');
    categoryAttributeAdminRun(Mage_Adminhtml_Eav_AttributeController::class, 'eav_attribute', 'delete', [
        'attribute_id' => $system->getId(),
    ]);
    expect(categoryAttributeAdminMessages()['errors'])->toBe(['A system attribute cannot be deleted.']);

    $attribute = Mage::getModel('catalog/resource_eav_attribute')->setData([
        'entity_type_id' => categoryAttributeAdminTypeId(),
        'attribute_code' => $this->code,
        'backend_type' => 'varchar',
        'frontend_input' => 'text',
        'frontend_label' => 'Pest Text',
        'is_user_defined' => 1,
    ])->save();

    categoryAttributeAdminRun(Mage_Adminhtml_Eav_AttributeController::class, 'eav_attribute', 'delete', [
        'attribute_id' => $attribute->getId(),
    ]);

    expect(categoryAttributeAdminMessages()['success'])->toBe(['The attribute has been deleted.'])
        ->and(Mage::getModel('catalog/resource_eav_attribute')->load($attribute->getId())->getId())->toBeNull();
});

it('creates a category set with the groups of the set it is based on', function (): void {
    $name = 'Pest Set ' . uniqid();
    categoryAttributeAdminRun(Mage_Adminhtml_Eav_SetController::class, 'eav_set', 'save', [
        'gotoEdit' => '1',
        'attribute_set_name' => $name,
        'skeleton_set' => categoryAttributeAdminDefaultSetId(),
    ]);

    $set = Mage::getResourceModel('eav/entity_attribute_set_collection')
        ->setEntityTypeFilter(categoryAttributeAdminTypeId())
        ->addFieldToFilter('attribute_set_name', $name)
        ->getFirstItem();
    $this->setIds[] = (int) $set->getId();
    $groupCount = fn(int $setId) => Mage::getResourceModel('eav/entity_attribute_group_collection')
        ->setAttributeSetFilter($setId)
        ->getSize();

    expect(categoryAttributeAdminMessages()['success'])->toBe(['The attribute set has been saved.'])
        ->and($set->getId())->not->toBeNull()
        ->and($groupCount((int) $set->getId()))->toBe($groupCount(categoryAttributeAdminDefaultSetId()));
});

it('moves the categories of a deleted set to the default set', function (): void {
    $set = categoryAttributeAdminCreateSet('Pest Delete ' . uniqid());
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    $table = Mage::getSingleton('core/resource')->getTableName('catalog/category');
    $categoryId = (int) $adapter->fetchOne($adapter->select()->from($table, ['entity_id'])->where('level = 2')->limit(1));
    $originalSetId = (int) $adapter->fetchOne($adapter->select()->from($table, ['attribute_set_id'])->where('entity_id = ?', $categoryId));
    $adapter->update($table, ['attribute_set_id' => (int) $set->getId()], ['entity_id = ?' => $categoryId]);

    try {
        categoryAttributeAdminRun(Mage_Adminhtml_Eav_SetController::class, 'eav_set', 'delete', [
            'id' => $set->getId(),
        ]);
        $setId = (int) $adapter->fetchOne($adapter->select()->from($table, ['attribute_set_id'])->where('entity_id = ?', $categoryId));

        expect(categoryAttributeAdminMessages()['success'])->toBe(['The attribute set has been removed.'])
            ->and($setId)->toBe(categoryAttributeAdminDefaultSetId())
            ->and(Mage::getModel('eav/entity_attribute_set')->load($set->getId())->getId())->toBeNull();
    } finally {
        $adapter->update($table, ['attribute_set_id' => $originalSetId], ['entity_id = ?' => $categoryId]);
    }
});

it('refuses to delete the default category set or a product set', function (): void {
    $productSetId = (int) Mage::getSingleton('eav/config')->getEntityType(Mage_Catalog_Model_Product::ENTITY)->getDefaultAttributeSetId();

    $cases = [
        categoryAttributeAdminDefaultSetId() => 'The default attribute set cannot be deleted.',
        $productSetId => 'Attribute set not found',
    ];
    foreach ($cases as $setId => $message) {
        categoryAttributeAdminRun(Mage_Adminhtml_Eav_SetController::class, 'eav_set', 'delete', [
            'id' => $setId,
        ]);
        expect(categoryAttributeAdminMessages()['errors'])->toBe([$message])
            ->and(Mage::getModel('eav/entity_attribute_set')->load($setId)->getId())->not->toBeNull();
    }
});

it('refuses to delete a group of a set that holds a system attribute', function (): void {
    $set = categoryAttributeAdminCreateSet('Pest Group ' . uniqid());
    $this->setIds[] = (int) $set->getId();
    $groups = Mage::getResourceModel('eav/entity_attribute_group_collection')
        ->setAttributeSetFilter((int) $set->getId())
        ->setSortOrder();
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');
    $nameGroupId = (int) $adapter->fetchOne($adapter->select()
        ->from(Mage::getSingleton('core/resource')->getTableName('eav/entity_attribute'), ['attribute_group_id'])
        ->where('attribute_set_id = ?', (int) $set->getId())
        ->where('attribute_id = ?', (int) Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Category::ENTITY, 'name')->getId()));

    $data = [
        'attribute_set_name' => $set->getAttributeSetName(),
        'groups' => [],
        'attributes' => [],
        'not_attributes' => [],
        'removeGroups' => [$nameGroupId],
    ];
    foreach ($groups as $group) {
        if ((int) $group->getId() !== $nameGroupId) {
            $data['groups'][] = [$group->getId(), $group->getAttributeGroupName(), (int) $group->getSortOrder()];
        }
    }
    categoryAttributeAdminRun(Mage_Adminhtml_Eav_SetController::class, 'eav_set', 'save', [
        'id' => $set->getId(),
        'data' => Mage::helper('core')->jsonEncode($data),
    ]);

    expect($nameGroupId)->toBeGreaterThan(0)
        ->and(Mage::getModel('eav/entity_attribute_group')->load($nameGroupId)->getId())->not->toBeNull();
});

it('gives a category the attributes of its own set', function (): void {
    $set = categoryAttributeAdminCreateSet('Pest Brand ' . uniqid());
    $this->setIds[] = (int) $set->getId();
    $groupId = (int) Mage::getResourceModel('eav/entity_attribute_group_collection')
        ->setAttributeSetFilter((int) $set->getId())
        ->setSortOrder()
        ->getFirstItem()
        ->getId();

    Mage::getModel('catalog/resource_eav_attribute')->setData([
        'entity_type_id' => categoryAttributeAdminTypeId(),
        'attribute_code' => $this->code,
        'backend_type' => 'varchar',
        'frontend_input' => 'text',
        'frontend_label' => 'Pest Brand Story',
        'is_user_defined' => 1,
        'attribute_set_id' => (int) $set->getId(),
        'attribute_group_id' => $groupId,
    ])->save();
    Mage::getSingleton('eav/config')->clear();

    $inSet = Mage::getModel('catalog/category')->setAttributeSetId((int) $set->getId());
    $inDefault = Mage::getModel('catalog/category')->setAttributeSetId(categoryAttributeAdminDefaultSetId());

    expect($inSet->getAttributes())->toHaveKey($this->code)
        ->and($inSet->getAttributes())->toHaveKey('name')
        ->and($inDefault->getAttributes())->not->toHaveKey($this->code);
});

it('keeps the system attributes of categories off System > Attributes, is_dynamic included', function (): void {
    $type = Mage::getSingleton('eav/config')->getEntityType(Mage_Catalog_Model_Category::ENTITY);

    $codes = Mage::helper('eav')->getManagedAttributeCollection($type)->getColumnValues('attribute_code');

    expect($codes)->not->toContain('name')
        ->and($codes)->not->toContain('is_dynamic')
        ->and(Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Category::ENTITY, 'is_dynamic')->getIsUserDefined())->toBeFalse();
});

/**
 * Render the category tab of the default set that holds $code. Give its group the name $groupName first, when it is set.
 */
function categoryAttributeAdminTabHtml(string $code, ?string $groupName = null): string
{
    $setId = categoryAttributeAdminDefaultSetId();
    $category = Mage::getModel('catalog/category')->setStoreId(0)->setAttributeSetId($setId);
    $groups = Mage::getResourceModel('eav/entity_attribute_group_collection')->setAttributeSetFilter($setId);

    foreach ($groups as $group) {
        $attributes = array_filter(
            $category->getAttributes(),
            fn($attribute) => $attribute->isInGroup($setId, (int) $group->getId()),
        );
        if (!isset($attributes[$code])) {
            continue;
        }
        if ($groupName !== null) {
            $group->setAttributeGroupName($groupName);
        }

        // The rule conditions get their renderers from the layout of the current action
        $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create('/index.php/admin/catalog_category/edit'));
        $request->setRouteName('adminhtml')->setControllerName('catalog_category')->setActionName('edit');
        $controller = new Mage_Adminhtml_Catalog_CategoryController($request, new Mage_Core_Controller_Response_Http());
        $front = Mage::app()->getFrontController();
        $previousAction = $front->getAction();

        Mage::register('current_category', $category, true);
        $design = Mage::getDesign();
        [$area, $package, $theme] = [$design->getArea(), $design->getPackageName(), $design->getTheme('template')];
        $design->setArea('adminhtml')->setPackageName('default')->setTheme('default');
        $front->setAction($controller);
        try {
            $layout = $controller->getLayout();
            $layout->createBlock('page/html_head', 'head');
            return $layout->createBlock('adminhtml/catalog_category_tab_attributes')
                ->setGroup($group)
                ->setAttributes($attributes)
                ->toHtml();
        } finally {
            $front->setAction($previousAction);
            $design->setArea($area)->setPackageName($package)->setTheme($theme);
            Mage::unregister('current_category');
        }
    }

    throw new RuntimeException("No group of the default category set holds {$code}.");
}

it('shows the dynamic rules on the tab that holds Is Dynamic Category, whatever the name of its group', function (): void {
    $rules = categoryAttributeAdminTabHtml('is_dynamic', 'Smart Category');
    $general = categoryAttributeAdminTabHtml('name');

    expect($rules)->toContain('rule[conditions]')
        ->and($rules)->toContain('VarienRulesForm')
        ->and($general)->not->toContain('rule[conditions]')
        ->and($general)->not->toContain('VarienRulesForm');
});
