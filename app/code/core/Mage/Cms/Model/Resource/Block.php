<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Cms
 */

declare(strict_types=1);

/**
 * @extends Mage_Core_Model_Resource_Db_Abstract<Mage_Cms_Model_Block>
 */
class Mage_Cms_Model_Resource_Block extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('cms/block', 'block_id');
    }

    #[\Override]
    protected function _beforeDelete(Mage_Core_Model_Abstract $object): static
    {
        $condition = [
            'block_id = ?'     => (int) $object->getId(),
        ];

        $this->_getWriteAdapter()->delete($this->getTable('cms/block_store'), $condition);

        return parent::_beforeDelete($object);
    }

    /**
     * Perform operations before object save
     *
     * @return $this
     * @throws Mage_Core_Exception
     */
    #[\Override]
    protected function _beforeSave(Mage_Core_Model_Abstract $object): static
    {
        if (trim((string) $object->getData('identifier')) === '') {
            throw new Mage_Core_Exception_Input()->addError('identifier', Mage::helper('cms')->__('Identifier is required.'));
        }
        if (!$this->getIsUniqueBlockToStores($object)) {
            throw new Mage_Core_Exception_Conflict(Mage::helper('cms')->__('A block identifier with the same properties already exists in the selected store.'));
        }

        // Sanitize the markup authored in this field on save, keeping the template directives it
        // contains intact. This is not a complete boundary: what a directive resolves to at render
        // is not sanitized, so a crafted parameter still reaches the page. No link filtering:
        // block content is ordinary site navigation, which must not be forced into a new tab.
        Mage::getSingleton('core/input_filter_maliciousCode')->sanitizeFields(
            $object,
            ['content'],
            renderer: Mage::helper('cms')->getBlockTemplateProcessor(),
        );

        if (!$object->getId()) {
            $object->setCreationTime(Mage::app()->getLocale()->formatDateForDb('now'));
        }
        $object->setUpdateTime(Mage::app()->getLocale()->formatDateForDb('now'));
        return $this;
    }

    #[\Override]
    protected function _afterSave(Mage_Core_Model_Abstract $object): static
    {
        $oldStores = $this->lookupStoreIds($object->getId());
        $newStores = (array) $object->getStores();

        $table  = $this->getTable('cms/block_store');
        $insert = array_diff($newStores, $oldStores);
        $delete = array_diff($oldStores, $newStores);

        if ($delete) {
            $where = [
                'block_id = ?'     => (int) $object->getId(),
                'store_id IN (?)' => $delete,
            ];

            $this->_getWriteAdapter()->delete($table, $where);
        }

        if ($insert) {
            $data = [];

            foreach ($insert as $storeId) {
                $data[] = [
                    'block_id'  => (int) $object->getId(),
                    'store_id' => (int) $storeId,
                ];
            }

            $this->_getWriteAdapter()->insertMultiple($table, $data);
        }

        return parent::_afterSave($object);
    }

    #[\Override]
    public function load(Mage_Core_Model_Abstract $object, int|string|null $value, ?string $field = null): static
    {
        if (!is_numeric($value) && is_null($field)) {
            $field = 'identifier';
        }

        return parent::load($object, $value, $field);
    }

    #[\Override]
    protected function _afterLoad(Mage_Core_Model_Abstract $object): static
    {
        if ($object->getId()) {
            $stores = $this->lookupStoreIds($object->getId());
            $object->setData('store_id', $stores);
            $object->setData('stores', $stores);
        }

        return parent::_afterLoad($object);
    }

    /**
     * Retrieve select object for load object data
     *
     * @param Mage_Cms_Model_Block $object
     */
    #[\Override]
    protected function _getLoadSelect(string $field, int|string $value, Mage_Core_Model_Abstract $object): \Maho\Db\Select
    {
        $select = parent::_getLoadSelect($field, $value, $object);

        if ($object->getStoreId()) {
            $stores = [
                (int) $object->getStoreId(),
                Mage_Core_Model_App::ADMIN_STORE_ID,
            ];

            $select->join(
                ['cbs' => $this->getTable('cms/block_store')],
                $this->getMainTable() . '.block_id = cbs.block_id',
                ['store_id'],
            )->where('is_active = ?', 1)
            ->where('cbs.store_id in (?) ', $stores)
            ->order('store_id DESC')
            ->limit(1);
        }

        return $select;
    }

    /**
     * Check for unique of identifier of block to selected store(s).
     */
    public function getIsUniqueBlockToStores(Mage_Core_Model_Abstract $object): bool
    {
        if (Mage::app()->isSingleStoreMode()) {
            $stores = [Mage_Core_Model_App::ADMIN_STORE_ID];
        } else {
            $stores = (array) $object->getData('stores');
        }

        $select = $this->_getReadAdapter()->select()
            ->from(['cb' => $this->getMainTable()])
            ->join(
                ['cbs' => $this->getTable('cms/block_store')],
                'cb.block_id = cbs.block_id',
                [],
            )->where('cb.identifier = ?', $object->getData('identifier'))
            ->where('cbs.store_id IN (?)', $stores);

        if ($object->getId()) {
            $select->where('cb.block_id <> ?', $object->getId());
        }

        if ($this->_getReadAdapter()->fetchRow($select)) {
            return false;
        }

        return true;
    }

    /**
     * Get store ids to which specified item is assigned
     *
     * @return list<int>
     */
    public function lookupStoreIds(int|string $id): array
    {
        $adapter = $this->_getReadAdapter();

        $select  = $adapter->select()
            ->from($this->getTable('cms/block_store'), 'store_id')
            ->where('block_id = :block_id');

        $binds = [
            ':block_id' => (int) $id,
        ];

        return array_map(intval(...), $adapter->fetchCol($select, $binds));
    }

    /**
     * The content of every CMS block, for the Tailwind build.
     *
     * @return iterable<string>
     */
    #[Maho\Config\TailwindSource('cms_block', model: Mage_Cms_Model_Block::class, fields: ['content'])]
    public function getTailwindContent(): iterable
    {
        return Mage::getResourceSingleton('core/design_content')->readColumns($this->getMainTable(), $this->getIdFieldName(), ['content']);
    }
}
