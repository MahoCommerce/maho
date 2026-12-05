<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_ImportExport
 */

declare(strict_types=1);

/**
 * @phpstan-import-type ExportResult from Mage_ImportExport_Model_Export_Entity_Abstract
 */
class Mage_ImportExport_Model_Export_Entity_Category extends Mage_ImportExport_Model_Export_Entity_Abstract
{
    /**
     * Permanent column names.
     *
     * Names that begins with underscore is not an attribute. This name convention is for
     * to avoid interference with same attribute name.
     */
    public const string COL_STORE = '_store';
    public const string COL_ROOT = '_root';
    public const string COL_PATH = '_path';
    public const string COL_CATEGORY_ID = 'category_id';
    public const string COL_PARENT_ID = 'parent_id';
    public const string COL_ATTRIBUTE_SET = '_attribute_set';

    /**
     * Category parent relationships cache.
     *
     * @var array<int, int>
     */
    protected array $_categoryParents = [];

    /**
     * Attributes that should use value index instead of label
     *
     * @var list<string>
     */
    #[\Override]
    protected $_indexValueAttributes = ['display_mode'];

    /**
     * Attribute code to ID mapping for faster lookups.
     *
     * @var array<string, int>
     */
    protected array $_attributeCodeToId = [];

    /**
     * Preloaded category attribute data by store.
     *
     * @var array<int, array<string, array<int, string|int|float|null>>>
     */
    protected array $_categoryAttributeData = [];

    protected Mage_ImportExport_Model_Category_KeyMap $_keyMap;

    /**
     * Disabled attributes for export.
     *
     * @var list<string>
     */
    #[\Override]
    protected $_disabledAttrs = [
        'all_children',
        'children',
        'children_count',
        'level',
        'path',
        'path_in_store',
        'position',
        'url_path',  // Also disable url_path since we have category_path
    ];

    /**
     * Permanent attributes.
     *
     * @var list<string>
     */
    #[\Override]
    protected $_permanentAttributes = [self::COL_CATEGORY_ID, self::COL_PARENT_ID];

    /**
     * Constructor.
     */
    public function __construct()
    {
        parent::__construct();

        $this->_initStores()
             ->_initWebsites()
             ->_initBooleanAttributes()
             ->_initAttrValues();

        $this->_initLandingPageIdentifiers()
             ->_initCategoryParents()
             ->_initAttributeMapping();
        $this->_keyMap = new Mage_ImportExport_Model_Category_KeyMap();
    }

    /**
     * Write a landing page as the identifier of its CMS block, so the file works on another install.
     */
    protected function _initLandingPageIdentifiers(): self
    {
        $this->_attributeValues['landing_page'] = [];
        foreach (Mage::getResourceModel('cms/block_collection') as $block) {
            $this->_attributeValues['landing_page'][$block->getId()] = $block->getIdentifier();
        }
        return $this;
    }

    /**
     * Initialize category parent relationships.
     *
     * @return $this
     */
    protected function _initCategoryParents(): self
    {
        /** @var Mage_Catalog_Model_Resource_Category_Collection $collection */
        $collection = Mage::getResourceModel('catalog/category_collection');
        $collection->addAttributeToFilter('level', ['gt' => 0])
                   ->load();

        foreach ($collection as $category) {
            /** @var Mage_Catalog_Model_Category $category */
            $this->_categoryParents[$category->getId()] = $category->getParentId();
        }

        return $this;
    }

    /**
     * Initialize attribute code to ID mapping for faster lookups.
     *
     * @return $this
     */
    protected function _initAttributeMapping(): self
    {
        foreach ($this->getAttributeCollection() as $attribute) {
            $this->_attributeCodeToId[$attribute->getAttributeCode()] = (int) $attribute->getAttributeId();
        }

        return $this;
    }

