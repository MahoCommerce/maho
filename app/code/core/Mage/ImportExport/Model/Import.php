<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_ImportExport
 */

/**
 * @phpstan-import-type ArraySource from Mage_ImportExport_Model_Import_Adapter_Abstract
 */
class Mage_ImportExport_Model_Import extends Mage_ImportExport_Model_Abstract
{
    public const string CONFIG_KEY_ENTITIES  = 'global/importexport/import_entities';

    /**
     * Import behavior.
     */
    public const string BEHAVIOR_APPEND  = 'append';
    public const string BEHAVIOR_REPLACE = 'replace';
    public const string BEHAVIOR_DELETE  = 'delete';

    /**
     * Form field names (and IDs)
     */
    public const string FIELD_NAME_SOURCE_FILE = 'import_file';
    public const string FIELD_NAME_IMG_ARCHIVE_FILE = 'import_image_archive';

    /**
     * Import constants
     */
    public const int DEFAULT_SIZE      = 50;
    public const int MAX_IMPORT_CHUNKS = 4;

    /**
     * The lock that validateSource() and importSource() hold while they use the import data table
     */
    public const string IMPORT_LOCK = 'importexport_import';

    /**
     * Entity adapter.
     *
     * @var Mage_ImportExport_Model_Import_Entity_Abstract
     */
    protected $_entityAdapter;

    /**
     * Entity invalidated indexes.
     *
     * @var array<string, array<int, string>>
     */
    protected static $_entityInvalidatedIndexes = [
        'catalog_product' => [
            'catalog_product_price',
            'catalog_category_product',
            'catalogsearch_fulltext',
        ],
    ];

    /**
     * Create instance of entity adapter and returns it.
     *
     * @throws Mage_Core_Exception
     * @return Mage_ImportExport_Model_Import_Entity_Abstract
     */
    protected function _getEntityAdapter()
    {
        if (!$this->_entityAdapter) {
            $validTypes = Mage_ImportExport_Model_Config::getModels(self::CONFIG_KEY_ENTITIES);

            if (isset($validTypes[$this->getEntity()])) {
                try {
                    $_entityAdapter = Mage::getModel($validTypes[$this->getEntity()]['model']);
                    if (!$_entityAdapter instanceof Mage_ImportExport_Model_Import_Entity_Abstract) {
                        Mage::throwException(
                            Mage::helper('importexport')->__('Entity adapter object must be an instance of Mage_ImportExport_Model_Import_Entity_Abstract'),
                        );
                    }
                    $this->_entityAdapter = $_entityAdapter;
                } catch (Exception $e) {
                    Mage::logException($e);
                    Mage::throwException(
                        Mage::helper('importexport')->__('Invalid entity model'),
                    );
                }
            } else {
                Mage::throwException(Mage::helper('importexport')->__('Invalid entity'));
            }
            // check for entity codes integrity
            if ($this->getEntity() != $this->_entityAdapter->getEntityTypeCode()) {
                Mage::throwException(
                    Mage::helper('importexport')->__('Input entity code is not equal to entity adapter code'),
                );
            }
            $this->_entityAdapter->setParameters($this->getData());
        }
        return $this->_entityAdapter;
    }

    /**
     * Public getter for entity adapter.
     *
     * @return Mage_ImportExport_Model_Import_Entity_Abstract
     */
    public function getEntityAdapter()
    {
        return $this->_getEntityAdapter();
    }

    /**
     * Returns source adapter object.
     *
     * @param string|ArraySource $source Full path to source file or array data
     */
    protected function _getSourceAdapter(string|array $source): Mage_ImportExport_Model_Import_Adapter_Abstract
    {
        if (is_array($source)) {
            return Mage_ImportExport_Model_Import_Adapter::createArrayAdapter($source);
        }

        return Mage_ImportExport_Model_Import_Adapter::findAdapterFor($source);
    }

