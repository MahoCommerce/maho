<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 * @phpstan-import-type AttributeSetInfo from Mage_Eav_Model_Entity_Attribute_Abstract
 */
class Mage_Eav_Model_Config
{
    /**
     * Cache key for storing:
     * - EAV entities
     * - EAV attributes
     * - EAV attribute extension table data
     */
    public const string EAV_DATA_CACHE = 'EAV_DATA_CACHE';

    public const string ENTITIES_CACHE_ID = 'EAV_ENTITY_TYPES';

    public const array NUMERIC_ATTRIBUTE_COLUMNS = [
        // from table eav_attribute
        'attribute_id',
        'entity_type_id',
        'is_required',
        'is_user_defined',
        'is_unique',
    ];

    /**
     * @var array<int|string, bool>
     */
    protected array $_storeInitialized = [];

    /**
     * @var Mage_Eav_Model_Entity_Type[]|null
     */
    protected ?array $_entityTypes = null;

    /**
     * @var Mage_Eav_Model_Entity_Type[]|null
     */
    protected ?array $_entityTypeByCode = null;

    /**
     * @var Mage_Eav_Model_Entity_Attribute_Abstract[][][]|mixed[][][]|null
     */
    protected ?array $_entityTypeAttributes = null;

    /**
     * @var Mage_Eav_Model_Entity_Attribute_Abstract[][][]|null
     */
    protected ?array $_entityTypeAttributeIdByCode = null;

    /**
     * Attribute set relation information. Structure:
     * <br>
     * [
     *  int attribute_id => [
     *      int set_id => [
     *          int group_id,
     *          int group_sort,
     *          int sort,
     *      ]
     * ]
     * @var array<int|string, AttributeSetInfo>|null
     */
    protected ?array $_attributeSetInfo = null;

    /**
     * Special local cache for default attributes to avoid re-hydrating them
     * @var Mage_Eav_Model_Entity_Attribute_Abstract[][][]|false[][][]
     */
    protected array $_defaultAttributes = [];

    /**
     * Cache flag
     */
    protected ?bool $_isCacheEnabled = null;

    protected int|false|null $_currentStoreId = null;


    /**
     * Reset object state
     */
    public function clear(): static
    {
        $this->_storeInitialized = [];
        $this->_entityTypes = null;
        $this->_entityTypeByCode = null;
        $this->_entityTypeAttributes = null;
        $this->_entityTypeAttributeIdByCode = null;
        $this->_attributeSetInfo = null;
        $this->_defaultAttributes = [];

        Mage::app()->cleanCache([self::ENTITIES_CACHE_ID]);

        return $this;
    }

    public function setCurrentStoreId(int|false|null $storeId): void
    {
        $this->_currentStoreId = $storeId;
    }

    /**
     * @throws Mage_Core_Model_Store_Exception
     */
    protected function _storeId(): ?int
    {
        if (isset($this->_currentStoreId) && $this->_currentStoreId !== false) {
            return $this->_currentStoreId;
        }
        return Mage::app()->getStore()->getId();
    }

    /**
     * @throws Exception
     */
    protected function _initializeStore(?int $storeId = null): void
    {
        if ($storeId === null) {
            $storeId = $this->_storeId();
        } else {
            // ensure store id is consistent
            $storeId = (int) $storeId;
        }
        if (isset($this->_storeInitialized[$storeId]) && $this->_storeInitialized[$storeId]) {
            return;
        }

        \Maho\Profiler::start('EAV: ' . __METHOD__);

        if ($this->_isCacheEnabled() && $this->_loadFromCache($storeId)) {
            $this->_storeInitialized[$storeId] = true;
            \Maho\Profiler::stop('EAV: ' . __METHOD__);
            return;
        }

        if (empty($this->_entityTypes)) {
            $this->_loadEntityTypes();
            $this->_loadAttributeSetInfo();
        }

        // load each entity attributes for given storeId
        if (empty($this->_entityTypeAttributes[$storeId])) {
            $this->_entityTypeAttributes[$storeId] = [];
            foreach ($this->_entityTypes as $entityType) {
                $this->_loadEntityAttributes($entityType, $storeId);
            }
        }

        if ($this->_isCacheEnabled()) {
            $this->_saveToCache($storeId);
        }

        $this->_storeInitialized[$storeId] = true;

        \Maho\Profiler::stop('EAV: ' . __METHOD__);
    }

