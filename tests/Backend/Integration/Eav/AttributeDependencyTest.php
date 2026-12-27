<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * An attribute can have a condition that shows it in a form only when other fields have some values (#1729). A
 * hidden field is not required, and an address does not print it. The condition never changes a stored value.
 */

function dependencyService(): Mage_Eav_Service_Attribute
{
    /** @var Mage_Eav_Service_Attribute */
    return Mage::getService('eav/attribute');
}

/**
 * @param array<string, mixed> $data
 */
function dependencyAttribute(string $entityType, array $data, ?array $dependsOn = null): Mage_Eav_Model_Entity_Attribute
{
    $attribute = dependencyService()->newAttribute($entityType)->addData($data + [
        'frontend_input' => 'text',
        'frontend_label' => ['Pest Dependency'],
    ]);
    if ($dependsOn !== null) {
        $attribute->setDependsOn($dependsOn);
    }
    dependencyService()->save($attribute);
    Mage::getSingleton('eav/config')->clear();
    return $attribute;
}

function dependencyItaly(): array
{
    return [['operator' => 'AND', 'condition' => ['country_id' => ['IT']]]];
}

beforeEach(function (): void {
    $this->code = 'pest_dep_' . substr(uniqid(), -6);
    $this->created = [];
    $this->customer = null;
});

afterEach(function (): void {
    $this->customer?->delete();
    foreach (array_reverse($this->created) as $attribute) {
        Mage::getModel('eav/entity_attribute')->load($attribute->getId())->delete();
    }
    $resource = Mage::getSingleton('core/resource');
    $connection = $resource->getConnection('core_write');
    foreach (['sales/quote_address', 'sales/order_address', 'cms/page'] as $table) {
        $table = $resource->getTableName($table);
        foreach ($this->created as $attribute) {
            if ($connection->tableColumnExists($table, (string) $attribute->getAttributeCode())) {
                $connection->dropColumn($table, (string) $attribute->getAttributeCode());
            }
        }
        $connection->resetDdlCache($table);
    }
    Mage::getSingleton('eav/config')->clear();
    Mage::unregister('_helper/customer/address');
});

it('stores the condition and reads the source field with its options', function (): void {
    $this->created[] = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code,
        'used_in_forms' => ['customer_address_edit'],
    ], dependencyItaly());

    $loaded = dependencyService()->getByCode($this->code, 'customer_address');
    $sources = $loaded->getDependencySources();

    expect($loaded->getDependsOn())->toBe(dependencyItaly())
        ->and($sources)->toHaveKey('country_id')
        ->and(array_column($sources['country_id']['options'], 'value'))->toContain('IT')
        ->and($sources)->not->toHaveKey($this->code);
});

it('refuses a condition that a form cannot apply', function (array $condition, string $message): void {
    $attribute = dependencyService()->newAttribute('customer_address')->addData([
        'attribute_code' => $this->code,
        'frontend_input' => 'text',
        'frontend_label' => ['Pest Dependency'],
    ])->setDependsOn($condition);

    expect(fn(): Mage_Eav_Model_Entity_Attribute => dependencyService()->save($attribute))->toThrow(Mage_Core_Exception_Input::class, $message);
})->with([
    'unknown field' => [['pest_missing' => ['1']], 'which this form does not have'],
    'unknown value' => [['country_id' => ['XX']], 'has no option with the value XX'],
    'bad operator' => [[['operator' => 'NAND', 'condition' => ['country_id' => ['IT']]]], 'Invalid operator'],
]);

it('refuses a condition that reads the attribute itself', function (): void {
    $this->created[] = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code,
        'frontend_input' => 'select',
        'option' => ['value' => ['opt_a' => ['A']]],
    ]);
    $attribute = dependencyService()->getByCode($this->code, 'customer_address');
    $optionId = array_key_first(dependencyService()->getOptions($attribute));
    $attribute->setDependsOn([$this->code => [(string) $optionId]]);

    expect(fn(): Mage_Eav_Model_Entity_Attribute => dependencyService()->save($attribute))->toThrow(Mage_Core_Exception_Input::class, 'cannot read the attribute itself');
});