    /**
     * Return operation result messages
     *
     * @return list<string>
     */
    public function getOperationResultMessages(bool $validationResult): array
    {
        $messages = [];
        if ($this->getProcessedRowsCount()) {
            if (!$validationResult) {
                if ($this->getProcessedRowsCount() == $this->getInvalidRowsCount()) {
                    $messages[] = Mage::helper('importexport')->__('File is totally invalid. Please fix errors and re-upload file');
                } elseif ($this->getErrorsCount() >= $this->getErrorsLimit()) {
                    $messages[] = Mage::helper('importexport')->__('Errors limit (%d) reached. Please fix errors and re-upload file', $this->getErrorsLimit());
                } else {
                    if ($this->isImportAllowed()) {
                        $messages[] = Mage::helper('importexport')->__('Please fix errors and re-upload file');
                    } else {
                        $messages[] = Mage::helper('importexport')->__('File is partially valid, but import is not possible');
                    }
                }
                // errors info
                foreach ($this->getErrors() as $errorCode => $rows) {
                    $error = $errorCode . ' '
                        . Mage::helper('importexport')->__('in rows') . ': '
                        . implode(', ', $rows);
                    $messages[] = $error;
                }
            } else {
                if ($this->isImportAllowed()) {
                    $messages[] = Mage::helper('importexport')->__('Validation finished successfully');
                } else {
                    $messages[] = Mage::helper('importexport')->__('File is valid, but import is not possible');
                }
            }
            $messages = array_merge($messages, $this->getNotices());
            $messages[] = Mage::helper('importexport')->__('Checked rows: %d, checked entities: %d, invalid rows: %d, total errors: %d', $this->getProcessedRowsCount(), $this->getProcessedEntitiesCount(), $this->getInvalidRowsCount(), $this->getErrorsCount());
        } else {
            $messages[] = Mage::helper('importexport')->__('File does not contain data.');
        }
        return $messages;
    }

    /**
     * Get attribute type for upcoming validation.
     *
     * @return string
     */
    public static function getAttributeType(Mage_Eav_Model_Entity_Attribute $attribute)
    {
        if ($attribute->usesSource()) {
            return $attribute->getFrontendInput() == 'multiselect'
                ? 'multiselect' : 'select';
        }
        if ($attribute->isStatic()) {
            return $attribute->getFrontendInput() == 'date' ? 'datetime' : 'varchar';
        }
        return $attribute->getBackendType();
    }

    /**
     * DB data source model getter.
     *
     * @static
     * @return Mage_ImportExport_Model_Resource_Import_Data
     */
    public static function getDataSourceModel()
    {
        return Mage::getResourceSingleton('importexport/import_data');
    }

    /**
     * Default import behavior getter.
     *
     * @static
     * @return string
     */
    public static function getDefaultBehavior()
    {
        return self::BEHAVIOR_APPEND;
    }

    /**
     * Override standard entity getter.
     *
     * @throw Mage_Core_Exception
     * @return string
     */
    public function getEntity()
    {
        if (empty($this->_data['entity'])) {
            Mage::throwException(Mage::helper('importexport')->__('Entity is unknown'));
        }
        return $this->_data['entity'];
    }

    /**
     * Get entity adapter errors.
     *
     * @return array<string, list<int>>
     */
    public function getErrors(): array
    {
        return $this->_getEntityAdapter()->getErrorMessages();
    }

    /**
     * Returns error counter.
     *
     * @return int
     */
    public function getErrorsCount()
    {
        return $this->_getEntityAdapter()->getErrorsCount();
    }

    /**
     * Returns error limit value.
     *
     * @return int
     */
    public function getErrorsLimit()
    {
        return $this->_getEntityAdapter()->getErrorsLimit();
    }

    /**
     * Returns invalid rows count.
     *
     * @return int
     */
    public function getInvalidRowsCount()
    {
        return $this->_getEntityAdapter()->getInvalidRowsCount();
    }

    /**
     * Returns entity model noticees.
     *
     * @return list<string>
     */
    public function getNotices(): array
    {
        return $this->_getEntityAdapter()->getNotices();
    }

    /**
     * Returns number of checked entities.
     *
     * @return int
     */
    public function getProcessedEntitiesCount()
    {
        return $this->_getEntityAdapter()->getProcessedEntitiesCount();
    }

    /**
     * Returns number of checked rows.
     *
     * @return int
     */
    public function getProcessedRowsCount()
    {
        return $this->_getEntityAdapter()->getProcessedRowsCount();
    }

    /**
     * Import/Export working directory (source files, result files, lock files etc.).
     *
     * @return string
     */
    public static function getWorkingDir()
    {
        return Mage::getBaseDir('var') . DS . 'importexport' . DS;
    }