    /**
     * @throws Exception
     */
    protected function _loadEntityTypes(): void
    {
        // load entity types
        $this->_entityTypes = [];
        $this->_entityTypeByCode = [];
        $entityTypeCollection = Mage::getResourceModel('eav/entity_type_collection');

        /** @var Mage_Eav_Model_Entity_Type $entityType */
        foreach ($entityTypeCollection as $entityType) {
            // Ensure eav entity type model class is defined, otherwise skip processing it.
            // This check prevents leftover eav_entity_type entries from disabled/removed modules creating errors and
            // is necessary because the entire EAV model is now loaded eagerly for performance optimization.
            // getEntity() uses the resource model, so a type whose entity model is a resource only is valid too.
            $entityModelClass = $entityType['entity_model'];
            $fqEntityModelClass = Mage::getConfig()->getModelClassName($entityModelClass);
            $fqEntityResourceClass = Mage::getConfig()->getResourceModelClassName($entityModelClass);
            if (!class_exists($fqEntityModelClass) && !($fqEntityResourceClass && class_exists($fqEntityResourceClass))) {
                if (Mage::getIsDeveloperMode()) {
                    //throw new Exception('Failed loading of eav entity type because it does not exist: ' . $entityModelClass);
                } else {
                    Mage::log('Skipped loading of eav entity type because it does not exist: ' . $entityModelClass);
                }
                continue;
            }

            $this->_entityTypes[$entityType->getId()] = $entityType;
            $this->_entityTypeByCode[$entityType->getEntityTypeCode()] = $entityType;
        }
    }

    /**
     * @throws Exception
     */
    protected function _loadEntityAttributes(Mage_Eav_Model_Entity_Type $entityType, ?int $storeId): void
    {
        // preload attributes in array form to avoid instantiating
        // models for every attribute even if it is never accessed
        $collection = $entityType->newAttributeCollection()
            ->addStoreLabel($storeId);

        // if collection supports per-website values, set website id
        if ($collection instanceof Mage_Eav_Model_Resource_Attribute_Collection) {
            $websiteId = Mage::app()->getStore($storeId)->getWebsiteId();
            $collection->setWebsite($websiteId);
        }

        $entityAttributes = $collection->getData();

        $this->_entityTypeAttributes[$storeId][$entityType->getId()] = [];
        $attributeCodes = [];

        foreach ($entityAttributes as $entityAttributeData) {
            $attributeId = $entityAttributeData['attribute_id'];
            $attributeCode = (string) $entityAttributeData['attribute_code'];
            if ($attributeCode === '') {
                Mage::log(sprintf(
                    'EAV attribute %s of entity type %s has no attribute code. Maho ignores it. Run "./maho health-check" for the fix.',
                    $attributeId,
                    $entityType->getEntityTypeCode(),
                ), Mage::LOG_WARNING);
                continue;
            }

            // workaround for newAttributeCollection()->getData() returning all columns as string
            foreach (self::NUMERIC_ATTRIBUTE_COLUMNS as $key) {
                if (!isset($entityAttributeData[$key])) {
                    continue;
                }
                $entityAttributeData[$key] = (int) $entityAttributeData[$key];
            }

            $this->_entityTypeAttributes[$storeId][$entityType->getId()][$attributeId] = $entityAttributeData;
            $this->_entityTypeAttributeIdByCode[$storeId][$entityType->getId()][$attributeCode] = $attributeId;
            $attributeCodes[] = $attributeCode;
        }

        $entityType->setAttributeCodes($attributeCodes);
    }

    /**
     * @param $storeId
     * @throws Exception
     */
    protected function _loadAttributeSetInfo(): void
    {
        $this->_attributeSetInfo = Mage::getResourceModel('eav/entity_attribute_set')->getSetInfo();
    }