it('refuses a chain: a condition that reads a field with a condition, and a condition on a field that a condition reads', function (): void {
    $this->created[] = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code,
        'frontend_input' => 'select',
        'option' => ['value' => ['opt_a' => ['A']]],
    ], dependencyItaly());
    $source = dependencyService()->getByCode($this->code, 'customer_address');
    $optionId = (string) array_key_first(dependencyService()->getOptions($source));

    $reader = dependencyService()->newAttribute('customer_address')->addData([
        'attribute_code' => $this->code . '_r',
        'frontend_input' => 'text',
        'frontend_label' => ['Pest Reader'],
    ])->setDependsOn([$this->code => [$optionId]]);
    expect(fn(): Mage_Eav_Model_Entity_Attribute => dependencyService()->save($reader))->toThrow(Mage_Core_Exception_Input::class, 'has a condition of its own');

    $source->setDependsOn(null);
    dependencyService()->save($source);
    Mage::getSingleton('eav/config')->clear();
    $this->created[] = dependencyService()->save($reader->setDependsOn([$this->code => [$optionId]]));

    $source = dependencyService()->getByCode($this->code, 'customer_address')->setDependsOn(dependencyItaly());
    expect(fn(): Mage_Eav_Model_Entity_Attribute => dependencyService()->save($source))->toThrow(Mage_Core_Exception_Input::class, 'reads it');
});

it('refuses to delete an attribute that the condition of another attribute reads', function (): void {
    $this->created[] = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code,
        'frontend_input' => 'boolean',
    ]);
    $this->created[] = dependencyAttribute('customer_address', ['attribute_code' => $this->code . '_r'], [$this->code => ['1']]);

    $source = dependencyService()->getByCode($this->code, 'customer_address');
    expect(fn() => dependencyService()->delete($source))->toThrow(Mage_Core_Exception_Conflict::class, $this->code . '_r');
});

it('does not require a hidden field in the address form, and keeps its value', function (): void {
    $this->created[] = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code,
        'is_required' => 1,
        'used_in_forms' => ['customer_address_edit'],
    ], dependencyItaly());
    $message = '"Pest Dependency" is a required value.';

    $address = Mage::getModel('customer/address')->setData($this->code, 'old');
    /** @var Mage_Customer_Model_Form $form */
    $form = Mage::getModel('customer/form')->setFormCode('customer_address_edit')->setEntity($address);

    $usErrors = $form->validateData(['country_id' => 'US', $this->code => '']);
    $itErrors = $form->validateData(['country_id' => 'IT', $this->code => '']);
    // The browser does not send a field that the form hides
    $form->compactData(['country_id' => 'US']);

    expect(is_array($usErrors) ? $usErrors : [])->not->toContain($message)
        ->and($itErrors)->toContain($message)
        ->and($address->getData($this->code))->toBe('old');
});

it('keeps the value of a hidden field when an address is saved, and does not print it', function (): void {
    $this->created[] = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code,
        'is_visible' => 1,
        'used_in_forms' => ['customer_address_edit'],
    ], dependencyItaly());
    Mage::unregister('_helper/customer/address');

    $this->customer = Mage::getModel('customer/customer')->setWebsiteId(1)->addData([
        'email' => $this->code . '@example.com',
        'firstname' => 'Pest',
        'lastname' => 'Dependency',
    ])->save();
    $address = Mage::getModel('customer/address')->addData([
        'parent_id' => $this->customer->getId(),
        'firstname' => 'Pest',
        'lastname' => 'Dependency',
        'street' => 'Via Roma 1',
        'city' => 'Roma',
        'postcode' => '00100',
        'telephone' => '555',
        'country_id' => 'IT',
        $this->code => 'IT123',
    ])->save();
    $italian = Mage::getModel('customer/address')->load($address->getId());

    Mage::getModel('customer/address')->load($address->getId())->setCountryId('US')->setRegionId(12)->save();
    $american = Mage::getModel('customer/address')->load($address->getId());

    expect($italian->getData($this->code))->toBe('IT123')
        ->and($italian->format('text'))->toContain('IT123')
        ->and($american->getData($this->code))->toBe('IT123')
        ->and($american->format('text'))->not->toContain('IT123');
});

