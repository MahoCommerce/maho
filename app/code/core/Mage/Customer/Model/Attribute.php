<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

/**
 * Customer attribute model
 *
 * @package    Mage_Customer
 *
 * @method Mage_Customer_Model_Resource_Attribute _getResource()
 * @method Mage_Customer_Model_Resource_Attribute getResource()
 * @method Mage_Customer_Model_Resource_Attribute_Collection getCollection()
 */

class Mage_Customer_Model_Attribute extends Mage_Eav_Model_Attribute
{
    public const string MODULE_NAME = 'Mage_Customer';

    /** The input filters and the value formats that an admin can select. A date attribute uses its own. */
    public const array INPUT_FILTERS = ['striptags', 'escapehtml'];
    public const array VALUE_FORMATS = ['alphanumeric', 'alpha', 'numeric', 'email', 'url'];

    /**
     * Prefix of model events names
     */
    #[\Override]
    protected string $_eventPrefix = 'customer_entity_attribute';

    /**
     * Prefix of model events object
     */
    #[\Override]
    protected string $_eventObject = 'attribute';

    /**
     * Init resource model
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('customer/attribute');
    }

    /**
     * A new customer gets the website of the current store when it is saved, so a condition reads that website
     * before the save, as the forms of the storefront do.
     */
    #[\Override]
    protected function conditionValues(array $values): array
    {
        if (($values['website_id'] ?? null) === null && $this->getEntityType()->getEntityTypeCode() === 'customer') {
            $values['website_id'] = Mage::app()->getStore()->getWebsiteId();
        }
        return $values;
    }

    /**
     * The condition of an address attribute can also read the fields of the customer, with the prefix customer., such
     * as customer.group_id. Its group list has every group, also NOT LOGGED IN for a guest of the checkout.
     */
    #[\Override]
    public function getDependencySources(): array
    {
        $sources = parent::getDependencySources();
        if (!$this->getEntityTypeId() || $this->getEntityType()->getEntityTypeCode() !== 'customer_address') {
            return $sources;
        }
        $helper = Mage::helper('customer');
        $customerType = Mage::getSingleton('eav/config')->getEntityType('customer');
        $reader = Mage::getModel('customer/attribute')->setEntityTypeId((int) $customerType->getId());
        foreach ($reader->getDependencySources() as $code => $source) {
            if ($code === 'group_id') {
                $source['options'] = array_map(
                    fn(array $option): array => ['value' => (string) $option['value'], 'label' => (string) $option['label']],
                    Mage::getResourceModel('customer/group_collection')->toOptionArray(),
                );
            }
            $source['label'] = $helper->__('Customer: %s', $source['label']);
            $sources[Mage_Customer_Model_Address_Abstract::CUSTOMER_FIELD_PREFIX . $code] = $source;
        }
        return $sources;
    }

    /**
     * The condition of an address attribute reads a customer field with the prefix customer.
     */
    #[\Override]
    protected function getDependentScopes(string $code): array
    {
        $scopes = parent::getDependentScopes($code);
        if ($this->getEntityTypeId() && $this->getEntityType()->getEntityTypeCode() === 'customer') {
            $addressType = Mage::getSingleton('eav/config')->getEntityType('customer_address');
            $scopes[] = [(int) $addressType->getId(), Mage_Customer_Model_Address_Abstract::CUSTOMER_FIELD_PREFIX . $code];
        }
        return $scopes;
    }

    #[\Override]
    public function getAdminPageSettings(): ?Mage_Eav_Model_Entity_Attribute_AdminPageSettings
    {
        $helper = Mage::helper('customer');
        return match ($this->getEntityType()->getEntityTypeCode()) {
            'customer' => new Mage_Eav_Model_Entity_Attribute_AdminPageSettings(
                acl: 'system/attributes/customer',
                title: $helper->__('Customer Attributes'),
                setsTitle: $helper->__('Customer Attribute Sets'),
                mainTab: 'adminhtml/customer_attribute_edit_tab_main',
                addToDefaultSet: true,
            ),
            'customer_address' => new Mage_Eav_Model_Entity_Attribute_AdminPageSettings(
                acl: 'system/attributes/customer_address',
                title: $helper->__('Customer Address Attributes'),
                setsTitle: $helper->__('Customer Address Attribute Sets'),
                mainTab: 'adminhtml/customer_attribute_edit_tab_main',
                addToDefaultSet: true,
            ),
            default => null,
        };
    }