    /**
     * @return bool true if successfully loaded from cache, false otherwise
     * @throws Exception
     */
    protected function _loadFromCache(?int $storeId): bool
    {
        \Maho\Profiler::start('EAV: ' . __METHOD__);

        $cacheData = Mage::app()->loadCache(self::ENTITIES_CACHE_ID . '_' . $storeId);
        if ($cacheData === false) {
            \Maho\Profiler::stop('EAV: ' . __METHOD__);
            return false;
        }
        $cacheData = unserialize($cacheData, ['allowed_classes' => false]);

        $this->_entityTypes = [];
        $this->_entityTypeByCode = [];
        foreach ($cacheData['_entityTypes'] as $entityTypeData) {
            $entityType = Mage::getModel('eav/entity_type')
                ->setData($entityTypeData);
            $this->_entityTypes[$entityType->getId()] = $entityType;
            $this->_entityTypeByCode[$entityType->getEntityTypeCode()] = $entityType;
        }

        $this->_entityTypeAttributes[$storeId] = [];
        foreach ($cacheData['_entityTypeAttributes'] as $entityTypeId => $entityTypeAttributes) {
            foreach ($entityTypeAttributes as $attributeData) {
                $attributeId = $attributeData['attribute_id'];
                $attributeCode = (string) ($attributeData['attribute_code'] ?? '');
                if ($attributeCode === '') {
                    continue;
                }
                $this->_entityTypeAttributes[$storeId][$entityTypeId][$attributeId] = $attributeData;
                $this->_entityTypeAttributeIdByCode[$storeId][$entityTypeId][$attributeCode] = $attributeId;
            }
        }

        $this->_attributeSetInfo = $cacheData['_attributeSetInfo'];

        \Maho\Profiler::stop('EAV: ' . __METHOD__);
        return true;
    }

    protected function _saveToCache(?int $storeId): void
    {
        $cacheData = [
            '_entityTypes' => [],
            '_entityTypeAttributes' => [],
            '_attributeSetInfo' => $this->_attributeSetInfo,
        ];

        foreach ($this->_entityTypes as $entityType) {
            $cacheData['_entityTypes'][$entityType->getId()] = $entityType->getData();
        }

        foreach ($this->_entityTypeAttributes[$storeId] as $entityTypeId => $attributes) {
            $cacheData['_entityTypeAttributes'][$entityTypeId] = [];
            foreach ($attributes as $attribute) {
                $attributeId = is_array($attribute) ? $attribute['attribute_id'] : $attribute->getId();
                $attributeData = is_array($attribute) ? $attribute : $attribute->getData();
                $cacheData['_entityTypeAttributes'][$entityTypeId][$attributeId] = $attributeData;
            }
        }

        Mage::app()->saveCache(
            serialize($cacheData),
            self::ENTITIES_CACHE_ID . '_' . $storeId,
            ['eav', self::ENTITIES_CACHE_ID, Mage_Eav_Model_Entity_Attribute::CACHE_TAG],
        );
    }

    /**
     * Check EAV cache availability
     */
    protected function _isCacheEnabled(): bool
    {
        $this->_isCacheEnabled ??= Mage::app()->useCache('eav');
        return $this->_isCacheEnabled;
    }

    /**
     * Create model instance from array
     *
     * @param array<string, DbValue|AttributeSetInfo> $attributeData The row of the attribute and of its additional table, with the attribute_set_info that the collection adds
     * @throws Mage_Core_Exception
     */
    protected function _hydrateAttribute(array $attributeData): Mage_Eav_Model_Entity_Attribute_Abstract|false
    {
        $entityType = $this->getEntityType($attributeData['entity_type_id']);
        if (!empty($attributeData['attribute_model'])) {
            $model = $attributeData['attribute_model'];
        } else {
            $model = $entityType->getAttributeModel();
        }
        /** @var Mage_Eav_Model_Entity_Attribute_Abstract|false $attribute */
        $attribute = Mage::getModel($model);
        if ($attribute) {
            $attribute->setData($attributeData);

            $entity = $entityType->getEntity();
            if (in_array($attribute->getAttributeCode(), $entity->getDefaultAttributes())
            ) {
                $attribute
                    ->setBackendType(Mage_Eav_Model_Entity_Attribute_Abstract::TYPE_STATIC)
                    ->setIsGlobal(1);
            }
            $attribute
                ->setEntityType($entityType)
                ->setEntityTypeId($entityType->getEntityTypeId());
        }

        return $attribute;
    }