it('gives its default value to a hidden field of a new address', function (): void {
    $this->created[] = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code,
        'default_value' => 'DEFAULT',
        'used_in_forms' => ['customer_address_edit'],
    ], dependencyItaly());
    $this->customer = Mage::getModel('customer/customer')->setWebsiteId(1)->addData([
        'email' => $this->code . '@example.com',
        'firstname' => 'Pest',
        'lastname' => 'Dependency',
    ])->save();

    $address = Mage::getModel('customer/address')->addData([
        'parent_id' => $this->customer->getId(),
        'firstname' => 'Pest',
        'lastname' => 'Dependency',
        'street' => '1 Main St',
        'city' => 'Los Angeles',
        'region_id' => 12,
        'postcode' => '90001',
        'telephone' => '555',
        'country_id' => 'US',
    ])->save();

    expect(Mage::getModel('customer/address')->load($address->getId())->getData($this->code))->toBe('DEFAULT');
});

it('does not require a field that a condition can hide in the admin order address forms', function (): void {
    $this->created[] = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code,
        'is_required' => 1,
        'used_in_forms' => ['adminhtml_customer_address'],
    ], dependencyItaly());
    $this->created[] = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code . '_a',
        'is_required' => 1,
        'used_in_forms' => ['adminhtml_customer_address'],
    ]);
    $block = new class extends Mage_Adminhtml_Block_Sales_Order_Create_Form_Abstract {
        #[\Override]
        protected function _prepareForm(): static
        {
            return $this;
        }

        public function addAttributes(array $attributes, \Maho\Data\Form $form): void
        {
            $this->_addAttributesToForm($attributes, $form);
        }
    };
    $block->setLayout(Mage::app()->getLayout());
    $form = new \Maho\Data\Form();

    $block->addAttributes([
        dependencyService()->getByCode($this->code, 'customer_address'),
        dependencyService()->getByCode($this->code . '_a', 'customer_address'),
    ], $form);

    expect($form->getElement($this->code)->getRequired())->toBeFalse()
        ->and((string) $form->getElement($this->code)->getClass())->not->toContain('required-entry')
        ->and($form->getElement($this->code . '_a')->getRequired())->toBeTrue();
});

it('takes a field that the record does not hold as empty, as the forms do', function (): void {
    $this->created[] = $attribute = dependencyAttribute('customer_address', ['attribute_code' => $this->code], dependencyItaly());

    // A loaded EAV address holds no key for an empty attribute, and its form shows no value there
    expect(Mage::helper('eav')->isHidden(new \Maho\DataObject([$this->code => 'kept']), $attribute))->toBeTrue()
        ->and(Mage::helper('eav')->isHidden(new \Maho\DataObject(['country_id' => 'US']), $attribute))->toBeTrue()
        ->and(Mage::helper('eav')->isHidden(new \Maho\DataObject(['country_id' => 'IT']), $attribute))->toBeFalse();
});

it('does not require a hidden field in the API values, and keeps the value that the request sends', function (): void {
    $this->created[] = dependencyAttribute('cms_page', [
        'attribute_code' => $this->code,
        'is_required' => 1,
    ], [['operator' => 'AND', 'condition' => ['is_active' => ['1']]]]);
    $attributes = [$this->code => dependencyService()->getByCode($this->code, 'cms_page')];

    $disabled = new \Maho\DataObject(['is_active' => 0]);
    \Maho\ApiPlatform\Service\CustomAttributes::apply($disabled, [$this->code => 'sent'], $attributes, isNew: true);
    $enabled = new \Maho\DataObject(['is_active' => 1]);

    expect($disabled->getData($this->code))->toBe('sent')
        ->and(fn() => \Maho\ApiPlatform\Service\CustomAttributes::apply($enabled, [], $attributes, isNew: true))
        ->toThrow(Mage_Core_Exception_Input::class, 'required');
});

it('does not require a hidden field on a CMS page save, and keeps its value', function (): void {
    $this->created[] = dependencyAttribute('cms_page', [
        'attribute_code' => $this->code,
        'is_required' => 1,
    ], [['operator' => 'AND', 'condition' => ['is_active' => ['1']]]]);
    /** @var Mage_Cms_Model_Resource_Page $resource */
    $resource = Mage::getResourceSingleton('cms/page');

    $disabled = Mage::getModel('cms/page')->setData(['is_active' => 0, $this->code => 'old']);
    $resource->prepareCustomAttributes($disabled);
    $enabled = Mage::getModel('cms/page')->setData(['is_active' => 1]);

    expect($disabled->getData($this->code))->toBe('old')
        ->and(fn() => $resource->prepareCustomAttributes($enabled))->toThrow(Mage_Core_Exception_Input::class, 'required');
});

