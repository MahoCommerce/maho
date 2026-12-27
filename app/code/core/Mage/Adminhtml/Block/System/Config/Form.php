<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2016-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @phpstan-import-type FormCondition from \Maho\Data\Form\Condition
 */
class Mage_Adminhtml_Block_System_Config_Form extends Mage_Adminhtml_Block_Widget_Form
{
    public const string SCOPE_DEFAULT = 'default';
    public const string SCOPE_WEBSITES = 'websites';
    public const string SCOPE_STORES   = 'stores';

    /**
     * Config data array
     *
     * @var array<string, ?string>
     */
    protected array $_configData = [];

    /**
     * Adminhtml config data instance
     */
    protected ?Mage_Adminhtml_Model_Config_Data $_configDataObject = null;

    protected ?\Maho\Simplexml\Element $_configRoot = null;

    protected ?Mage_Adminhtml_Model_Config $_configFields = null;

    /**
     * @var Mage_Adminhtml_Block_System_Config_Form_Fieldset|false
     */
    protected Mage_Adminhtml_Block_System_Config_Form_Fieldset|false|null $_defaultFieldsetRenderer = null;

    /**
     * @var Mage_Adminhtml_Block_System_Config_Form_Field|false
     */
    protected Mage_Adminhtml_Block_System_Config_Form_Field|false|null $_defaultFieldRenderer = null;

    /**
     * @var array<string, \Maho\Data\Form\Element\Fieldset>
     */
    protected array $_fieldsets = [];

    /**
     * Translated scope labels
     *
     * @var array{default: string, websites: string, stores: string}
     */
    protected array $_scopeLabels;

    /** @var list<string> HTML IDs of the fields with a dependency that an environment variable sets */
    protected array $envLockedFieldIds = [];

    public function __construct()
    {
        parent::__construct();
        $this->_scopeLabels = [
            self::SCOPE_DEFAULT  => Mage::helper('adminhtml')->__('Global'),
            self::SCOPE_WEBSITES => Mage::helper('adminhtml')->__('Website'),
            self::SCOPE_STORES   => Mage::helper('adminhtml')->__('Store View'),
        ];
    }

    protected function _initObjects(): static
    {
        $this->_configDataObject = Mage::getSingleton('adminhtml/config_data');
        $this->_configRoot = $this->_configDataObject->getConfigRoot();
        $this->_configData = $this->_configDataObject->load();

        $this->_configFields = Mage::getSingleton('adminhtml/config');

        $this->_defaultFieldsetRenderer = Mage::getBlockSingleton('adminhtml/system_config_form_fieldset');
        $this->_defaultFieldRenderer = Mage::getBlockSingleton('adminhtml/system_config_form_field');
        return $this;
    }

    public function initForm(): static
    {
        $this->_initObjects();

        $form = new \Maho\Data\Form();

        $sections = $this->_configFields->getSection(
            $this->getSectionCode(),
            $this->getWebsiteCode(),
            $this->getStoreCode(),
        );
        if (empty($sections)) {
            $sections = [];
        }
        foreach ($sections as $section) {
            /** @var \Maho\Simplexml\Element $section */
            if (!$this->_canShowField($section)) {
                continue;
            }
            foreach ($section->groups as $groups) {
                $groups = (array) $groups;
                usort($groups, $this->_sortForm(...));

                foreach ($groups as $group) {
                    if (!$this->_canShowField($group)) {
                        continue;
                    }
                    $this->_initGroup($form, $group, $section);
                }
            }
        }

        $this->setForm($form);
        return $this;
    }