    /**
     * Get entity type object by entity type code/identifier
     *
     * @throws Mage_Core_Exception
     * @throws Exception
     */
    public function getEntityType(Mage_Eav_Model_Entity_Type|int|string|null $code, ?string $field = null): Mage_Eav_Model_Entity_Type
    {
        if ($code instanceof Mage_Eav_Model_Entity_Type) {
            return $code;
        }

        // initialize entity type cache
        if (!isset($this->_entityTypes)) {
            $this->_initializeStore();
        }

        // lookup by id
        if (empty($field) && is_numeric($code)) {
            if (isset($this->_entityTypes[$code])) {
                return $this->_entityTypes[$code];
            }
            Mage::throwException('Invalid entity type: ' . $code);
        }

        // lookup by code
        if (empty($field) || $field === 'entity_type_code') {
            if (isset($this->_entityTypeByCode[$code])) {
                return $this->_entityTypeByCode[$code];
            }
            Mage::throwException('Invalid entity type: ' . $code);
        }

        // lookup by other field
        foreach ($this->_entityTypes as $entityType) {
            if ($entityType->getData($field) == $code) {
                return $entityType;
            }
        }

        Mage::throwException('Failed to find entity eav/entity_type for ' . $field . '=' . $code);
    }

    /**
     * Default attributes are loaded only on getAttribute(...) call to avoid infinite loading loop between
     * Entity_Type->getEntity() which itself requires this class and re-triggers loading.
     */
    protected function _getDefaultAttributeIfExists(Mage_Eav_Model_Entity_Type $entityType, ?string $attributeCode, ?int $storeId): Mage_Eav_Model_Entity_Attribute_Abstract|false
    {
        if (isset($this->_defaultAttributes[$storeId][$entityType->getId()][$attributeCode])) {
            return $this->_defaultAttributes[$storeId][$entityType->getId()][$attributeCode];
        }

        $entity = $entityType->getEntity();
        if (in_array($attributeCode, $entity->getDefaultAttributes())
        ) {
            $attributeData = [
                'entity_type_id' => $entityType->getId(),
                'attribute_code' => $attributeCode,
            ];
            $attribute = $this->_hydrateAttribute($attributeData);
            $this->_defaultAttributes[$storeId][$entityType->getId()][$attributeCode] = $attribute;
            return $attribute;
        }

        // cache a miss as well
        $this->_defaultAttributes[$storeId][$entityType->getId()][$attributeCode] = false;
        return false;
    }

    /**
     * Get attribute by code for entity type
     *
     * @throws Mage_Core_Exception
     * @throws Exception
     */
    public function getAttribute(Mage_Eav_Model_Entity_Type|int|string|null $entityType, Mage_Eav_Model_Entity_Attribute_Abstract|int|string|false|null $code, ?int $storeId = null): Mage_Eav_Model_Entity_Attribute_Abstract|false
    {
        if ($code instanceof Mage_Eav_Model_Entity_Attribute_Abstract) {
            return $code;
        }

        if ($code === null) {
            return false;
        }

        $storeId ??= $this->_storeId();
        $this->_initializeStore($storeId);
        $entityType = $this->getEntityType($entityType);

        // lookup id by code
        if (!is_numeric($code) && isset($this->_entityTypeAttributeIdByCode[$storeId][$entityType->getId()][$code])) {
            $code = $this->_entityTypeAttributeIdByCode[$storeId][$entityType->getId()][$code];
        }

        // get model
        if (isset($this->_entityTypeAttributes[$storeId][$entityType->getId()][$code])) {
            $attributeData = $this->_entityTypeAttributes[$storeId][$entityType->getId()][$code];
            if (is_array($attributeData)) {
                $attribute = $this->_hydrateAttribute($attributeData);
                $this->_entityTypeAttributes[$storeId][$entityType->getId()][$attribute->getId()] = $attribute;
            } else {
                $attribute = $attributeData;
            }
        } else {
            $attribute = $this->_getDefaultAttributeIfExists($entityType, (string) $code, $storeId);
        }

        // return an empty model to avoid breaking compatibility
        if (!$attribute) {
            $attribute = $this->_hydrateAttribute(['entity_type_id' => $entityType->getId()]);
        }

        return $attribute;
    }