it('does not hide a field when the field that the condition reads is false, the value of a store view that uses the default', function (): void {
    $this->created[] = $attribute = dependencyAttribute('customer_address', ['attribute_code' => $this->code], dependencyItaly());

    expect(Mage::helper('eav')->isHidden(new \Maho\DataObject(['country_id' => false]), $attribute))->toBeFalse();
});

it('offers the Yes and No options of a Yes/No field that stores no source model', function (): void {
    $this->created[] = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code,
        'frontend_input' => 'boolean',
    ]);
    $reader = dependencyService()->newAttribute('customer_address')->setAttributeCode($this->code . '_r');

    expect(array_column($reader->getDependencySources()[$this->code]['options'] ?? [], 'value'))->toEqualCanonicalizing(['0', '1']);
});

it('reads the website of the store for a new customer, as the save gives it', function (): void {
    $this->created[] = $attribute = dependencyAttribute('customer', ['attribute_code' => $this->code], [
        'website_id' => [(string) Mage::app()->getStore()->getWebsiteId()],
    ]);

    expect(dependencyService()->getByCode($this->code, 'customer')->isDependencyMet([]))->toBeTrue();
});

it('applies the defaults and the status of a new CMS page before it checks a condition', function (): void {
    $this->created[] = $source = dependencyAttribute('cms_page', [
        'attribute_code' => $this->code,
        'frontend_input' => 'boolean',
        'default_value' => '0',
    ]);
    $this->created[] = dependencyAttribute('cms_page', [
        'attribute_code' => $this->code . '_r',
        'is_required' => 1,
    ], [['operator' => 'AND', 'condition' => [$this->code => ['1']]]]);
    $this->created[] = dependencyAttribute('cms_page', [
        'attribute_code' => $this->code . '_s',
        'is_required' => 1,
    ], [['operator' => 'AND', 'condition' => ['is_active' => ['1']]]]);
    /** @var Mage_Cms_Model_Resource_Page $resource */
    $resource = Mage::getResourceSingleton('cms/page');

    $page = Mage::getModel('cms/page')->setData('is_active', false);
    $resource->prepareCustomAttributes($page);

    expect($page->getData($this->code))->toBe('0')
        ->and($page->getData('is_active'))->toBe(0)
        ->and($page->getData($this->code . '_r'))->toBeNull()
        ->and($page->getData($this->code . '_s'))->toBeNull();
});

it('refuses a condition that is not valid JSON', function (): void {
    $attribute = dependencyService()->newAttribute('customer_address')->addData([
        'attribute_code' => $this->code,
        'frontend_input' => 'text',
        'frontend_label' => ['Pest Dependency'],
        'depends_on' => '{bad',
    ]);

    expect(fn(): Mage_Eav_Model_Entity_Attribute => dependencyService()->save($attribute))->toThrow(Mage_Core_Exception_Input::class, 'The condition is not valid JSON.');
});

it('lets the condition of a blog attribute read the status', function (string $entityType): void {
    $condition = [['operator' => 'AND', 'condition' => ['is_active' => ['1']]]];
    $this->created[] = dependencyAttribute($entityType, ['attribute_code' => $this->code], $condition);

    expect(dependencyService()->getByCode($this->code, $entityType)->getDependsOn())->toBe($condition);
})->with([Maho_Blog_Model_Post::ENTITY, Maho_Blog_Model_Category::ENTITY]);