    /**
     * Init config group
     */
    protected function _initGroup(
        \Maho\Data\Form\AbstractForm $form,
        Mage_Core_Model_Config_Element $group,
        \Maho\Simplexml\Element $section,
        ?\Maho\Data\Form\Element\Fieldset $parentElement = null,
    ): void {
        /** @var Mage_Adminhtml_Block_System_Config_Form_Fieldset $fieldsetRenderer */
        $fieldsetRenderer = $group->frontend_model
            ? Mage::getBlockSingleton((string) $group->frontend_model)
            : $this->_defaultFieldsetRenderer;
        $fieldsetRenderer->setForm($this)
            ->setConfigData($this->_configData);

        if ($this->_configFields->hasChildren($group, $this->getWebsiteCode(), $this->getStoreCode())) {
            $helperName = $this->_configFields->getAttributeModule($section, $group);
            $fieldsetConfig = ['legend' => Mage::helper($helperName)->__((string) $group->label)];
            if (!empty($group->comment)) {
                $fieldsetConfig['comment'] = $this->_prepareGroupComment($group, $helperName);
            }
            if (!empty($group->expanded)) {
                $fieldsetConfig['expanded'] = (bool) $group->expanded;
            }

            $fieldset = new \Maho\Data\Form\Element\Fieldset($fieldsetConfig);
            $fieldset->setId($section->getName() . '_' . $group->getName())
                ->setRenderer($fieldsetRenderer)
                ->setGroup($group);

            if ($parentElement) {
                $fieldset->setIsNested(true);
                $parentElement->addElement($fieldset);
            } else {
                $form->addElement($fieldset);
            }

            $this->_prepareFieldOriginalData($fieldset, $group);
            $this->_addElementTypes($fieldset);

            $this->_fieldsets[$group->getName()] = $fieldset;

            if ($group->clone_fields) {
                if ($group->clone_model) {
                    /** @var Mage_Adminhtml_Model_System_Config_Clone_Media_Image $cloneModel */
                    $cloneModel = Mage::getModel((string) $group->clone_model);
                } else {
                    Mage::throwException($this->__('Config form fieldset clone model required to be able to clone fields'));
                }
                foreach ($cloneModel->getPrefixes() as $prefix) {
                    $this->initFields($fieldset, $group, $section, $prefix['field'], $prefix['label']);
                }
            } else {
                $this->initFields($fieldset, $group, $section);
            }
        }
    }

    /**
     * Return dependency block object
     */
    protected function _getDependence(): Mage_Adminhtml_Block_Widget_Form_Element_Dependence
    {
        $block = $this->getChild('element_dependense');
        if (!$block instanceof Mage_Adminhtml_Block_Widget_Form_Element_Dependence) {
            $block = $this->getLayout()->createBlock('adminhtml/widget_form_element_dependence');
            $this->setChild('element_dependense', $block);
        }
        return $block;
    }

    /**
     * Build the dependence array while resolving field names and checking element visibility
     *
     * @return array{string, string|list<string>|FormCondition}
     */
    protected function _buildDependenceCondition(
        \Maho\Simplexml\Element $node,
        \Maho\Simplexml\Element $group,
        \Maho\Simplexml\Element $section,
        string $fieldPrefix = '',
    ): array {
        $block = $this->_getDependence();

        // If we have a logical operator, recurse
        if (str_starts_with($node->getName(), 'condition') && isset($node['operator'])) {
            $operator = strtoupper((string) $node['operator']);
            if ($block->isLogicalOperator($operator)) {
                $conditions = [];
                foreach ($node->children() as $child) {
                    [$fieldId, $condition] = $this->_buildDependenceCondition($child, $group, $section, $fieldPrefix);
                    if ($block->isLogicalOperator($fieldId)) {
                        $conditions[] = $block->createCondition($fieldId, $condition);
                    } else {
                        $conditions[$fieldId] = $condition;
                    }
                }
                return [$operator, $conditions];
            }
            Mage::throwException($this->__("Invalid operator '%s', must be one of NOT, AND, OR, XOR", $operator));
        }

        // Conditions may reference fields in other groups by specifying a <fieldset> node
        if (isset($this->_fieldsets[(string) $node->fieldset])) {
            $fieldGroup = $this->_fieldsets[(string) $node->fieldset]->getGroup();
        } else {
            $fieldGroup = $group;
        }

        // Build the field's full path and DOM ID
        $fieldName = $fieldPrefix . $node->getName();
        $fieldPath = [
            $section->getName(),
            $fieldGroup->getName(),
            $fieldName,
        ];
        $fieldId = implode('_', $fieldPath);

        // Get the wanted value for the condition, can be multiple values if a separator attribute is provided
        $condition = (string) ($node->value ?? $node);
        $separator = (string) $node['separator'];
        if ($separator !== '') {
            $condition = explode($separator, $condition);
        }

        // If the field isn't shown in current scope, provide its value to the dependence block so conditions work properly
        if (!$this->_canShowField($fieldGroup->fields->$fieldName)) {
            $fieldConfigPath = implode('/', $fieldPath);
            $fieldConfigValue = Mage::getStoreConfig($fieldConfigPath, $this->getStoreCode());
            if ($fieldConfigValue) {
                $block->addFieldValue($fieldId, $fieldConfigValue);
            }
        }

        return [$fieldId, $condition];
    }