    /**
     * @return Mage_Eav_Model_Entity_Attribute_Abstract[]
     * @throws Mage_Core_Exception
     */
    public function getAttributes(Mage_Eav_Model_Entity_Type|string $entityType): array
    {
        \Maho\Profiler::start('EAV: ' . __METHOD__);

        $entityType = $this->getEntityType($entityType);
        $attributes = [];
        $storeId = $this->_storeId();
        // Ensure the per-store attribute index is loaded (getAttribute() does the same). Without
        // this, a caller in a context that has not yet initialized the store — e.g. an API request
        // whose first EAV access is getAttributes() — hits array_keys(null) below.
        $this->_initializeStore($storeId);
        // need to access attributes to ensure they are hydrated and initialized
        foreach (array_keys($this->_entityTypeAttributes[$storeId][$entityType->getId()] ?? []) as $attributeId) {
            $attributes[] = $this->getAttribute($entityType, $attributeId, $storeId);
        }

        \Maho\Profiler::stop('EAV: ' . __METHOD__);

        return $attributes;
    }

    /**
     * Get codes of all entity type attributes
     *
     * $entityType is the entity type, its code or its ID, as getEntityType() takes it.
     *
     * @return list<string>
     * @throws Mage_Core_Exception
     * @throws Exception
     */
    public function getEntityAttributeCodes(Mage_Eav_Model_Entity_Type|string|int $entityType, ?\Maho\DataObject $object = null): array
    {
        $entityType = $this->getEntityType($entityType);
        $attributeSetId = (int) ($object?->getAttributeSetId() ?: 0);

        // Technically store id is irrelevant for attribute sets, they are the same in all store scopes.
        // Use current store id when not specified to avoid loading two store-scope attribute data sets from cache
        $storeId = $object?->getStoreId() ? (int) $object->getStoreId() : $this->_storeId();
        $this->_initializeStore($storeId);

        if ($attributeSetId) {
            $attributeIds = $this->getAttributeSetAttributeIds($attributeSetId);
            $attributeCodes = [];
            foreach ($attributeIds as $attributeId) {
                $attribute = $this->getAttribute($entityType, $attributeId, $storeId);
                // need to verify attribute actually exists to avoid problems
                // with deleted attributes that left behind some remnants
                if ($attribute && (string) $attribute->getAttributeCode() !== '') {
                    $attributeCodes[] = $attribute->getAttributeCode();
                }
            }
            return $attributeCodes;
        }
        return isset($this->_entityTypeAttributeIdByCode[$storeId][$entityType->getId()])
            ? array_keys($this->_entityTypeAttributeIdByCode[$storeId][$entityType->getId()])
            : [];
    }

    /**
     * @param int|int[] $attributeSetId
     * @return int[]
     */
    public function getAttributeSetAttributeIds(array|int $attributeSetId): array
    {
        if (!is_array($attributeSetId)) {
            $attributeSetId = [$attributeSetId];
        }

        $attributes = [];

        foreach ($attributeSetId as $setId) {
            foreach ($this->_attributeSetInfo as $attributeId => $sets) {
                if (isset($sets[$setId])) {
                    $attributes[$attributeId] = true;
                }
            }
        }

        return array_keys($attributes);
    }

    /**
     * Return first attribute sorting information found for a given list of attribute sets
     * @param int|int[] $attributeSetIds
     * @return false|array{group_id: DbValue, group_sort: DbValue, sort: DbValue}
     */
    public function getAttributeSetGroupInfo(int $attributeId, array|int $attributeSetIds): array|false
    {
        if (!is_array($attributeSetIds)) {
            $attributeSetIds = [$attributeSetIds];
        }

        foreach ($attributeSetIds as $attributeSetId) {
            if (isset($this->_attributeSetInfo[$attributeId][$attributeSetId])) {
                return $this->_attributeSetInfo[$attributeId][$attributeSetId];
            }
        }

        return false;
    }
}