    /**
     * Initialize boolean attributes that should export values instead of labels
     *
     * @return $this
     */
    protected function _initBooleanAttributes(): self
    {
        foreach ($this->getAttributeCollection() as $attribute) {
            // Check if attribute uses boolean source model or has only Yes/No options
            if ($attribute->usesSource()) {
                $source = $attribute->getSource();
                $options = [];

                try {
                    foreach ($source->getAllOptions(false) as $option) {
                        $innerOptions = is_array($option['value']) ? $option['value'] : [$option];
                        foreach ($innerOptions as $innerOption) {
                            if ($innerOption['value'] !== '' && $innerOption['value'] !== null) {
                                $options[$innerOption['value']] = $innerOption['label'];
                            }
                        }
                    }

                    // If we have exactly 2 options with 0/1 values and Yes/No labels, treat as boolean
                    if (count($options) === 2
                        && ((isset($options['0'], $options['1'])
                          && (($options['0'] === 'No' && $options['1'] === 'Yes')
                           || ($options['0'] === 'Yes' && $options['1'] === 'No')))
                         || (isset($options[0], $options[1])
                          && (($options[0] === 'No' && $options[1] === 'Yes')
                           || ($options[0] === 'Yes' && $options[1] === 'No'))))) {
                        $this->_indexValueAttributes[] = $attribute->getAttributeCode();
                    }
                } catch (Exception) {
                    // Skip attributes that can't provide options
                    continue;
                }
            }
        }

        return $this;
    }

    /**
     * Export data and return temporary file.
     *
     * @return ExportResult
     */
    #[\Override]
    public function exportFile(): array
    {
        $writer = $this->getWriter();
        $validAttrCodes = $this->_getExportAttrCodes();

        $writer->setHeaderCols(array_merge(
            [self::COL_CATEGORY_ID, self::COL_PARENT_ID, self::COL_STORE, self::COL_ROOT, self::COL_PATH, self::COL_ATTRIBUTE_SET],
            $validAttrCodes,
        ));

        $this->_exportCategories();

        return [
            'rows'  => $this->_processedEntitiesCount,
            'value' => $writer->getContents(),
            'type'  => 'string',
        ];
    }

    /**
     * Export categories data.
     */
    protected function _exportCategories(): void
    {
        /** @var Mage_Catalog_Model_Resource_Category_Collection $collection */
        $collection = $this->_prepareEntityCollection(
            Mage::getResourceModel('catalog/category_collection'),
        );

        $collection->addAttributeToFilter('level', ['gt' => 0]) // Exclude root category
                   ->setOrder('level', 'ASC')
                   ->setOrder('position', 'ASC');

        $validAttrCodes = $this->_getExportAttrCodes();
        $writer = $this->getWriter();
        $defaultStoreId = Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID;
        $setNames = Mage::getResourceModel('eav/entity_attribute_set_collection')
            ->setEntityTypeFilter((int) Mage::getSingleton('eav/config')->getEntityType(Mage_Catalog_Model_Category::ENTITY)->getId())
            ->toOptionHash();

        // Get category IDs for batch processing
        $categoryIds = [];
        foreach ($collection as $category) {
            $categoryIds[] = (int) $category->getId();
        }

        // Preload all attribute data for all categories and stores
        $this->_preloadCategoryAttributeData($categoryIds, $validAttrCodes);

        foreach ($collection as $category) {
            /** @var Mage_Catalog_Model_Category $category */
            $categoryId = (int) $category->getId();
            $parentId = $this->_categoryParents[$categoryId] ?? $category->getParentId();
            [$rootName, $path] = $this->_keyMap->getKey($categoryId) ?? ['', ''];

            // Export default store data first
            $dataRow = [
                self::COL_CATEGORY_ID => (string) $categoryId,
                self::COL_PARENT_ID => (string) $parentId,
                self::COL_STORE => '',
                self::COL_ROOT => $rootName,
                self::COL_PATH => $path,
                self::COL_ATTRIBUTE_SET => (string) ($setNames[(int) $category->getAttributeSetId()] ?? ''),
            ];

            // Add attribute values for default store
            foreach ($validAttrCodes as $attrCode) {
                $attrValue = $this->_getCachedAttributeValue($categoryId, $attrCode, $defaultStoreId);

                if ($attrValue !== null && $attrValue !== '') {
                    if (isset($this->_attributeValues[$attrCode][$attrValue])) {
                        $attrValue = $this->_attributeValues[$attrCode][$attrValue];
                    }
                    $dataRow[$attrCode] = $attrValue;
                } else {
                    $dataRow[$attrCode] = '';
                }
            }

            $writer->writeRow($dataRow);

            // Export store-specific data if different from default
            foreach ($this->_storeIdToCode as $storeId => $storeCode) {
                if ($storeId == $defaultStoreId) {
                    continue; // Already exported default
                }

                $storeDataRow = [
                    self::COL_CATEGORY_ID => (string) $categoryId,
                    self::COL_PARENT_ID => (string) $parentId,
                    self::COL_STORE => $storeCode,
                    self::COL_ROOT => $rootName,
                    self::COL_PATH => $path,
                    self::COL_ATTRIBUTE_SET => '',
                ];

                $hasStoreSpecificData = false;

                // Add attribute values for this store
                foreach ($validAttrCodes as $attrCode) {
                    $storeValue = $this->_getCachedAttributeValue($categoryId, $attrCode, $storeId);
                    $defaultValue = $this->_getCachedAttributeValue($categoryId, $attrCode, $defaultStoreId);

                    // Only include if different from default
                    if ($storeValue !== null && $storeValue !== '' && $storeValue != $defaultValue) {
                        if (isset($this->_attributeValues[$attrCode][$storeValue])) {
                            $storeValue = $this->_attributeValues[$attrCode][$storeValue];
                        }
                        $storeDataRow[$attrCode] = $storeValue;
                        $hasStoreSpecificData = true;
                    } else {
                        $storeDataRow[$attrCode] = '';
                    }
                }

                // Only write store row if it has store-specific data
                if ($hasStoreSpecificData) {
                    $writer->writeRow($storeDataRow);
                }
            }

            $this->_processedEntitiesCount++;
        }
    }