    #[\Override]
    public function getEditableFields(): array
    {
        $fields = [...parent::getEditableFields(), 'is_visible', 'used_in_forms', 'website_modes', 'sort_order', 'input_filter', 'validate_rules'];
        return $this->isAddressAttribute() ? [...$fields, 'multiline_count'] : $fields;
    }

    #[\Override]
    public function getDefaultSettings(): array
    {
        return $this->isAddressAttribute()
            ? ['used_in_forms' => ['adminhtml_customer_address'], 'multiline_count' => 2]
            : ['used_in_forms' => ['adminhtml_customer']];
    }

    private function isAddressAttribute(): bool
    {
        return $this->getEntityType()->getEntityTypeCode() === 'customer_address';
    }

    /**
     * Add the rules of the forms, the websites and the input rules. A value that the attribute already has stays
     * valid, because a module can set a form, a filter or a rule that the admin does not offer.
     */
    #[\Override]
    public function getValidationErrors(): Mage_Core_Exception_Input
    {
        $errors = parent::getValidationErrors();
        $helper = Mage::helper('customer');

        $forms = $this->getData('used_in_forms');
        if (is_array($forms)) {
            $known = array_keys($this->getFormCodes());
            $stored = $this->getId() ? $this->_getResource()->getUsedInForms($this) : [];
            if (array_diff($forms, $known, $stored) !== []) {
                $errors->addError('used_in_forms', $helper->__('The forms must be of this list: %s', implode(', ', $known)));
            }
        }

        $filter = $this->getData('input_filter');
        $filters = $this->getData('frontend_input') === 'date' ? [...self::INPUT_FILTERS, 'date'] : self::INPUT_FILTERS;
        if ($filter !== null && $filter !== '' && $this->isValueChanged('input_filter') && !in_array($filter, $filters, true)) {
            $errors->addError('input_filter', $helper->__('The input filter must be one of: %s', implode(', ', self::INPUT_FILTERS)));
        }

        $this->addValidateRuleErrors($errors);

        $websiteModes = $this->getData('website_modes');
        if (is_array($websiteModes)) {
            $websites = Mage::app()->getWebsites();
            $modes = array_keys(self::getWebsiteModeLabels());
            foreach ($websiteModes as $websiteId => $mode) {
                if (!isset($websites[$websiteId])) {
                    $errors->addError('website_modes', $helper->__('Website %s does not exist.', $websiteId));
                } elseif ($mode !== '' && !in_array($mode, $modes, true)) {
                    $errors->addError('website_modes', $helper->__('The mode of a website must be one of: %s', implode(', ', $modes)));
                }
            }
        }

        foreach (['sort_order' => 0, 'multiline_count' => 1] as $field => $minimum) {
            $value = $this->getData($field);
            $range = ['min_range' => $minimum, 'max_range' => self::SORT_ORDER_MAX];
            if ($value !== null && $value !== '' && $this->isValueChanged($field)
                && filter_var($value, FILTER_VALIDATE_INT, ['options' => $range]) === false
            ) {
                $errors->addError($field, $helper->__('The value of %s must be an integer from %d to %d.', $field, $minimum, self::SORT_ORDER_MAX));
            }
        }
        return $errors;
    }

    private function addValidateRuleErrors(Mage_Core_Exception_Input $errors): void
    {
        $helper = Mage::helper('customer');
        $rules = $this->getValidateRules();
        $stored = Mage::getModel('customer/attribute')->setData('validate_rules', $this->getOrigData('validate_rules'))->getValidateRules();
        foreach ($rules as $rule => $value) {
            if (array_key_exists($rule, $stored) && $stored[$rule] === $value) {
                continue;
            }
            if ($rule === 'min_text_length' || $rule === 'max_text_length') {
                if (filter_var($value, FILTER_VALIDATE_INT) === false || (int) $value < 1) {
                    $errors->addError('validate_rules', $helper->__('The value of %s must be an integer of %d or more.', $rule, 1));
                    return;
                }
            } elseif ($rule === 'input_validation') {
                if (!in_array($value, self::VALUE_FORMATS, true) && !($value === 'date' && $this->getData('frontend_input') === 'date')) {
                    $errors->addError('validate_rules', $helper->__('The value format must be one of: %s', implode(', ', self::VALUE_FORMATS)));
                }
            } else {
                $errors->addError('validate_rules', $helper->__('The rule %s does not exist.', $rule));
            }
        }
        if (isset($rules['min_text_length'], $rules['max_text_length']) && $rules !== $stored
            && (int) $rules['min_text_length'] > (int) $rules['max_text_length']
        ) {
            $errors->addError('validate_rules', $helper->__('The minimum text length cannot be more than the maximum text length.'));
        }
    }