it('does not require a hidden field when the cart checks an address, and keeps the value of another one', function (): void {
    $this->created[] = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code,
        'used_in_forms' => ['customer_address_edit'],
    ], dependencyItaly());
    $this->created[] = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code . '_r',
        'is_required' => 1,
        'used_in_forms' => ['customer_address_edit'],
    ], dependencyItaly());
    $address = Mage::getModel('sales/quote_address')->setData([
        'firstname' => 'Pest',
        'lastname' => 'Dependency',
        'street' => '1 Main St',
        'city' => 'Los Angeles',
        'region_id' => 12,
        'postcode' => '90001',
        'telephone' => '555',
        'country_id' => 'US',
        $this->code => 'X',
    ]);

    Mage::getService('checkout/cart')->validateAddress($address);

    expect($address->getData($this->code))->toBe('X')
        ->and($address->getData($this->code . '_r'))->toBeNull();
});

it('does not require a hidden category field, and keeps its value', function (): void {
    $setId = (int) Mage::getSingleton('eav/config')->getEntityType(Mage_Catalog_Model_Category::ENTITY)->getDefaultAttributeSetId();
    $inSet = [
        'attribute_set_id' => $setId,
        'attribute_group_id' => (int) Mage::getModel('eav/entity_attribute_set')->load($setId)->getDefaultGroupId(),
    ];
    $this->created[] = dependencyAttribute('catalog_category', ['attribute_code' => $this->code, 'frontend_input' => 'boolean'] + $inSet);
    $this->created[] = dependencyAttribute(
        'catalog_category',
        ['attribute_code' => $this->code . '_r', 'is_required' => 1] + $inSet,
        [['operator' => 'AND', 'condition' => [$this->code => ['1']]]],
    );
    /** @var Mage_Catalog_Service_Category $service */
    $service = Mage::getService('catalog/category');
    $parentId = (int) Mage::app()->getDefaultStoreView()->getRootCategoryId();
    $newCategory = fn(string $isBrand) => $service->newCategory($parentId)
        ->setName('Pest Dependency ' . uniqid())->setIsActive(1)->setIncludeInMenu(1)
        ->setAvailableSortBy(['position'])->setDefaultSortBy('position')->setData($this->code, $isBrand);
    $hidden = $newCategory('0');
    $hiddenWithValue = $newCategory('0')->setData($this->code . '_r', 'kept');
    $shown = $newCategory('1');

    try {
        $legacyCheck = $hidden->validate();
        $service->save($hidden);
        $saved = $service->save($hiddenWithValue);
        expect($legacyCheck)->toBeTrue()
            ->and(Mage::getModel('catalog/category')->load($saved->getId())->getData($this->code . '_r'))->toBe('kept')
            ->and(fn() => $service->save($shown))->toThrow(Mage_Core_Exception_Input::class, 'required');
    } finally {
        Mage::register('isSecureArea', true, true);
        foreach ([$hidden, $hiddenWithValue, $shown] as $category) {
            if ($category->getId()) {
                Mage::getModel('catalog/category')->load($category->getId())->delete();
            }
        }
        Mage::unregister('isSecureArea');
    }
});

it('gives the storefront form the website of the store for a new customer', function (): void {
    $websiteId = (string) Mage::app()->getStore()->getWebsiteId();
    $this->created[] = dependencyAttribute('customer', [
        'attribute_code' => $this->code,
        'used_in_forms' => ['customer_account_create'],
    ], ['website_id' => [$websiteId]]);
    $block = new Mage_Customer_Block_Form_Attributes();
    $block->setCustomerForm('customer_account_create', Mage::getModel('customer/customer'));

    $json = Mage::helper('core')->jsonDecode($block->getDependenceJson());

    expect($json['depends'])->toHaveKey($this->code)
        ->and($json['values']['website_id'] ?? null)->toBe([$websiteId]);
});

it('keeps a field that the admin form disabled out of the reach of a condition', function (): void {
    $this->created[] = dependencyAttribute('customer', ['attribute_code' => $this->code], [
        'website_id' => [(string) Mage::app()->getStore()->getWebsiteId()],
    ]);
    $attribute = dependencyService()->getByCode($this->code, 'customer');
    $form = new \Maho\Data\Form();
    $fieldset = $form->addFieldset('pest', ['legend' => 'Pest']);
    $disabled = $fieldset->addField($this->code, 'text', ['name' => $this->code, 'disabled' => true])->setEntityAttribute($attribute);
    $block = new class extends Mage_Adminhtml_Block_Widget_Form {};
    $block->setLayout(Mage::app()->getLayout())->setForm($form);

    expect($block->toHtml())->toContain('"keep_disabled":["' . $disabled->getHtmlId() . '"]');
});

