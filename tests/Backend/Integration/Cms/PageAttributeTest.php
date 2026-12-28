<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * @param array{attribute_code: string, ...<string, int|string|array<string, array<string, int|string[]>>>} $data
 */
function pageAttributeTestAttribute(array $data): Mage_Cms_Model_Attribute
{
    $type = Mage::getSingleton('eav/config')->getEntityType(Mage_Cms_Model_Page::ENTITY);
    /** @var Mage_Cms_Model_Attribute $attribute */
    $attribute = Mage::getModel('cms/attribute')->setData($data + [
        'entity_type_id' => (int) $type->getId(),
        'backend_type' => 'static',
        'frontend_label' => $data['attribute_code'],
        'is_user_defined' => 1,
    ]);
    $attribute->save();
    Mage::getSingleton('eav/config')->clear();
    return $attribute;
}

function pageAttributeTestPage(array $data): Mage_Cms_Model_Page
{
    $page = Mage::getModel('cms/page')->setData($data + [
        'identifier' => 'pest-page-attribute-' . uniqid(),
        'title' => 'Pest Page Attribute',
        'content' => '<p>Pest</p>',
        'stores' => [0],
        'is_active' => 1,
    ]);
    return $page;
}

beforeEach(function (): void {
    $suffix = substr(uniqid(), -6);
    $this->codes = ['text' => 'pest_campaign_' . $suffix, 'multi' => 'pest_tags_' . $suffix, 'date' => 'pest_review_' . $suffix];
    $this->attributes = [];
    $this->pages = [];
    $resource = Mage::getSingleton('core/resource');
    $this->connection = $resource->getConnection('core_write');
    $this->table = $resource->getTableName('cms/page');
});

afterEach(function (): void {
    foreach ($this->pages as $page) {
        if ($page->getId()) {
            $page->delete();
        }
    }
    foreach ($this->attributes as $attribute) {
        if ($attribute->getId()) {
            $attribute->delete();
        }
    }
    foreach ($this->codes as $code) {
        if ($this->connection->tableColumnExists($this->table, $code)) {
            $this->connection->dropColumn($this->table, $code);
        }
    }
    $this->connection->resetDdlCache($this->table);
    Mage::getSingleton('eav/config')->clear();
});

it('gives CMS pages an entity type for their fields', function (): void {
    $type = Mage::getSingleton('eav/config')->getEntityType(Mage_Cms_Model_Page::ENTITY);

    expect((int) $type->getId())->toBeGreaterThan(0)
        ->and($type->getAttributeModel())->toBe('cms/attribute')
        ->and((int) $type->getDefaultAttributeSetId())->toBeGreaterThan(0);
});

it('refuses a field whose code is a column of cms_page or a data key of a page', function (string $code): void {
    expect(fn(): Mage_Cms_Model_Attribute => pageAttributeTestAttribute(['attribute_code' => $code, 'frontend_input' => 'text']))
        ->toThrow(Mage_Core_Exception::class);
})->with(['title', 'identifier', 'stores', 'store_id']);

it('adds the column of a new field and drops it after a delete', function (): void {
    $code = $this->codes['text'];
    $attribute = pageAttributeTestAttribute(['attribute_code' => $code, 'frontend_input' => 'text']);

    $this->connection->resetDdlCache($this->table);
    expect($this->connection->tableColumnExists($this->table, $code))->toBeTrue()
        ->and(Mage::getResourceSingleton('cms/page')->getCustomAttributes())->toHaveKey($code);

    $attribute->delete();
    Mage::getSingleton('eav/config')->clear();

    $this->connection->resetDdlCache($this->table);
    expect($this->connection->tableColumnExists($this->table, $code))->toBeFalse()
        ->and(Mage::getResourceSingleton('cms/page')->getCustomAttributes())->not->toHaveKey($code);
});

it('saves a text, a multiselect and a date value of a page', function (): void {
    $this->attributes[] = pageAttributeTestAttribute(['attribute_code' => $this->codes['text'], 'frontend_input' => 'text']);
    $multi = $this->attributes[] = pageAttributeTestAttribute([
        'attribute_code' => $this->codes['multi'],
        'frontend_input' => 'multiselect',
        'option' => ['value' => ['o1' => ['Spring'], 'o2' => ['Summer']], 'order' => ['o1' => 1, 'o2' => 2]],
    ]);
    $this->attributes[] = pageAttributeTestAttribute(['attribute_code' => $this->codes['date'], 'frontend_input' => 'date']);
    $optionIds = array_map(strval(...), array_column($multi->getSource()->getAllOptions(false), 'value'));

    $page = $this->pages[] = pageAttributeTestPage([
        $this->codes['text'] => 'SPRING26',
        $this->codes['multi'] => $optionIds,
        $this->codes['date'] => '2026-03-21',
    ]);
    $page->save();

    $loaded = Mage::getModel('cms/page')->load($page->getId());
    expect($loaded->getData($this->codes['text']))->toBe('SPRING26')
        ->and((string) $loaded->getData($this->codes['multi']))->toBe(implode(',', $optionIds))
        ->and(substr((string) $loaded->getData($this->codes['date']), 0, 10))->toBe('2026-03-21');
});