    /**
     * A date attribute checks and normalizes its value, as dob does.
     */
    #[\Override]
    protected function _beforeSave(): static
    {
        if ($this->getData('frontend_input') === 'date') {
            $this->setData('input_filter', 'date');
            $this->setValidateRules([...$this->getValidateRules(), 'input_validation' => 'date']);
        }
        return parent::_beforeSave();
    }

    /**
     * @return array<string, string> the label of each mode of a website, by code
     */
    public static function getWebsiteModeLabels(): array
    {
        $helper = Mage::helper('customer');
        return [
            'hidden' => $helper->__('Hidden'),
            'optional' => $helper->__('Optional'),
            'required' => $helper->__('Required'),
        ];
    }

    /**
     * Return the mode of each website that does not use the default mode: hidden, optional or required, by website ID.
     *
     * @return array<int, string>
     */
    public function getWebsiteModes(): array
    {
        $modes = array_map(self::getWebsiteModeOverride(...), $this->getId() ? $this->getResource()->getWebsiteValues((int) $this->getId()) : []);
        return array_filter($modes, fn(string $mode): bool => $mode !== '');
    }

    /**
     * Explain that the customer group picks the set, name the groups that use $set, and say how the
     * groups of $set divide the forms.
     */
    #[\Override]
    public function getSetNote(Mage_Eav_Model_Entity_Attribute_Set $set): ?string
    {
        $column = $this->getGroupSetColumn();
        if ($column === null) {
            return null;
        }
        $groups = Mage::getResourceModel('customer/group_collection');
        if ((int) $set->getId() === (int) $this->getEntityType()->getDefaultAttributeSetId()) {
            // A group without a set uses the default set
            $groups->addFieldToFilter($column, [['eq' => (int) $set->getId()], ['null' => true]]);
        } else {
            $groups->addFieldToFilter($column, (int) $set->getId());
        }
        $names = array_map(strval(...), $groups->getColumnValues('customer_group_code'));

        $helper = Mage::helper('customer');
        $lines = [
            $helper->__('The customer group of a customer picks the set. Select the set of each group in Customers > Customer Groups. A form shows an attribute only to the customer groups whose set holds it.')
            . ' ' . ($names !== []
                ? $helper->__('Customer groups that use this set: %s.', implode(', ', $names))
                : $helper->__('No customer group uses this set.')),
        ];
        $firstGroup = Mage::getResourceModel('eav/entity_attribute_group_collection')
            ->setAttributeSetFilter((int) $set->getId())
            ->setSortOrder()
            ->getFirstItem();
        if ($firstGroup->getId()) {
            $lines[] = $helper->__('The fields of the first group, %s, join the other fields of the form with no title. Each other group is a part of the form, with the name of the group as its title.', (string) $firstGroup->getAttributeGroupName());
        }
        return implode("\n", $lines);
    }

    /**
     * The groups of $set move to the default set. The values of the customers stay, because the
     * rows of customers and addresses do not hold a set.
     */
    #[\Override]
    public function getSetDeleteQuestion(Mage_Eav_Model_Entity_Attribute_Set $set): string
    {
        if ($this->getGroupSetColumn() === null) {
            return parent::getSetDeleteQuestion($set);
        }
        return Mage::helper('customer')->__('The customer groups of this set will use the default set. The values of the customers stay. Delete the set?');
    }

    /**
     * The forms of the customer groups of $set stop showing $attributes. The values of the customers
     * stay, because the rows of customers and addresses do not hold a set.
     */
    #[\Override]
    public function getSetRemoveQuestion(Mage_Eav_Model_Entity_Attribute_Set $set, array $attributes): ?string
    {
        if ($this->getGroupSetColumn() === null || !$attributes) {
            return parent::getSetRemoveQuestion($set, $attributes);
        }
        return Mage::helper('customer')->__('The forms stop showing these fields to the customer groups of this set: %s. The values of the customers stay. Save the set?', self::getQuestionLabels($attributes));
    }