it('gives the storefront form the condition of a standard field that the template shows itself', function (): void {
    $company = dependencyService()->getByCode('company', 'customer_address');
    dependencyService()->save($company->setDependsOn(dependencyItaly()));
    Mage::getSingleton('eav/config')->clear();

    try {
        $block = new Mage_Customer_Block_Form_Attributes();
        $block->setCustomerForm('customer_address_edit', Mage::getModel('customer/address'));
        $json = Mage::helper('core')->jsonDecode((string) $block->getDependenceJson());

        expect($json['depends']['company'] ?? null)->toBe(dependencyItaly());
    } finally {
        $company = dependencyService()->getByCode('company', 'customer_address');
        dependencyService()->save($company->setDependsOn(null));
    }
});

it('does not require a standard customer field that its condition hides', function (): void {
    $taxvat = dependencyService()->getByCode('taxvat', 'customer');
    $wasRequired = (bool) $taxvat->getIsRequired();
    dependencyService()->save($taxvat->setIsRequired(true)->setDependsOn(['gender' => ['1']]));
    Mage::getSingleton('eav/config')->clear();
    $message = 'The TAX/VAT number is required.';
    $customer = fn(int $gender) => Mage::getModel('customer/customer')->setData([
        'firstname' => 'Pest',
        'lastname' => 'Dependency',
        'email' => $this->code . '@example.com',
        'gender' => $gender,
        'password' => 'Password123',
        'password_confirmation' => 'Password123',
    ]);

    try {
        $hidden = $customer(2)->validate();
        $shown = $customer(1)->validate();

        expect(is_array($hidden) ? $hidden : [])->not->toContain($message)
            ->and($shown)->toContain($message);
    } finally {
        $taxvat = dependencyService()->getByCode('taxvat', 'customer');
        dependencyService()->save($taxvat->setIsRequired($wasRequired)->setDependsOn(null));
    }
});

it('refuses a condition on a standard field that the address always requires', function (): void {
    $telephone = dependencyService()->getByCode('telephone', 'customer_address');
    $required = dependencyService()->getByCode('telephone', 'customer_address');

    try {
        expect(fn(): Mage_Eav_Model_Entity_Attribute => dependencyService()->save($telephone->setDependsOn(dependencyItaly())))
            ->toThrow(Mage_Core_Exception_Input::class, 'The store always requires this field')
            ->and(fn(): Mage_Eav_Model_Entity_Attribute => dependencyService()->save($required->setRequiredWhen(dependencyItaly())))
            ->toThrow(Mage_Core_Exception_Input::class, 'The store always requires this field');
    } finally {
        // A failed check must not leave a condition on a field that every address test fills in
        $resource = Mage::getSingleton('core/resource');
        $resource->getConnection('core_write')->update(
            $resource->getTableName('eav/attribute'),
            ['depends_on' => null, 'required_when' => null],
            ['attribute_id = ?' => (int) $telephone->getId()],
        );
        Mage::getSingleton('eav/config')->clear();
    }
});

it('reads a text field with Any Value, and offers Any Value in the editor', function (): void {
    $this->created[] = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code,
        'is_visible' => 1,
        'used_in_forms' => ['customer_address_edit'],
    ]);
    $this->created[] = $attribute = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code . '_r',
        'used_in_forms' => ['customer_address_edit'],
    ], [$this->code => [\Maho\Data\Form\Condition::ANY_VALUE]]);
    $editor = Mage::app()->getLayout()->createBlock('eav/adminhtml_attribute_edit_dependence')
        ->setData('attribute', dependencyService()->newAttribute('customer_address')->setAttributeCode($this->code . '_s'));

    expect(Mage::helper('eav')->isHidden(new \Maho\DataObject([$this->code => '']), $attribute))->toBeTrue()
        ->and(Mage::helper('eav')->isHidden(new \Maho\DataObject([$this->code => 'Maho Srl']), $attribute))->toBeFalse()
        ->and($editor->getSources()[$this->code]['options'] ?? [])->toBe([['value' => '__any__', 'label' => 'Any Value']])
        ->and(array_column($editor->getSources()['country_id']['options'] ?? [], 'value'))->toContain('__any__', 'IT');
});