    /**
     * Entity attributes collection getter.
     *
     * @return Mage_Catalog_Model_Resource_Category_Attribute_Collection
     */
    #[\Override]
    public function getAttributeCollection()
    {
        return Mage::getResourceModel('catalog/category_attribute_collection');
    }

    /**
     * EAV entity type code getter.
     */
    #[\Override]
    public function getEntityTypeCode(): string
    {
        return 'catalog_category';
    }

    /**
     * Refresh category paths after import or changes.
     *
     * @return $this
     */
    public function refreshCategoryParents(): self
    {
        $this->_categoryParents = [];
        $this->_initCategoryParents();
        return $this;
    }

    /**
     * Preload all category attribute data for batch processing.
     *
     * @param list<int> $categoryIds
     * @param list<string> $attrCodes
     */
    protected function _preloadCategoryAttributeData(array $categoryIds, array $attrCodes): void
    {
        if (empty($categoryIds) || empty($attrCodes)) {
            return;
        }

        $connection = Mage::getSingleton('core/resource')->getConnection('core_read');
        $resource = Mage::getSingleton('core/resource');

        // Group attributes by backend type to minimize queries
        $attributesByType = [];
        foreach ($this->getAttributeCollection() as $attribute) {
            $attrCode = $attribute->getAttributeCode();
            if (in_array($attrCode, $attrCodes)) {
                $backendType = $attribute->getBackendType();
                $attributesByType[$backendType][$attrCode] = $attribute->getAttributeId();
            }
        }

        // Load data for each backend type in bulk
        foreach ($attributesByType as $backendType => $attributes) {
            $tableName = 'catalog_category_entity_' . $backendType;
            $table = $resource->getTableName($tableName);
            $attributeIds = array_values($attributes);

            $select = $connection->select()
                ->from($table, ['entity_id', 'attribute_id', 'store_id', 'value'])
                ->where('entity_id IN (?)', $categoryIds)
                ->where('attribute_id IN (?)', $attributeIds);

            $data = $connection->fetchAll($select);

            // Organize data by category, attribute, and store
            foreach ($data as $row) {
                $categoryId = $row['entity_id'];
                $attributeId = $row['attribute_id'];
                $storeId = $row['store_id'];
                $value = $row['value'];

                // Find attribute code by ID
                $attrCode = array_search($attributeId, $attributes);
                if ($attrCode !== false) {
                    $this->_categoryAttributeData[$categoryId][$attrCode][$storeId] = $value;
                }
            }
        }
    }

    /**
     * Get cached attribute value with fallback logic.
     */
    protected function _getCachedAttributeValue(int $categoryId, string $attrCode, int $storeId): ?string
    {
        // Check for store-specific value
        if (isset($this->_categoryAttributeData[$categoryId][$attrCode][$storeId])) {
            $value = $this->_categoryAttributeData[$categoryId][$attrCode][$storeId];
            return $value !== '' ? (string) $value : null;
        }

        // Fallback to admin store (0) if not found and current store is not admin
        if ($storeId != 0 && isset($this->_categoryAttributeData[$categoryId][$attrCode][0])) {
            $value = $this->_categoryAttributeData[$categoryId][$attrCode][0];
            return $value !== '' ? (string) $value : null;
        }

        return null;
    }
}