    /**
     * Import source file structure to DB.
     *
     * @return bool
     */
    public function importSource()
    {
        // The lock tells isImportInProgress() that a run reads the rows, even when its queue claim looks old
        $lock = Mage::getSingleton('core/lock');
        if (!$lock->acquire(self::IMPORT_LOCK)) {
            Mage::throwException(Mage::helper('importexport')->__('An import waits or runs. Start a new import when it is done.'));
        }
        try {
            $this->setData([
                'entity'   => self::getDataSourceModel()->getEntityTypeCode(),
                'behavior' => self::getDataSourceModel()->getBehavior(),
            ]);
            $this->addLogComment(Mage::helper('importexport')->__('Begin import of "%s" with "%s" behavior', $this->getEntity(), $this->getBehavior()));
            $result = $this->_getEntityAdapter()->importData();
            // The import writes with SQL, so no save queues the build of the content classes
            Mage::getSingleton('core/design_content_bundle')->queueBuild();
            $this->addLogComment([
                Mage::helper('importexport')->__('Checked rows: %d, checked entities: %d, invalid rows: %d, total errors: %d', $this->getProcessedRowsCount(), $this->getProcessedEntitiesCount(), $this->getInvalidRowsCount(), $this->getErrorsCount()),
                Mage::helper('importexport')->__('Import has been done successfuly.'),
            ]);
            return $result;
        } finally {
            $lock->release(self::IMPORT_LOCK);
        }
    }

    /**
     * Import possibility getter.
     *
     * @return bool
     */
    public function isImportAllowed()
    {
        return $this->_getEntityAdapter()->isImportAllowed();
    }

    /**
     * Import source file structure to DB.
     */
    public function expandSource(): void
    {
        $writer  = Mage::getModel('importexport/export_adapter_csv', self::getWorkingDir() . 'big0.csv');
        $regExps = ['last' => '/(.*?)(\d+)$/', 'middle' => '/(.*?)(\d+)(.*)$/'];
        $colReg  = [
            'sku' => 'last', 'name' => 'last', 'description' => 'last', 'short_description' => 'last',
            'url_key' => 'middle', 'meta_title' => 'last', 'meta_keyword' => 'last', 'meta_description' => 'last',
            '_links_related_sku' => 'last', '_links_crosssell_sku' => 'last', '_links_upsell_sku' => 'last',
            '_custom_option_sku' => 'middle', '_custom_option_row_sku' => 'middle', '_super_products_sku' => 'last',
            '_associated_sku' => 'last',
        ];
        $size = self::DEFAULT_SIZE;

        $filename = 'catalog_product.csv';
        $filenameFormat = 'big%s.csv';
        foreach ($this->_getSourceAdapter(self::getWorkingDir() . $filename) as $row) {
            $writer->writeRow($row);
        }
        $count = self::MAX_IMPORT_CHUNKS;
        for ($i = 1; $i < $count; $i++) {
            $writer = Mage::getModel(
                'importexport/export_adapter_csv',
                self::getWorkingDir() . sprintf($filenameFormat, $i),
            );

            $adapter = $this->_getSourceAdapter(self::getWorkingDir() . sprintf($filenameFormat, $i - 1));
            foreach ($adapter as $row) {
                $writer->writeRow($row);
            }
            $adapter = $this->_getSourceAdapter(self::getWorkingDir() . sprintf($filenameFormat, $i - 1));
            foreach ($adapter as $row) {
                foreach ($colReg as $colName => $regExpType) {
                    if (!empty($row[$colName])) {
                        preg_match($regExps[$regExpType], $row[$colName], $m);

                        $row[$colName] = $m[1] . ((int) $m[2] + $size) . ($regExpType == 'middle' ? $m[3] : '');
                    }
                }
                $writer->writeRow($row);
            }
            $size *= 2;
        }
    }