    /**
     * Name the forms, the customer groups and the websites that show this attribute, because
     * the three settings together decide if a customer sees the field.
     */
    #[\Override]
    public function getAttributeSummary(): ?array
    {
        $column = $this->getGroupSetColumn();
        if ($column === null || !$this->getId()) {
            return null;
        }
        $helper = Mage::helper('customer');

        $usedInForms = (array) $this->getUsedInForms();
        $forms = [];
        foreach ($this->getFormCodes() as $code => $label) {
            $forms[] = ['label' => $label, 'shown' => in_array($code, $usedInForms, true)];
        }
        $rows = [[
            'label' => $helper->__('Forms'),
            'items' => self::sortShownFirst($forms),
            'note' => in_array(true, array_column($forms, 'shown'), true)
                ? null
                : $helper->__('No form shows this attribute. Select the forms in Used in Forms.'),
        ]];

        $adapter = $this->getResource()->getReadConnection();
        $setIds = array_map(intval(...), $adapter->fetchCol(
            $adapter->select()
                ->from($this->getResource()->getTable('eav/entity_attribute'), ['attribute_set_id'])
                ->where('attribute_id = ?', (int) $this->getId()),
        ));
        $defaultSetId = (int) $this->getEntityType()->getDefaultAttributeSetId();
        $groups = [];
        foreach (Mage::getResourceModel('customer/group_collection') as $group) {
            $setId = (int) $group->getData($column) ?: $defaultSetId;
            $groups[] = ['label' => (string) $group->getCustomerGroupCode(), 'shown' => in_array($setId, $setIds, true)];
        }
        $rows[] = [
            'label' => $helper->__('Customer Groups'),
            'items' => self::sortShownFirst($groups),
            'note' => $setIds !== []
                ? $helper->__('A customer group shows the attribute when its set holds the attribute.')
                : $helper->__('The attribute is in no set, so no customer group sees it. Add it to a set in Attribute Sets.'),
        ];

        $modes = self::getWebsiteModeLabels();
        $websiteValues = $this->getResource()->getWebsiteValues((int) $this->getId());
        $websiteModes = [];
        foreach (Mage::app()->getWebsites() as $website) {
            $mode = self::getWebsiteModeOverride($websiteValues[(int) $website->getId()] ?? null) ?: $this->getDefaultWebsiteMode();
            $websiteModes[] = [(string) $website->getName(), $mode];
        }
        $usedModes = array_values(array_unique(array_column($websiteModes, 1)));
        if (count($websiteModes) > 1 && count($usedModes) === 1) {
            $websites = [['label' => $helper->__('All websites (%s)', $modes[$usedModes[0]]), 'shown' => $usedModes[0] !== 'hidden']];
        } else {
            $websites = [];
            foreach ($websiteModes as [$name, $mode]) {
                $websites[] = ['label' => $name . ' (' . $modes[$mode] . ')', 'shown' => $mode !== 'hidden'];
            }
        }
        if ($websites !== []) {
            $rows[] = ['label' => $helper->__('Websites'), 'items' => self::sortShownFirst($websites), 'note' => null];
        }

        return [
            'comment' => $helper->__('A customer sees the field only on a form, in a customer group and on a website that show it.'),
            'rows' => $rows,
        ];
    }

    /**
     * Put the items that show the attribute before the items that do not, and keep the order in each part.
     *
     * @param list<array{label: string, shown: bool}> $items
     * @return list<array{label: string, shown: bool}>
     */
    private static function sortShownFirst(array $items): array
    {
        usort($items, fn(array $a, array $b): int => $b['shown'] <=> $a['shown']);
        return $items;
    }

    /**
     * Return the mode of the Default field, from is_visible and is_required: hidden, optional or required.
     */
    public function getDefaultWebsiteMode(): string
    {
        return match (true) {
            !$this->getId() => 'optional',
            !$this->getIsVisible() => 'hidden',
            (bool) $this->getIsRequired() => 'required',
            default => 'optional',
        };
    }

    /**
     * Return the mode that the website values of one website set, or '' when the website uses the default.
     *
     * @param array{is_visible: ?int, is_required: ?int}|null $values a row of getWebsiteValues()
     */
    public static function getWebsiteModeOverride(?array $values): string
    {
        return match (true) {
            $values === null || ($values['is_visible'] === null && $values['is_required'] === null) => '',
            $values['is_visible'] === 0 => 'hidden',
            $values['is_required'] === 1 => 'required',
            default => 'optional',
        };
    }