    /**
     * Init fieldset fields
     *
     * @throws Mage_Core_Exception
     */
    public function initFields(
        \Maho\Data\Form\Element\Fieldset $fieldset,
        \Maho\Simplexml\Element $group,
        \Maho\Simplexml\Element $section,
        string $fieldPrefix = '',
        string $labelPrefix = '',
    ): static {
        if (!$this->_configDataObject) {
            $this->_initObjects();
        }

        // Extends for config data
        $configDataAdditionalGroups = [];

        foreach ($group->fields as $elements) {
            $elements = (array) $elements;
            // sort either by sort_order or by child node values bypassing the sort_order
            if ($group->sort_fields && $group->sort_fields->by) {
                $fieldset->setSortElementsByAttribute(
                    (string) $group->sort_fields->by,
                    $group->sort_fields->direction_desc ? SORT_DESC : SORT_ASC,
                );
            } else {
                usort($elements, $this->_sortForm(...));
            }

            foreach ($elements as $element) {
                if (!$this->_canShowField($element)) {
                    continue;
                }

                if ((string) $element->getAttribute('type') === 'group') {
                    $this->_initGroup($fieldset->getForm(), $element, $section, $fieldset);
                    continue;
                }

                /**
                 * Look for custom defined field path
                 */
                $path = (string) $element->config_path;
                if (empty($path)) {
                    $path = $section->getName() . '/' . $group->getName() . '/' . $fieldPrefix . $element->getName();
                } elseif (strrpos($path, '/') > 0) {
                    // Extend config data with new section group
                    $groupPath = substr($path, 0, strrpos($path, '/'));
                    if (!isset($configDataAdditionalGroups[$groupPath])) {
                        $this->_configData = $this->_configDataObject->extendConfig(
                            $groupPath,
                            false,
                            $this->_configData,
                        );
                        $configDataAdditionalGroups[$groupPath] = true;
                    }
                }

                $data = $this->_configDataObject->getConfigDataValue($path, $inherit, $this->_configData);
                /** @var Mage_Adminhtml_Block_System_Config_Form_Field $fieldRenderer */
                $fieldRenderer = $element->frontend_model
                    ? Mage::getBlockSingleton((string) $element->frontend_model)
                    : $this->_defaultFieldRenderer;

                $fieldRenderer->setForm($this);
                $fieldRenderer->setConfigData($this->_configData);

                $helperName = $this->_configFields->getAttributeModule($section, $group, $element);
                $fieldType  = (string) $element->frontend_type ?: 'text';
                $name  = 'groups[' . $group->getName() . '][fields][' . $fieldPrefix . $element->getName() . '][value]';
                $label =  Mage::helper($helperName)->__($labelPrefix) . ' '
                    . Mage::helper($helperName)->__((string) $element->label);
                $helper = Mage::helper('adminhtml/config');
                $backendClass = $helper->getBackendModelByFieldConfig($element);
                if ($backendClass) {
                    $model = Mage::getModel($backendClass);
                    if (!$model instanceof Mage_Core_Model_Config_Data) {
                        Mage::throwException('Invalid config field backend model: ' . (string) $element->backend_model);
                    }
                    $model->setPath($path)
                        ->setValue($data)
                        ->setWebsite($this->getWebsiteCode())
                        ->setStore($this->getStoreCode())
                        ->afterLoad();
                    $data = $model->getValue();
                }

                $envOverride = $this->getEnvOverride($path);
                if ($envOverride !== null) {
                    $data = $envOverride['value'];
                    $inherit = false;
                }

                $comment = $this->_prepareFieldComment($element, $helperName, $data);
                if ($envOverride !== null) {
                    $envComment = Mage::helper('adminhtml')->__(
                        'The environment variable %s sets this value.',
                        '<code>' . $this->escapeHtml($envOverride['variable']) . '</code>',
                    );
                    $comment = $comment === '' ? $envComment : $envComment . '<br>' . $comment;
                }
                $tooltip = $this->_prepareFieldTooltip($element, $helperName);
                $id = $section->getName() . '_' . $group->getName() . '_' . $fieldPrefix . $element->getName();

                if ($element->depends) {
                    $dependenceBlock = $this->_getDependence();
                    if ($envOverride !== null) {
                        // A condition that is met enables the field, and the form then posts the value of the variable
                        $this->envLockedFieldIds[] = $id;
                        $dependenceBlock->addConfigOptions(['keep_disabled' => $this->envLockedFieldIds]);
                    }
                    foreach ($element->depends->children() as $child) {
                        $result = $this->_buildDependenceCondition($child, $group, $section, $fieldPrefix);
                        if ($dependenceBlock->isLogicalOperator($result[0])) {
                            $dependenceBlock->addComplexFieldDependence($id, $result[0], $result[1]);
                        } else {
                            $dependenceBlock->addFieldDependence($id, $result[0], $result[1]);
                        }
                    }
                }
                $sharedClass = '';
                if ($element->shared && $element->config_path) {
                    $sharedClass = ' shared shared-' . str_replace('/', '-', $element->config_path);
                }

                $requiresClass = '';
                if ($element->requires) {
                    $requiresClass = ' requires';
                    foreach (explode(',', $element->requires) as $groupName) {
                        $requiresClass .= ' requires-' . $section->getName() . '_' . $groupName;
                    }
                }

                $field = $fieldset->addField($id, $fieldType, [
                    'name'                  => $name,
                    'label'                 => $label,
                    'comment'               => $comment,
                    'tooltip'               => $tooltip,
                    'value'                 => $data,
                    'inherit'               => $inherit,
                    'class'                 => $element->frontend_class . $sharedClass . $requiresClass,
                    'field_config'          => $element,
                    'scope'                 => $this->getScope(),
                    'scope_id'              => $this->getScopeId(),
                    'scope_label'           => $this->getScopeLabel($element),
                    'disabled'              => $envOverride !== null,
                    'can_use_default_value' => $envOverride === null && $this->canUseDefaultValue($element->is('show_in_default')),
                    'can_use_website_value' => $envOverride === null && $this->canUseWebsiteValue($element->is('show_in_website')),
                    'can_use_system_value'  => $envOverride === null && $this->canUseSystemValue($path, $element),
                ]);
                $this->_prepareFieldOriginalData($field, $element);

                if (isset($element->placeholder)) {
                    $field->setPlaceholder((string) $element->placeholder);
                }

                if (isset($element->validate)) {
                    $field->addClass((string) $element->validate);
                }

                if (isset($element->frontend_type)
                    && (string) $element->frontend_type === 'multiselect'
                    && isset($element->can_be_empty)
                ) {
                    $field->setCanBeEmpty(true);
                }

                $field->setRenderer($fieldRenderer);

                if ($element->source_model) {
                    // determine callback for the source model
                    $factoryName = (string) $element->source_model;
                    $method = false;
                    if (preg_match('/^([^:]+?)::([^:]+?)$/', $factoryName, $matches)) {
                        array_shift($matches);
                        [$factoryName, $method] = $matches;
                    }

                    $sourceModel = Mage::getSingleton($factoryName);
                    if (!$sourceModel) {
                        Mage::throwException("Source model '{$factoryName}' is not found");
                    }
                    if ($sourceModel instanceof \Maho\DataObject) {
                        $sourceModel->setPath($path);
                    }

                    $optionArray = [];
                    if ($method) {
                        $methodResult = $sourceModel->$method();
                        if ($fieldType === 'multiselect') {
                            $optionArray = $methodResult ?? [];
                        } else {
                            foreach ($methodResult ?? [] as $value => $label) {
                                $optionArray[] = ['label' => $label, 'value' => $value];
                            }
                        }
                    } else {
                        if (method_exists($sourceModel, 'toOptionArray')) {
                            $optionArray = $sourceModel->toOptionArray($fieldType === 'multiselect');
                        } else {
                            Mage::throwException("Missing method 'toOptionArray()' in source model '{$factoryName}'");
                        }
                    }

                    $field->setValues($optionArray);
                }
            }
        }
        return $this;
    }