it('keeps the stored value when a save does not send the field', function (): void {
    $this->attributes[] = pageAttributeTestAttribute(['attribute_code' => $this->codes['text'], 'frontend_input' => 'text']);
    $page = $this->pages[] = pageAttributeTestPage([$this->codes['text'] => 'KEEP']);
    $page->save();

    $update = Mage::getModel('cms/page')->load($page->getId());
    $update->unsetData($this->codes['text'])->setTitle('Pest Page Attribute Renamed')->save();

    expect(Mage::getModel('cms/page')->load($page->getId())->getData($this->codes['text']))->toBe('KEEP');
});

it('refuses a new page without a required field, and uses the default value', function (): void {
    $attribute = $this->attributes[] = pageAttributeTestAttribute([
        'attribute_code' => $this->codes['text'],
        'frontend_input' => 'text',
        'is_required' => 1,
    ]);

    expect(fn(): Mage_Cms_Model_Page => pageAttributeTestPage([])->save())->toThrow(Mage_Core_Exception_Input::class);

    $attribute->setDefaultValue('DEFAULT')->save();
    Mage::getSingleton('eav/config')->clear();
    $page = $this->pages[] = pageAttributeTestPage([]);
    $page->save();

    expect(Mage::getModel('cms/page')->load($page->getId())->getData($this->codes['text']))->toBe('DEFAULT');
});

it('refuses the value of a unique field that another page uses', function (): void {
    $this->attributes[] = pageAttributeTestAttribute([
        'attribute_code' => $this->codes['text'],
        'frontend_input' => 'text',
        'is_unique' => 1,
    ]);
    $first = $this->pages[] = pageAttributeTestPage([$this->codes['text'] => 'ONLY-ONE']);
    $first->save();
    $first->setTitle('Pest Page Attribute Again')->save();

    expect(fn(): Mage_Cms_Model_Page => pageAttributeTestPage([$this->codes['text'] => 'ONLY-ONE'])->save())
        ->toThrow(Mage_Core_Exception_Input::class);
});

it('shows the first group on the Page Information tab and each later group as a tab of its own', function (): void {
    $setId = (int) Mage::getSingleton('eav/config')->getEntityType(Mage_Cms_Model_Page::ENTITY)->getDefaultAttributeSetId();
    $group = Mage::getModel('eav/entity_attribute_group')
        ->setAttributeSetId($setId)
        ->setAttributeGroupName('Pest Campaign ' . substr(uniqid(), -6))
        ->setSortOrder(900);
    $group->save();
    $this->attributes[] = $group;
    $this->attributes[] = pageAttributeTestAttribute(['attribute_code' => $this->codes['text'], 'frontend_input' => 'text']);
    $this->attributes[] = pageAttributeTestAttribute([
        'attribute_code' => $this->codes['date'],
        'frontend_input' => 'date',
        'attribute_set_id' => $setId,
        'attribute_group_id' => (int) $group->getId(),
    ]);

    Mage::register('cms_page', Mage::getModel('cms/page'), true);
    $design = Mage::getDesign();
    [$area, $package, $theme] = [$design->getArea(), $design->getPackageName(), $design->getTheme('template')];
    $design->setArea('adminhtml')->setPackageName('default')->setTheme('default');
    try {
        $layout = Mage::app()->getLayout();
        $main = $layout->createBlock('adminhtml/cms_page_edit_tab_main')->toHtml();
        $tabs = $layout->createBlock('adminhtml/cms_page_edit_tabs');
        $tabs->toHtml();
        $tab = $tabs->getTab('attribute_group_' . $group->getId());

        expect($main)->toContain('page_' . $this->codes['text'])
            ->and($main)->not->toContain('page_' . $this->codes['date'])
            ->and($tab)->toBeInstanceOf(Mage_Adminhtml_Block_Cms_Page_Edit_Tab_Attributes::class)
            ->and($tab->getTabLabel())->toBe($group->getAttributeGroupName())
            ->and($tab->toHtml())->toContain('page_' . $this->codes['date']);
    } finally {
        $design->setArea($area)->setPackageName($package)->setTheme($theme);
        Mage::unregister('cms_page');
    }
});