    /**
     * Move uploaded file and create source adapter instance.
     *
     * @throws Mage_Core_Exception
     * @return string Source file path
     */
    public function uploadSource()
    {
        $entity    = $this->getEntity();
        if (!array_key_exists($entity, Mage_ImportExport_Model_Config::getModels(self::CONFIG_KEY_ENTITIES))) {
            Mage::throwException(Mage::helper('importexport')->__('Incorrect entity type'));
        }
        $uploader  = Mage::getModel('core/file_uploader', self::FIELD_NAME_SOURCE_FILE);
        $uploader->skipDbProcessing(true);
        $result    = $uploader->save(self::getWorkingDir());
        $extension = pathinfo($result['file'], PATHINFO_EXTENSION);

        $uploadedFile = $result['path'] . $result['file'];
        if (!$extension) {
            unlink($uploadedFile);
            Mage::throwException(Mage::helper('importexport')->__('Uploaded file has no extension'));
        }
        $sourceFile = self::getWorkingDir() . $entity;

        $sourceFile .= '.' . $extension;

        if (strtolower($uploadedFile) != strtolower($sourceFile)) {
            if (file_exists($sourceFile)) {
                unlink($sourceFile);
            }

            if (!@rename($uploadedFile, $sourceFile)) {
                Mage::throwException(Mage::helper('importexport')->__('Source file moving failed'));
            }
        }
        // trying to create source adapter for file and catch possible exception to be convinced in its adequacy
        try {
            $this->_getSourceAdapter($sourceFile);
        } catch (Exception $e) {
            unlink($sourceFile);
            Mage::throwException($e->getMessage());
        }
        return $sourceFile;
    }

    /**
     * Validates source file and returns validation result.
     *
     * @param string|ArraySource $source Full path to source file or array data
     */
    public function validateSource(string|array $source): bool
    {
        // The validation replaces the rows that an import reads, so it holds the import lock too
        $lock = Mage::getSingleton('core/lock');
        if (!$lock->acquire(self::IMPORT_LOCK)) {
            Mage::throwException(Mage::helper('importexport')->__('An import waits or runs. Start a new import when it is done.'));
        }
        try {
            // Not isImportInProgress(): it would count the lock that this process now holds
            if (\Maho\Queue\QueueManager::dbTransport()->inFlightRowExists(Mage_ImportExport_Model_ImportMessage::DEDUPE_KEY)) {
                Mage::throwException(Mage::helper('importexport')->__('An import waits or runs. Start a new import when it is done.'));
            }
            $this->addLogComment(Mage::helper('importexport')->__('Begin data validation'));
            $result = $this->_getEntityAdapter()
                ->setSource($this->_getSourceAdapter($source))
                ->isDataValid();

            $messages = $this->getOperationResultMessages($result);
            $this->addLogComment($messages);
            if ($result) {
                $this->addLogComment(Mage::helper('importexport')->__('Done import data validation'));
            }
            return $result;
        } finally {
            $lock->release(self::IMPORT_LOCK);
        }
    }

    /**
     * Queue importSource() and invalidateIndex() for the rows that the last validation stored.
     * The result goes to the inbox of $adminUserId.
     */
    public function queueImportSource(?int $adminUserId = null): void
    {
        \Maho\Queue\QueueManager::dispatch(
            new Mage_ImportExport_Model_ImportMessage($adminUserId),
            queue: Mage_ImportExport_Model_ImportMessage::QUEUE_NAME,
            dedupeKey: Mage_ImportExport_Model_ImportMessage::DEDUPE_KEY,
        );
    }

    /**
     * Whether a queued import waits or an import runs. The import data table holds one set of rows,
     * so a new validation must wait until that import is done.
     */
    public static function isImportInProgress(): bool
    {
        return \Maho\Queue\QueueManager::dbTransport()->inFlightRowExists(Mage_ImportExport_Model_ImportMessage::DEDUPE_KEY)
            || Mage::getSingleton('core/lock')->isHeld(self::IMPORT_LOCK);
    }

    /**
     * Invalidate indexes by process codes.
     *
     * @return $this
     */
    public function invalidateIndex()
    {
        if (!isset(self::$_entityInvalidatedIndexes[$this->getEntity()])) {
            return $this;
        }

        $indexers = self::$_entityInvalidatedIndexes[$this->getEntity()];
        foreach ($indexers as $indexer) {
            $indexProcess = Mage::getSingleton('index/indexer')->getProcessByCode($indexer);
            if ($indexProcess) {
                $indexProcess->changeStatus(Mage_Index_Model_Process::STATUS_REQUIRE_REINDEX);
            }
        }

        return $this;
    }
}
