<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Dataflow
 */

declare(strict_types=1);

/**
 * Dataflow Batch model
 *
 * @package    Mage_Dataflow
 *
 * @method Mage_Dataflow_Model_Resource_Batch _getResource()
 * @method Mage_Dataflow_Model_Resource_Batch getResource()
 */
class Mage_Dataflow_Model_Batch extends Mage_Core_Model_Abstract
{
    /**
     * Lifetime abandoned batches
     */
    public const int LIFETIME = 86400;

    /**
     * Field list collection array
     *
     * @var array<string, string>
     */
    protected array $_fieldList = [];

    /**
     * Dataflow batch io adapter
     */
    protected ?Mage_Dataflow_Model_Batch_Io $_ioAdapter = null;

    protected ?Mage_Dataflow_Model_Batch_Export $_batchExport = null;

    protected ?Mage_Dataflow_Model_Batch_Import $_batchImport = null;

    /**
     * Init model
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('dataflow/batch');
    }

    /**
     * Retrieve prepared field list
     *
     * @return array<string, string>
     */
    public function getFieldList(): array
    {
        return $this->_fieldList;
    }

    /**
     * Parse row fields
     *
     * @param array<string, scalar|null> $row
     */
    public function parseFieldList(array $row): void
    {
        foreach (array_keys($row) as $fieldName) {
            if (!in_array($fieldName, $this->_fieldList)) {
                $this->_fieldList[$fieldName] = $fieldName;
            }
        }
        unset($fieldName, $row);
    }

    /**
     * Retrieve Io Adapter
     */
    public function getIoAdapter(): Mage_Dataflow_Model_Batch_Io
    {
        if (is_null($this->_ioAdapter)) {
            $this->_ioAdapter = Mage::getModel('dataflow/batch_io');
            $this->_ioAdapter->init($this);
        }
        return $this->_ioAdapter;
    }

    #[\Override]
    protected function _beforeSave(): static
    {
        if (is_null($this->getData('created_at'))) {
            $this->setData('created_at', Mage::app()->getLocale()->formatDateForDb('now'));
        }
        return $this;
    }

    #[\Override]
    protected function _afterDelete(): static
    {
        $this->getIoAdapter()->clear();
        return $this;
    }

    public function getBatchExportModel(): Mage_Dataflow_Model_Batch_Export
    {
        if ($this->_batchExport === null) {
            $this->_batchExport = Mage::getModel('dataflow/batch_export');
            $this->_batchExport->setBatchId($this->getId());
        }
        return $this->_batchExport;
    }

    public function getBatchImportModel(): Mage_Dataflow_Model_Batch_Import
    {
        if ($this->_batchImport === null) {
            $this->_batchImport = Mage::getModel('dataflow/batch_import');
            $this->_batchImport->setBatchId($this->getId());
        }
        return $this->_batchImport;
    }

    /**
     * Run finish actions for Adapter
     *
     * @throws Exception
     */
    public function beforeFinish(): void
    {
        if ($this->getAdapter()) {
            $adapter = $this->getAdapterInstance();
            if (method_exists($adapter, 'finish')) {
                $adapter->finish();
            }
        }
    }

    /**
     * Create the import adapter that this batch names.
     *
     * @throws Mage_Core_Exception
     */
    public function getAdapterInstance(): Mage_Dataflow_Model_Convert_Adapter_Interface
    {
        return self::createAdapter($this->getAdapter());
    }

    /**
     * Create a Dataflow adapter from a model alias or a class name.
     *
     * The name comes from the profile XML, so check the class before it is created.
     *
     * @throws Mage_Core_Exception
     */
    public static function createAdapter(mixed $adapter): Mage_Dataflow_Model_Convert_Adapter_Interface
    {
        $instance = is_string($adapter) && self::isAdapterAllowed($adapter) ? Mage::getModel($adapter) : null;
        if (!$instance instanceof Mage_Dataflow_Model_Convert_Adapter_Interface) {
            Mage::throwException(
                Mage::helper('dataflow')->__('The declared adapter was not found or is not a Dataflow adapter.'),
            );
        }
        return $instance;
    }

    /**
     * Tell if a model alias or a class name gives a Dataflow adapter that can be created. Do not create it.
     */
    public static function isAdapterAllowed(mixed $adapter): bool
    {
        if (!is_string($adapter) || trim($adapter) === '') {
            return false;
        }

        $className = Mage::getConfig()->getModelClassName($adapter);
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_\\\\]*$/', $className)
            || !is_subclass_of($className, Mage_Dataflow_Model_Convert_Adapter_Interface::class)
        ) {
            return false;
        }

        return new ReflectionClass($className)->isInstantiable();
    }

    /**
     * Set additional params
     * automatic convert to serialize data
     *
     * @param array<string, mixed>|null $data
     * @return $this
     */
    public function setParams(?array $data): static
    {
        $this->setData('params', serialize($data));
        return $this;
    }

    /**
     * Retrieve additional params
     * return unserialize data
     *
     * @return array<string, mixed>|null
     */
    public function getParams(): ?array
    {
        $data = unserialize((string) $this->_data['params'], ['allowed_classes' => false]);
        return is_array($data) ? $data : null;
    }

    public function getAdapter(): ?string
    {
        $value = $this->getData('adapter');
        return $value === null ? null : (string) $value;
    }

    public function setAdapter(?string $value): static
    {
        return $this->setData('adapter', $value);
    }

    public function getProfileId(): ?int
    {
        $value = $this->getData('profile_id');
        return $value === null ? null : (int) $value;
    }

    public function setProfileId(?int $value): static
    {
        return $this->setData('profile_id', $value);
    }

    public function getStoreId(): ?int
    {
        $value = $this->getData('store_id');
        return $value === null ? null : (int) $value;
    }

    public function setStoreId(?int $value): static
    {
        return $this->setData('store_id', $value);
    }

}