it('gives a page only the attributes of the set, in the order of the set', function (): void {
    $first = $this->attributes[] = pageAttributeTestAttribute(['attribute_code' => $this->codes['text'], 'frontend_input' => 'text']);
    $second = $this->attributes[] = pageAttributeTestAttribute(['attribute_code' => $this->codes['date'], 'frontend_input' => 'date']);
    $resource = Mage::getSingleton('core/resource');
    $table = $resource->getTableName('eav/entity_attribute');
    $this->connection->update($table, ['sort_order' => 1], ['attribute_id = ?' => (int) $second->getId()]);
    $this->connection->update($table, ['sort_order' => 2], ['attribute_id = ?' => (int) $first->getId()]);

    $codes = array_keys(Mage::getResourceSingleton('cms/page')->getCustomAttributes());
    expect(array_values(array_intersect($codes, [$this->codes['text'], $this->codes['date']])))
        ->toBe([$this->codes['date'], $this->codes['text']]);

    $this->connection->delete($table, ['attribute_id = ?' => (int) $first->getId()]);

    expect(Mage::getResourceSingleton('cms/page')->getCustomAttributes())->not->toHaveKey($this->codes['text'])
        ->and(Mage::getModel('cms/page')->getAttributeSetId())
        ->toBe((int) Mage::getSingleton('eav/config')->getEntityType(Mage_Cms_Model_Page::ENTITY)->getDefaultAttributeSetId());
});

it('stores the frontend properties of a field', function (): void {
    $attribute = $this->attributes[] = pageAttributeTestAttribute([
        'attribute_code' => $this->codes['text'],
        'frontend_input' => 'text',
        'is_visible_on_front' => 1,
        'is_html_allowed_on_front' => 1,
    ]);

    $loaded = Mage::getSingleton('eav/config')->getAttribute(Mage_Cms_Model_Page::ENTITY, $this->codes['text']);
    expect((int) $loaded->getData('is_visible_on_front'))->toBe(1)
        ->and((int) $loaded->getData('is_html_allowed_on_front'))->toBe(1)
        ->and($attribute->getAdminPageSettings()->mainTab)->toBe('adminhtml/cms_attribute_edit_tab_main')
        ->and($attribute->getAttributeSummary())->toBeNull();
});

it('shows the visible fields of a page below its content', function (): void {
    $this->attributes[] = pageAttributeTestAttribute([
        'attribute_code' => $this->codes['text'],
        'frontend_label' => 'Pest Campaign',
        'frontend_input' => 'text',
        'is_visible_on_front' => 1,
    ]);
    $this->attributes[] = pageAttributeTestAttribute([
        'attribute_code' => $this->codes['date'],
        'frontend_label' => 'Pest Hidden',
        'frontend_input' => 'text',
    ]);
    $this->codes['notes'] = 'pest_notes_' . substr(uniqid(), -6);
    $this->attributes[] = pageAttributeTestAttribute([
        'attribute_code' => $this->codes['notes'],
        'frontend_label' => 'Pest Notes',
        'frontend_input' => 'textarea',
        'is_visible_on_front' => 1,
        'is_html_allowed_on_front' => 1,
    ]);
    $page = $this->pages[] = pageAttributeTestPage([
        $this->codes['text'] => 'SPRING<26>',
        $this->codes['date'] => 'SECRET',
        $this->codes['notes'] => '<strong>Bold</strong><script>alert(1)</script>',
    ]);
    $page->save();

    $html = Mage::app()->getLayout()->createBlock('cms/page_attributes')
        ->setEntity(Mage::getModel('cms/page')->load($page->getId()))
        ->toHtml();

    expect($html)->toContain('Pest Campaign')
        ->and($html)->toContain('SPRING&lt;26&gt;')
        ->and($html)->toContain('<strong>Bold</strong>')
        ->and($html)->not->toContain('<script>')
        ->and($html)->not->toContain('Pest Hidden')
        ->and($html)->not->toContain('SECRET');
});

it('shows the visible attributes of the page that the request shows', function (): void {
    $this->codes['text'] = 'pest_single_' . substr(uniqid(), -6);
    $this->attributes[] = pageAttributeTestAttribute([
        'attribute_code' => $this->codes['text'],
        'frontend_label' => 'Pest Singleton',
        'frontend_input' => 'text',
        'is_visible_on_front' => 1,
    ]);
    $page = $this->pages[] = pageAttributeTestPage([$this->codes['text'] => 'FROM-SINGLETON']);
    $page->save();

    try {
        Mage::getSingleton('cms/page')->load($page->getId());
        $html = Mage::app()->getLayout()->createBlock('cms/page_attributes')->toHtml();

        expect($html)->toContain('Pest Singleton')
            ->and($html)->toContain('FROM-SINGLETON');
    } finally {
        Mage::unregister('_singleton/cms/page');
    }
});

it('places the fields block in the content of every CMS page', function (): void {
    $layout = file_get_contents(Mage::getBaseDir('design') . '/frontend/base/default/layout/cms.xml');

    expect($layout)->toContain('<block type="cms/page_attributes" name="cms.page.attributes" after="cms_page"/>');
});