    /**
     * Return config root node for current scope
     */
    public function getConfigRoot(): Maho\Simplexml\Element
    {
        if (empty($this->_configRoot)) {
            $this->_configRoot = Mage::getSingleton('adminhtml/config_data')->getConfigRoot();
        }
        return $this->_configRoot;
    }

    /**
     * Set "original_data" array to the element, composed from nodes with scalar values
     */
    protected function _prepareFieldOriginalData(\Maho\Data\Form\Element\AbstractElement $field, ?Maho\Simplexml\Element $xmlElement): void
    {
        $originalData = [];
        foreach ($xmlElement as $key => $value) {
            if (!$value->hasChildren()) {
                $originalData[$key] = (string) $value;
            }
        }
        $field->setOriginalData($originalData);
    }

    /**
     * Support models "getCommentText" method for field note generation
     */
    protected function _prepareFieldComment(Mage_Core_Model_Config_Element $element, string $helper, mixed $currentValue): string
    {
        $comment = '';
        if ($element->comment) {
            $commentInfo = $element->comment->asArray();
            if (is_array($commentInfo)) {
                if (isset($commentInfo['model'])) {
                    $callback = [Mage::getModel($commentInfo['model']), 'getCommentText'];
                    if (is_callable($callback)) {
                        $comment = $callback($element, $currentValue);
                    }
                }
            } else {
                $comment = Mage::helper($helper)->__($commentInfo);
            }
        }
        return $comment;
    }