it('refuses a fixed value on a text field, which has no options', function (): void {
    $this->created[] = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code,
        'is_visible' => 1,
        'used_in_forms' => ['customer_address_edit'],
    ]);

    expect(fn(): Mage_Eav_Model_Entity_Attribute => dependencyAttribute('customer_address', ['attribute_code' => $this->code . '_r'], [$this->code => ['Maho']]))
        ->toThrow(Mage_Core_Exception_Input::class, 'has no option with the value Maho');
});

it('gives no image of a field that its condition hides', function (): void {
    $setId = (int) Mage::getSingleton('eav/config')->getEntityType(Mage_Catalog_Model_Category::ENTITY)->getDefaultAttributeSetId();
    $inSet = [
        'attribute_set_id' => $setId,
        'attribute_group_id' => (int) Mage::getModel('eav/entity_attribute_set')->load($setId)->getDefaultGroupId(),
    ];
    $this->created[] = dependencyAttribute('catalog_category', ['attribute_code' => $this->code, 'frontend_input' => 'boolean'] + $inSet);
    $this->created[] = dependencyAttribute(
        'catalog_category',
        ['attribute_code' => $this->code . '_logo', 'frontend_input' => 'image'] + $inSet,
        [$this->code => ['1']],
    );
    $category = fn(string $isBrand) => Mage::getModel('catalog/category')->setData([
        $this->code => $isBrand,
        $this->code . '_logo' => 'brand/logo.png',
    ]);

    expect(Mage::helper('eav')->getImageSet($category('0'), $this->code . '_logo'))->toBeNull()
        ->and(Mage::helper('eav')->getImageSet($category('1'), $this->code . '_logo'))->toBeInstanceOf(Mage_Core_Model_Image_Set::class)
        ->and(Mage::helper('eav')->getImageSet($category('1'), $this->code))->toBeNull();
});

it('requires PEC only while SdI is empty, for an Italian company, and lets the required condition read a field with a condition', function (): void {
    $this->created[] = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code . '_sdi',
        'is_visible' => 1,
        'used_in_forms' => ['customer_address_edit'],
    ], dependencyItaly());
    $this->created[] = $pec = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code . '_pec',
        'is_visible' => 1,
        'used_in_forms' => ['customer_address_edit'],
    ], dependencyItaly());
    $pec->setRequiredWhen([['operator' => 'NOT', 'condition' => [$this->code . '_sdi' => [\Maho\Data\Form\Condition::ANY_VALUE]]]]);
    dependencyService()->save($pec);
    Mage::getSingleton('eav/config')->clear();
    $pec = dependencyService()->getByCode($this->code . '_pec', 'customer_address');
    $helper = Mage::helper('eav');
    $message = '"Pest Dependency" is a required value.';
    /** @var Mage_Customer_Model_Form $form */
    $form = Mage::getModel('customer/form')->setFormCode('customer_address_edit')->setEntity(Mage::getModel('customer/address'));
    $errors = fn(array $data): array => is_array($result = $form->validateData($data)) ? $result : [];

    expect($helper->isRequired(new \Maho\DataObject(['country_id' => 'IT', $this->code . '_sdi' => '']), $pec))->toBeTrue()
        ->and($helper->isRequired(new \Maho\DataObject(['country_id' => 'IT', $this->code . '_sdi' => 'ABC1234']), $pec))->toBeFalse()
        ->and($helper->isRequired(new \Maho\DataObject(['country_id' => 'US', $this->code . '_sdi' => '']), $pec))->toBeFalse()
        ->and($errors(['country_id' => 'IT', $this->code . '_sdi' => '', $this->code . '_pec' => '']))->toContain($message)
        ->and($errors(['country_id' => 'IT', $this->code . '_sdi' => 'ABC1234', $this->code . '_pec' => '']))->not->toContain($message)
        ->and($errors(['country_id' => 'US', $this->code . '_sdi' => '', $this->code . '_pec' => '']))->not->toContain($message);

    // Each of the two reads the other, so the customer fills in one of them
    $sdi = dependencyService()->getByCode($this->code . '_sdi', 'customer_address')
        ->setRequiredWhen([['operator' => 'NOT', 'condition' => [$this->code . '_pec' => [\Maho\Data\Form\Condition::ANY_VALUE]]]]);
    dependencyService()->save($sdi);
    expect($helper->isRequired(new \Maho\DataObject(['country_id' => 'IT', $this->code . '_pec' => '']), $sdi))->toBeTrue()
        ->and($helper->isRequired(new \Maho\DataObject(['country_id' => 'IT', $this->code . '_pec' => 'a@pec.it']), $sdi))->toBeFalse();
});