    /**
     * Return the column of customer_group that holds the set of this entity type.
     */
    protected function getGroupSetColumn(): ?string
    {
        return match ($this->getEntityType()->getEntityTypeCode()) {
            'customer' => 'customer_attribute_set_id',
            'customer_address' => 'customer_address_attribute_set_id',
            default => null,
        };
    }

    /**
     * Turn the Default field into is_visible and is_required, and keep only the known forms and
     * input rules.
     */
    #[\Override]
    public function prepareAdminData(array $data): array
    {
        $mode = $data['default_mode'] ?? null;
        unset($data['default_mode']);
        if (in_array($mode, array_keys(self::getWebsiteModeLabels()), true)) {
            $data['is_visible'] = $mode === 'hidden' ? 0 : 1;
            $data['is_required'] = $mode === 'required' ? 1 : 0;
        }

        $allowed = array_keys($this->getFormCodes());
        $data['used_in_forms'] = array_values(array_intersect((array) ($data['used_in_forms'] ?? []), $allowed));
        if (!$this->getId()) {
            $data['is_system'] = 0;
        }

        // A filter or a rule that the form does not offer, such as one that a module set, stays as it is
        $storedFilter = (string) $this->getInputFilter();
        $data['input_filter'] = in_array($data['input_filter'] ?? '', self::INPUT_FILTERS, true) ? $data['input_filter']
            : ($storedFilter === '' || in_array($storedFilter, self::INPUT_FILTERS, true) ? null : $storedFilter);

        $rules = $this->getValidateRules();
        unset($rules['min_text_length'], $rules['max_text_length']);
        if (in_array($rules['input_validation'] ?? '', self::VALUE_FORMATS, true)) {
            unset($rules['input_validation']);
        }
        foreach (['min_text_length', 'max_text_length'] as $key) {
            if (!empty($data[$key])) {
                $rules[$key] = (int) $data[$key];
            }
        }
        if (in_array($data['input_validation'] ?? '', self::VALUE_FORMATS, true)) {
            $rules['input_validation'] = $data['input_validation'];
        }
        $data['validate_rules'] = $rules;
        if (is_array($data['website_values'] ?? null)) {
            $data['website_modes'] = array_intersect_key($data['website_values'], Mage::app()->getWebsites());
        }
        unset($data['min_text_length'], $data['max_text_length'], $data['input_validation'], $data['website_values']);

        if (($data['multiline_count'] ?? null) === '') {
            $data['multiline_count'] = 1;
        }
        return $data;
    }

    #[\Override]
    protected function _getInputTypes(): array
    {
        $types = parent::_getInputTypes();
        if ($this->getEntityType()->getEntityTypeCode() === 'customer_address') {
            $types['multiline'] = ['label' => Mage::helper('customer')->__('Multiple Lines')];
        }
        return $types;
    }

    /**
     * Return the forms that can show the attribute, keyed by form code.
     *
     * The event customer_attribute_form_codes_prepare lets a module add a form.
     *
     * @return array<string, string>
     */
    public function getFormCodes(): array
    {
        $helper = Mage::helper('customer');
        $codes = $this->getEntityType()->getEntityTypeCode() === 'customer_address'
            ? [
                'adminhtml_customer_address' => $helper->__('Admin Customer Address'),
                'customer_address_edit' => $helper->__('Address Book and Checkout'),
                'customer_register_address' => $helper->__('Customer Registration'),
            ]
            : [
                'adminhtml_customer' => $helper->__('Admin Customer'),
                'adminhtml_checkout' => $helper->__('Admin Order Creation'),
                'customer_account_create' => $helper->__('Customer Registration'),
                'customer_account_edit' => $helper->__('Customer Account Edit'),
                'checkout_register' => $helper->__('Checkout Registration'),
            ];
        $result = new \Maho\DataObject(['codes' => $codes]);
        Mage::dispatchEvent('customer_attribute_form_codes_prepare', ['attribute' => $this, 'result' => $result]);
        return $result->getData('codes');
    }

    public function setScopeIsVisible(?bool $value = true): static
    {
        return $this->setData('scope_is_visible', $value);
    }

    public function setScopeIsRequired(?bool $value = true): static
    {
        return $this->setData('scope_is_required', $value);
    }

    public function getScopeMultilineCount(): ?int
    {
        $value = $this->getData('scope_multiline_count');
        return $value === null ? null : (int) $value;
    }

    public function setScopeMultilineCount(?int $value): static
    {
        return $this->setData('scope_multiline_count', $value);
    }
}
