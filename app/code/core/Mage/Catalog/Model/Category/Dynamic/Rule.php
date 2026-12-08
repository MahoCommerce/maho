<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * @phpstan-import-type ConditionArray from Mage_Rule_Model_Condition_Abstract
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Catalog_Model_Category_Dynamic_Rule extends Mage_Rule_Model_Abstract
{
    /** Matched products go into the category as they are. */
    public const string PARENT_RESOLUTION_NONE = 'none';

    /** Matched products are swapped for their parents; matched products without a parent stay. */
    public const string PARENT_RESOLUTION_KEEP_ORPHANS = 'keep_orphans';

    /** Matched products are swapped for their parents; matched simples without a parent are dropped. */
    public const string PARENT_RESOLUTION_DISCARD_ORPHANS = 'discard_orphans';

    /**
     * @var list<int>|null the IDs of the products that match the rule
     */
    protected ?array $_productIds = null;

    /**
     * @var list<int>|null the IDs of the products that the rule validates, all products when empty or null
     */
    protected ?array $_productsFilter = null;
    protected ?Mage_Catalog_Model_Category $_category = null;

    /**
     * Options for the "When products match" rule setting.
     *
     * @return array<string, string> the labels, by option value
     */
    public static function getParentResolutionOptions(): array
    {
        return [
            self::PARENT_RESOLUTION_NONE => Mage::helper('catalog')->__('Do not replace'),
            self::PARENT_RESOLUTION_KEEP_ORPHANS => Mage::helper('catalog')->__('Replace with parent products, keep products that have no parent'),
            self::PARENT_RESOLUTION_DISCARD_ORPHANS => Mage::helper('catalog')->__('Replace with parent products, discard products that have no parent'),
        ];
    }

    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->_init('catalog/category_dynamic_rule');
        $this->setIdFieldName('rule_id');
    }

    #[\Override]
    public function getConditions(): Mage_Rule_Model_Condition_Combine
    {
        if (!$this->_conditions) {
            $combine = $this->getConditionsInstance();
            $this->_resetConditions($combine);

            if ($this->getConditionsSerialized()) {
                $conditions = $this->_decodeRuleData($this->getConditionsSerialized(), 'conditions_serialized');
                if (is_array($conditions) && !empty($conditions)) {
                    $combine->setConditions([])->loadArray($conditions);
                }
            }
        }

        return $this->_conditions;
    }

    #[\Override]
    protected function _resetConditions(?Mage_Rule_Model_Condition_Combine $conditions = null): self
    {
        $conditions ??= $this->getConditionsInstance();
        $conditions->setRule($this)->setId('1')->setPrefix('conditions');
        $this->setConditions($conditions);

        return $this;
    }

    #[\Override]
    public function getConditionsInstance(): Mage_Catalog_Model_Rule_Condition_Combine
    {
        return Mage::getModel('catalog/category_dynamic_rule_condition_combine');
    }

    #[\Override]
    public function getActionsInstance(): Mage_Rule_Model_Action_Collection
    {
        return Mage::getModel('rule/action_collection');
    }

    #[\Override]
    protected function _beforeSave(): static
    {
        // loadPost() writes every posted key straight onto the model, so the column is normalised here
        // rather than at the call site: whichever path set it, only a known option reaches the table
        if (!array_key_exists((string) $this->getParentResolution(), self::getParentResolutionOptions())) {
            $this->setParentResolution(self::PARENT_RESOLUTION_NONE);
        }

        // Encode conditions as JSON
        try {
            $this->setConditionsSerialized(Mage::helper('core')->jsonEncode($this->getConditions()->asArray()));
        } catch (\JsonException $e) {
            Mage::logException($e);
            throw $e;
        }
        $this->unsConditions();

        parent::_beforeSave();
        return $this;
    }

    #[\Override]
    public function setConditions(Mage_Rule_Model_Condition_Combine $conditions): self
    {
        $this->_conditions = $conditions;
        return $this;
    }

    #[\Override]
    public function loadPost(array $arr): self
    {
        $arr = $this->_convertFlatToRecursive($arr);
        if (isset($arr['conditions'])) {
            $this->getConditions()->loadArray($arr['conditions'][1]);
        }
        return $this;
    }

    /**
     * @param list<string> $arrAttributes
     * @return array{conditions: ConditionArray}
     */
    public function asArray(array $arrAttributes = []): array
    {
        $out = [];
        $out['conditions'] = $this->getConditions()->asArray();

        return $out;
    }

    /**
     * @param array{conditions?: ConditionArray} $rule
     */
    public function loadArray(array $rule): self
    {
        if (!empty($rule['conditions'])) {
            $this->getConditions()->loadArray($rule['conditions']);
        }
        return $this;
    }

    #[\Override]
    protected function _afterLoad(): static
    {
        parent::_afterLoad();

        // Initialize conditions from serialized data
        if ($this->getConditionsSerialized()) {
            $conditions = $this->_decodeRuleData($this->getConditionsSerialized(), 'conditions_serialized');
            if (is_array($conditions) && !empty($conditions)) {
                // Reset and reload conditions
                $this->_conditions = $this->getConditionsInstance();
                $this->_conditions->setRule($this)->setId('1')->setPrefix('conditions');
                $this->_conditions->setConditions([])->loadArray($conditions);
            }
        }

        return $this;
    }

    #[\Override]
    public function validate(\Maho\DataObject $object): bool
    {
        $conditions = $this->getConditions();
        if (!$conditions->getConditions()) {
            // No conditions means NO match, not ALL match
            return false;
        }

        return $conditions->validate($object);
    }

    /**
     * @return list<int>
     */
    public function getMatchingProductIds(): array
    {
        if ($this->_productIds === null) {
            $this->_productIds = [];
            $this->setCollectedAttributes([]);

            // Check if we have conditions
            $conditions = $this->getConditions();
            if (!$conditions->getConditions()) {
                return $this->_productIds;
            }

            /** @var Mage_Catalog_Model_Resource_Product_Collection $productCollection */
            $productCollection = Mage::getResourceModel('catalog/product_collection');

            if ($this->_productsFilter) {
                $productCollection->addIdFilter($this->_productsFilter);
            }

            $this->getConditions()->collectValidatedAttributes($productCollection);

            Mage::getSingleton('core/resource_iterator')->walk(
                $productCollection->getSelect(),
                [$this->callbackValidateProduct(...)],
                [
                    'attributes' => $this->getCollectedAttributes(),
                    'product'    => Mage::getModel('catalog/product'),
                ],
            );
        }

        return $this->_productIds;
    }

    /**
     * Product IDs this rule wants in the category: the matched products, after parent resolution.
     *
     * @return list<int>
     */
    public function getResolvedProductIds(): array
    {
        return $this->resolveParents($this->getMatchingProductIds());
    }

    /**
     * Map matched products onto the products that should actually be assigned.
     *
     * A matched product with parents contributes every one of its parents (a simple can belong to more
     * than one configurable). A matched product with no parent is kept when the rule keeps orphans, and
     * also when it is composite itself: a configurable that matched the rule directly is parentless by
     * nature and is never what "discard orphans" is aimed at.
     *
     * @param list<int> $productIds
     * @return list<int>
     */
    public function resolveParents(array $productIds): array
    {
        $mode = $this->getParentResolution() ?: self::PARENT_RESOLUTION_NONE;
        if ($mode === self::PARENT_RESOLUTION_NONE || empty($productIds)) {
            return $productIds;
        }

        /** @var Mage_Catalog_Model_Resource_Category_Dynamic_Rule $resource */
        $resource = $this->getResource();
        $parentsByChild = $resource->getParentIdsByChildIds($productIds);

        $orphans = array_values(array_diff($productIds, array_keys($parentsByChild)));
        $keepOrphans = $mode !== self::PARENT_RESOLUTION_DISCARD_ORPHANS;
        $composites = $keepOrphans || empty($orphans) ? [] : $resource->getCompositeProductIds($orphans);

        // Keys dedupe two matched children that share a parent
        $resolved = [];
        foreach ($productIds as $productId) {
            if (isset($parentsByChild[$productId])) {
                foreach ($parentsByChild[$productId] as $parentId) {
                    $resolved[$parentId] = true;
                }
            } elseif ($keepOrphans || in_array($productId, $composites)) {
                $resolved[$productId] = true;
            }
        }

        return array_keys($resolved);
    }

    /**
     * @param array{attributes: array<string, bool>|null, product: Mage_Catalog_Model_Product, row: array<string, DbValue>, idx: int} $args the arguments of the resource iterator: the row is a product of the collection
     */
    public function callbackValidateProduct(array $args): void
    {
        $product = clone $args['product'];
        $product->setData($args['row']);

        if ($this->validate($product)) {
            $this->_productIds[] = (int) $product->getId();
        }
    }

    /**
     * @param list<int> $productIds
     */
    public function setProductsFilter(array $productIds): self
    {
        $this->_productsFilter = $productIds;
        return $this;
    }

    public function getCategory(): ?Mage_Catalog_Model_Category
    {
        if (!$this->_category && $this->getCategoryId()) {
            $this->_category = Mage::getModel('catalog/category')->load($this->getCategoryId());
        }
        return $this->_category;
    }

    public function setCategory(Mage_Catalog_Model_Category $category): self
    {
        $this->_category = $category;
        if ($category->getId()) {
            $this->setCategoryId($category->getId());
        }
        return $this;
    }

    public function getCategoryId(): ?int
    {
        $value = $this->getData('category_id');
        return $value === null ? null : (int) $value;
    }

    public function setCategoryId(?int $value): static
    {
        return $this->setData('category_id', $value);
    }

    public function getIsActive(): ?bool
    {
        $value = $this->getData('is_active');
        return $value === null ? null : (bool) $value;
    }

    public function setIsActive(?bool $value = true): static
    {
        return $this->setData('is_active', $value);
    }

    public function getParentResolution(): ?string
    {
        $value = $this->getData('parent_resolution');
        return $value === null ? null : (string) $value;
    }

    public function setParentResolution(?string $value): static
    {
        return $this->setData('parent_resolution', $value);
    }

    public function getRuleId(): ?int
    {
        $value = $this->getData('rule_id');
        return $value === null ? null : (int) $value;
    }

    public function setRuleId(?int $value): static
    {
        return $this->setData('rule_id', $value);
    }

    public function getUpdatedAt(): ?string
    {
        $value = $this->getData('updated_at');
        return $value === null ? null : (string) $value;
    }

}
