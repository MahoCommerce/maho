<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_FeedManager
 */

declare(strict_types=1);

/**
 * Dynamic Attribute Rule Model
 *
 * Supports multiple condition→output cases with first-match-wins evaluation.
 *
 * @phpstan-type RuleCase array{conditions: array<string, mixed>|null, output_type: string, output_value: string|null, output_attribute: string|null, combined_position: string, is_default: bool}
 */
class Maho_FeedManager_Model_DynamicRule extends Mage_Core_Model_Abstract
{
    public const string OUTPUT_TYPE_STATIC = 'static';
    public const string OUTPUT_TYPE_ATTRIBUTE = 'attribute';
    public const string OUTPUT_TYPE_COMBINED = 'combined';

    public const string COMBINED_POSITION_PREFIX = 'prefix';
    public const string COMBINED_POSITION_SUFFIX = 'suffix';

    /**
     * Cached cases array
     *
     * @var list<RuleCase>|null
     */
    protected ?array $_cases = null;

    /**
     * Conditions model instance
     */
    protected ?Maho_FeedManager_Model_Rule_Condition_Combine $_conditions = null;

    /**
     * Form instance for conditions rendering
     */
    protected ?\Maho\Data\Form $_form = null;

    /**
     * Get form instance for conditions (required by Mage_Rule_Model_Condition_Abstract)
     */
    public function getForm(): \Maho\Data\Form
    {
        $this->_form ??= new \Maho\Data\Form();
        return $this->_form;
    }

    /**
     * Set form instance
     */
    public function setForm(\Maho\Data\Form $form): self
    {
        $this->_form = $form;
        return $this;
    }