    /**
     * Support models "getCommentText" method for group note generation
     */
    protected function _prepareGroupComment(Mage_Core_Model_Config_Element $element, string $helper): string
    {
        return $this->_prepareFieldComment($element, $helper, null);
    }

    /**
     * Prepare additional comment for field like tooltip
     */
    protected function _prepareFieldTooltip(?Mage_Core_Model_Config_Element $element, string $helper): string
    {
        if ($element->tooltip) {
            return Mage::helper($helper)->__((string) $element->tooltip);
        }
        if ($element->tooltip_block) {
            return $this->getLayout()->createBlock((string) $element->tooltip_block)->toHtml();
        }
        return '';
    }

    /**
     * Append dependence block at then end of form block
     */
    #[\Override]
    protected function _afterToHtml(string $html): string
    {
        $html .= $this->_getDependence()->toHtml();
        $html = parent::_afterToHtml($html);
        return $html;
    }

    protected function _sortForm(Maho\Simplexml\Element $a, Maho\Simplexml\Element $b): int
    {
        return (int) $a->sort_order <=> (int) $b->sort_order;
    }

    /**
     * Return true when a field that shows in the default scope can take its value from that scope.
     */
    public function canUseDefaultValue(bool $showInDefault): bool
    {
        if ($this->getScope() == self::SCOPE_STORES && $showInDefault) {
            return true;
        }
        if ($this->getScope() == self::SCOPE_WEBSITES && $showInDefault) {
            return true;
        }
        return false;
    }

    /**
     * Return true when the default scope edits $path and the XML files give it a value that is not empty.
     *
     * A field with a backend model gets no checkbox: the delete skips the checks and side effects of that model.
     */
    public function canUseSystemValue(string $path, \Maho\Simplexml\Element $field): bool
    {
        if ($this->getScope() !== self::SCOPE_DEFAULT
            || Mage::helper('adminhtml/config')->getBackendModelByFieldConfig($field) !== null
        ) {
            return false;
        }
        $shipped = Mage::getConfig()->getShippedDefaults()->descend($path);
        return $shipped !== false && trim((string) $shipped) !== '';
    }

    /**
     * Return true when a field that shows in the website scope can take its value from that scope.
     */
    public function canUseWebsiteValue(bool $showInWebsite): bool
    {
        if ($this->getScope() == self::SCOPE_STORES && $showInWebsite) {
            return true;
        }
        return false;
    }