it('gives the storefront form and the API the condition that makes a field required', function (): void {
    $this->created[] = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code,
        'is_visible' => 1,
        'used_in_forms' => ['customer_address_edit'],
    ]);
    $this->created[] = $attribute = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code . '_r',
        'is_visible' => 1,
        'used_in_forms' => ['customer_address_edit'],
    ]);
    $condition = [$this->code => [\Maho\Data\Form\Condition::ANY_VALUE]];
    dependencyService()->save($attribute->setRequiredWhen($condition));
    Mage::getSingleton('eav/config')->clear();
    $attributes = [$this->code . '_r' => dependencyService()->getByCode($this->code . '_r', 'customer_address')];
    $block = new Mage_Customer_Block_Form_Attributes();
    $block->setCustomerForm('customer_address_edit', Mage::getModel('customer/address'));
    $json = Mage::helper('core')->jsonDecode((string) $block->getDependenceJson());

    expect($json['required'][$this->code . '_r'] ?? null)->toBe($condition)
        ->and(fn() => \Maho\ApiPlatform\Service\CustomAttributes::apply(new \Maho\DataObject([$this->code => 'set']), [], $attributes, isNew: true))
        ->toThrow(Mage_Core_Exception_Input::class, 'required');
    \Maho\ApiPlatform\Service\CustomAttributes::apply(new \Maho\DataObject([$this->code => '']), [], $attributes, isNew: true);
});

it('shows an address field for one customer group, read as customer.group_id', function (): void {
    $groups = Mage::getResourceModel('customer/group_collection')->setRealGroupsFilter()->getAllIds();
    [$wholesale, $other] = [(string) $groups[0], (string) $groups[1]];
    $this->created[] = $attribute = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code,
        'used_in_forms' => ['customer_address_edit'],
    ], ['customer.group_id' => [$wholesale]]);
    $sources = $attribute->getDependencySources();
    $address = fn(string $groupId) => Mage::getModel('customer/address')
        ->setCustomer(Mage::getModel('customer/customer')->setGroupId((int) $groupId));
    $guestAddress = Mage::getModel('sales/quote_address')
        ->setQuote(Mage::getModel('sales/quote')->setCustomerGroupId(Mage_Customer_Model_Group::NOT_LOGGED_IN_ID));

    expect(array_column($sources['customer.group_id']['options'] ?? [], 'value'))->toContain('0', $wholesale)
        ->and(Mage::helper('eav')->isHidden($address($wholesale), $attribute))->toBeFalse()
        ->and(Mage::helper('eav')->isHidden($address($other), $attribute))->toBeTrue()
        ->and(Mage::helper('eav')->isHidden($guestAddress, $attribute))->toBeTrue();
});

it('refuses to delete a customer field that an address condition reads, and lets that field have a condition of its own', function (): void {
    $this->created[] = $customerField = dependencyAttribute('customer', [
        'attribute_code' => $this->code,
        'frontend_input' => 'boolean',
        'used_in_forms' => ['customer_account_edit'],
    ]);
    $this->created[] = dependencyAttribute('customer_address', [
        'attribute_code' => $this->code . '_r',
        'used_in_forms' => ['customer_address_edit'],
    ], ['customer.' . $this->code => ['1']]);
    $customerField = dependencyService()->getByCode($this->code, 'customer');

    expect(fn() => dependencyService()->delete($customerField))->toThrow(Mage_Core_Exception_Conflict::class)
        ->and(fn(): Mage_Eav_Model_Entity_Attribute => dependencyService()->save($customerField->setDependsOn(['website_id' => [(string) Mage::app()->getStore()->getWebsiteId()]])))
        ->not->toThrow(Mage_Core_Exception_Input::class);
});