    /**
     * Get conditions model instance (required by rules engine UI)
     */
    public function getConditions(): Maho_FeedManager_Model_Rule_Condition_Combine
    {
        if ($this->_conditions === null) {
            $this->_conditions = Mage::getModel('feedmanager/rule_condition_combine');
            $this->_conditions->setRule($this)->setId('1')->setPrefix('conditions');

            if ($this->hasConditionsSerialized()) {
                $conditions = $this->getConditionsSerialized();
                if (!empty($conditions)) {
                    $decoded = Mage::helper('core')->jsonDecode($conditions);
                    if (is_array($decoded) && !empty($decoded)) {
                        $this->_conditions->loadArray($decoded);
                    }
                }
                $this->unsConditionsSerialized();
            }
        }
        return $this->_conditions;
    }

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('feedmanager/dynamicRule');
    }

    /**
     * Load rule by code
     */
    public function loadByCode(string $code): self
    {
        $this->_getResource()->loadByCode($this, $code);
        return $this;
    }

    /**
     * Check if rule is enabled
     */
    public function isEnabled(): bool
    {
        return (bool) $this->getIsEnabled();
    }

    /**
     * Get cases array
     *
     * @return list<RuleCase>
     */
    public function getCases(): array
    {
        if ($this->_cases === null) {
            $casesJson = $this->getData('cases');
            if ($casesJson) {
                $this->_cases = Mage::helper('core/string')->unserialize($casesJson) ?: [];
            } else {
                $this->_cases = [];
            }
        }
        return $this->_cases;
    }

    /**
     * Set cases array
     *
     * @param list<RuleCase> $cases
     */
    public function setCases(array $cases): static
    {
        $this->_cases = $cases;
        $this->setData('cases', Mage::helper('core')->jsonEncode($cases));
        return $this;
    }

    /**
     * Add a new case
     *
     * @param array<string, mixed>|null $conditions Conditions array (null for default case)
     * @param string|null $outputValue Static value or prefix/suffix
     * @param string $combinedPosition 'prefix' or 'suffix'
     * @param bool $isDefault Whether this is the default case
     */
    public function addCase(
        ?array $conditions,
        string $outputType,
        ?string $outputValue = null,
        ?string $outputAttribute = null,
        string $combinedPosition = self::COMBINED_POSITION_PREFIX,
        bool $isDefault = false,
    ): static {
        $cases = $this->getCases();
        $cases[] = [
            'conditions' => $conditions,
            'output_type' => $outputType,
            'output_value' => $outputValue,
            'output_attribute' => $outputAttribute,
            'combined_position' => $combinedPosition,
            'is_default' => $isDefault,
        ];
        return $this->setCases($cases);
    }

    /**
     * Get output type options for dropdown
     *
     * @return array<string, string>
     */
    public static function getOutputTypeOptions(): array
    {
        return [
            self::OUTPUT_TYPE_STATIC => Mage::helper('feedmanager')->__('Static Value'),
            self::OUTPUT_TYPE_ATTRIBUTE => Mage::helper('feedmanager')->__('Product Attribute'),
            self::OUTPUT_TYPE_COMBINED => Mage::helper('feedmanager')->__('Combined'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getCombinedPositionOptions(): array
    {
        return [
            self::COMBINED_POSITION_PREFIX => Mage::helper('feedmanager')->__('Prefix'),
            self::COMBINED_POSITION_SUFFIX => Mage::helper('feedmanager')->__('Suffix'),
        ];
    }

    /**
     * Get available product attributes for output
     *
     * @return list<array{value: string, label: string}>
     */
    public static function getOutputAttributeOptions(): array
    {
        $attributes = [];

        // Special/computed attributes
        $special = [
            'qty' => Mage::helper('feedmanager')->__('Quantity'),
            'is_in_stock' => Mage::helper('feedmanager')->__('Is In Stock'),
            'type_id' => Mage::helper('feedmanager')->__('Product Type'),
            'entity_id' => Mage::helper('feedmanager')->__('Product ID'),
            'parent_id' => Mage::helper('feedmanager')->__('Parent ID'),
            // The code of a product attribute starts with a letter, so the underscore prevents a clash
            '_sale_price' => Mage::helper('feedmanager')->__('Sale Price'),
        ];

        foreach ($special as $code => $label) {
            $attributes[] = ['value' => $code, 'label' => $label];
        }

        // EAV product attributes
        $collection = Mage::getResourceModel('catalog/product_attribute_collection')
            ->addVisibleFilter()
            ->setOrder('frontend_label', 'ASC');

        foreach ($collection as $attribute) {
            $label = $attribute->getFrontendLabel();
            if ($label) {
                $attributes[] = [
                    'value' => $attribute->getAttributeCode(),
                    'label' => $label,
                ];
            }
        }

        return $attributes;
    }

    /**
     * Validate rule data before save
     *
     * @return list<string>|true
     */
    public function validateData(\Maho\DataObject $dataObject): array|bool
    {
        $errors = [];

        if (!$dataObject->getName()) {
            $errors[] = Mage::helper('feedmanager')->__('Name is required.');
        }

        if (!$dataObject->getCode()) {
            $errors[] = Mage::helper('feedmanager')->__('Code is required.');
        } elseif (!preg_match('/^[a-z][a-z0-9_]*$/', $dataObject->getCode())) {
            $errors[] = Mage::helper('feedmanager')->__('Code must start with a letter and contain only lowercase letters, numbers, and underscores.');
        }

        // Check for duplicate code
        if ($dataObject->getCode()) {
            $existing = Mage::getModel('feedmanager/dynamicRule')->loadByCode($dataObject->getCode());
            if ($existing->getId() && $existing->getId() != $this->getId()) {
                $errors[] = Mage::helper('feedmanager')->__('A rule with this code already exists.');
            }
        }

        return empty($errors) ? true : $errors;
    }

    #[\Override]
    protected function _beforeSave(): static
    {
        parent::_beforeSave();

        $now = Mage::app()->getLocale()->formatDateForDb('now');
        if (!$this->getCreatedAt()) {
            $this->setCreatedAt($now);
        }
        $this->setUpdatedAt($now);

        // Ensure code is lowercase
        if ($this->getCode()) {
            $this->setCode(strtolower($this->getCode()));
        }

        $savedCode = (string) $this->getOrigData('code');
        $isDisabledNow = $this->getOrigData('is_enabled') && !$this->isEnabled();
        if ($savedCode !== '' && ($isDisabledNow || $savedCode !== $this->getCode())) {
            $this->_checkNotInUse($savedCode);
        }

        return $this;
    }

    #[\Override]
    protected function _beforeDelete(): static
    {
        parent::_beforeDelete();

        $this->_checkNotInUse((string) $this->getCode());

        return $this;
    }

    /**
     * @throws Mage_Core_Exception when a feed uses the rule $code
     */
    protected function _checkNotInUse(string $code): void
    {
        $feedNames = $this->getFeedNames($code);
        if ($feedNames !== []) {
            Mage::throwException(Mage::helper('feedmanager')->__(
                "The rule '%s' is in use, so you cannot delete it, disable it or change its code. Remove it from these feeds first: %s",
                $code,
                implode(', ', $feedNames),
            ));
        }
    }

    /**
     * The names of the feeds that use the rule $code.
     *
     * @return list<string>
     */
    public function getFeedNames(string $code): array
    {
        $names = [];
        foreach (Mage::getResourceModel('feedmanager/feed_collection') as $feed) {
            if (in_array($code, Maho_FeedManager_Model_Feed_Fields::ruleCodes($feed), true)) {
                $names[] = (string) $feed->getName();
            }
        }

        return $names;
    }

    /**
     * Evaluate this rule against a product (first match wins)
     *
     * @return mixed The output value from the first matching case, or null
     */
    public function evaluate(Mage_Catalog_Model_Product $product): mixed
    {
        if (!$this->isEnabled()) {
            return null;
        }

        $cases = $this->getCases();
        $defaultCase = null;

        foreach ($cases as $case) {
            // Store default case for later
            if (!empty($case['is_default'])) {
                $defaultCase = $case;
                continue;
            }

            // Check if conditions match
            if ($this->_evaluateCaseConditions($case, $product)) {
                return $this->_getCaseOutput($case, $product);
            }
        }

        // If no case matched, use default case
        if ($defaultCase !== null) {
            return $this->_getCaseOutput($defaultCase, $product);
        }

        return null;
    }

    /**
     * Evaluate case conditions against a product
     *
     * @param RuleCase $case
     */
    protected function _evaluateCaseConditions(array $case, Mage_Catalog_Model_Product $product): bool
    {
        $conditions = $case['conditions'];

        // No conditions = always match (unless it's a default case)
        if (empty($conditions)) {
            return true;
        }

        // Create a temporary rule model for condition evaluation
        $conditionModel = Mage::getModel('feedmanager/rule_condition_combine');
        $conditionModel->setRule($this);

        // Load conditions into the model
        if (is_array($conditions)) {
            $conditionModel->loadArray($conditions);
        }

        return $conditionModel->validate($product);
    }

    /**
     * @param RuleCase $case
     */
    protected function _getCaseOutput(array $case, Mage_Catalog_Model_Product $product): mixed
    {
        $outputType = $case['output_type'] ?? self::OUTPUT_TYPE_STATIC;
        $outputValue = $case['output_value'];
        $outputAttribute = $case['output_attribute'];
        $combinedPosition = $case['combined_position'] ?? self::COMBINED_POSITION_PREFIX;

        return match ($outputType) {
            self::OUTPUT_TYPE_STATIC => $outputValue,
            self::OUTPUT_TYPE_ATTRIBUTE => $this->_getProductAttributeValue($product, $outputAttribute),
            self::OUTPUT_TYPE_COMBINED => $this->_getCombinedOutput(
                $product,
                $outputValue,
                $outputAttribute,
                $combinedPosition,
            ),
            default => null,
        };
    }

    /**
     * Get product attribute value (including special attributes)
     */
    protected function _getProductAttributeValue(Mage_Catalog_Model_Product $product, ?string $attributeCode): mixed
    {
        if (!$attributeCode) {
            return null;
        }

        // Handle special attributes
        if ($attributeCode === 'qty') {
            $stockItem = $product->getStockItem();
            if (!$stockItem) {
                $stockItem = Mage::getModel('cataloginventory/stock_item');
                $stockItem->loadByProduct($product);
            }
            return $stockItem->getQty();
        }

        if ($attributeCode === 'is_in_stock') {
            return Mage::helper('cataloginventory')->isInStock($product) ? '1' : '0';
        }

        if ($attributeCode === '_sale_price') {
            // The Current Price transformer compares at two decimals too
            $finalPrice = round((float) $product->getFinalPrice(), 2);
            return $finalPrice > 0 && $finalPrice < round((float) $product->getPrice(), 2)
                ? number_format($finalPrice, 2, '.', '')
                : '';
        }

        return $product->getData($attributeCode);
    }

    /**
     * Get combined output (prefix or suffix + attribute)
     */
    protected function _getCombinedOutput(
        Mage_Catalog_Model_Product $product,
        ?string $staticValue,
        ?string $attributeCode,
        string $position,
    ): string {
        $attrValue = (string) $this->_getProductAttributeValue($product, $attributeCode);
        $staticValue = (string) $staticValue;

        return $position === self::COMBINED_POSITION_PREFIX
            ? $staticValue . $attrValue
            : $attrValue . $staticValue;
    }

    public function getName(): ?string
    {
        $value = $this->getData('name');
        return $value === null ? null : (string) $value;
    }

    public function setName(?string $value): static
    {
        return $this->setData('name', $value);
    }

    public function getCode(): ?string
    {
        $value = $this->getData('code');
        return $value === null ? null : (string) $value;
    }

    public function setCode(?string $value): static
    {
        return $this->setData('code', $value);
    }

    public function getDescription(): ?string
    {
        $value = $this->getData('description');
        return $value === null ? null : (string) $value;
    }

    public function setDescription(?string $value): static
    {
        return $this->setData('description', $value);
    }

    public function getIsEnabled(): ?int
    {
        $value = $this->getData('is_enabled');
        return $value === null ? null : (int) $value;
    }

    public function setIsEnabled(?int $value): static
    {
        return $this->setData('is_enabled', $value);
    }

    public function getSortOrder(): ?int
    {
        $value = $this->getData('sort_order');
        return $value === null ? null : (int) $value;
    }

    public function setSortOrder(?int $value): static
    {
        return $this->setData('sort_order', $value);
    }

    public function getUpdatedAt(): ?string
    {
        $value = $this->getData('updated_at');
        return $value === null ? null : (string) $value;
    }

}