    /**
     * Checking field visibility
     */
    protected function _canShowField(?Maho\Simplexml\Element $field): bool
    {
        $ifModuleEnabled = trim((string) $field->if_module_enabled);
        if ($ifModuleEnabled && !$this->isModuleEnabled($ifModuleEnabled)) {
            return false;
        }
        return match ($this->getScope()) {
            self::SCOPE_DEFAULT => (bool) (int) $field->show_in_default,
            self::SCOPE_WEBSITES => (bool) (int) $field->show_in_website,
            self::SCOPE_STORES => (bool) (int) $field->show_in_store,
            default => true,
        };
    }

    public function getScope(): ?string
    {
        $scope = $this->getData('scope');
        if (is_null($scope)) {
            if ($this->getStoreCode()) {
                $scope = self::SCOPE_STORES;
            } elseif ($this->getWebsiteCode()) {
                $scope = self::SCOPE_WEBSITES;
            } else {
                $scope = self::SCOPE_DEFAULT;
            }
            $this->setScope($scope);
        }

        return $scope;
    }

    /**
     * The environment variable that sets $path in the scope of this form. The storefront uses its value,
     * so the field cannot change it.
     *
     * @return array{variable: string, value: string}|null
     */
    public function getEnvOverride(string $path): ?array
    {
        $storeCode = (string) $this->getStoreCode();
        $websiteCode = (string) $this->getWebsiteCode();
        if ($storeCode !== '') {
            $websiteCode = (string) Mage::app()->getStore($storeCode)->getWebsite()->getCode();
        }

        /** @var Mage_Core_Helper_EnvironmentConfigLoader $loader */
        $loader = Mage::helper('core/environmentConfigLoader');
        return $loader->findOverride($path, $websiteCode, $storeCode);
    }

    public function getScopeLabel(?Mage_Core_Model_Config_Element $element): string
    {
        if ((int) $element->show_in_store === 1) {
            return $this->_scopeLabels[self::SCOPE_STORES];
        }
        if ((int) $element->show_in_website === 1) {
            return $this->_scopeLabels[self::SCOPE_WEBSITES];
        }
        return $this->_scopeLabels[self::SCOPE_DEFAULT];
    }

    public function getScopeCode(): ?string
    {
        $scopeCode = $this->getData('scope_code');
        if (is_null($scopeCode)) {
            if ($this->getStoreCode()) {
                $scopeCode = $this->getStoreCode();
            } elseif ($this->getWebsiteCode()) {
                $scopeCode = $this->getWebsiteCode();
            } else {
                $scopeCode = '';
            }
            $this->setScopeCode($scopeCode);
        }

        return $scopeCode;
    }

    /**
     * Get current scope ID, 0 for the default scope
     */
    public function getScopeId(): int
    {
        $scopeId = $this->getData('scope_id');
        if (is_null($scopeId)) {
            if ($this->getStoreCode()) {
                $scopeId = Mage::app()->getStore($this->getStoreCode())->getId();
            } elseif ($this->getWebsiteCode()) {
                $scopeId = Mage::app()->getWebsite($this->getWebsiteCode())->getId();
            } else {
                $scopeId = 0;
            }
            $this->setScopeId((int) $scopeId);
        }
        return (int) $scopeId;
    }

    #[\Override]
    protected function _getAdditionalElementTypes(): array
    {
        return [
            'export'        => Mage::getConfig()->getBlockClassName('adminhtml/system_config_form_field_export'),
            'import'        => Mage::getConfig()->getBlockClassName('adminhtml/system_config_form_field_import'),
            'allowspecific' => Mage::getConfig()
                ->getBlockClassName('adminhtml/system_config_form_field_select_allowspecific'),
            'image'         => Mage::getConfig()->getBlockClassName('adminhtml/system_config_form_field_image'),
            'file'          => Mage::getConfig()->getBlockClassName('adminhtml/system_config_form_field_file'),
        ];
    }

    public function getSectionCode(): ?string
    {
        return $this->getRequest()->getParam('section', '');
    }

    public function getWebsiteCode(): ?string
    {
        return $this->getRequest()->getParam('website', '');
    }

    public function getStoreCode(): ?string
    {
        return $this->getRequest()->getParam('store', '');
    }
}
