<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Admin
 */

declare(strict_types=1);

class Mage_Admin_Model_Resource_Variable extends Mage_Core_Model_Resource_Db_Abstract
{
    public const string CACHE_ID = 'permission_variable_allowlist';

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('admin/permission_variable', 'variable_id');
    }

    /**
     * Regenerate cache and return the freshly built allowlist, indexed by variable name.
     *
     * @return array<string, int>
     */
    protected function _generateCache(): array
    {
        /** @var Mage_Admin_Model_Resource_Variable_Collection $collection */
        $collection = Mage::getResourceModel('admin/variable_collection');
        $collection->addFieldToFilter('is_allowed', ['eq' => 1]);
        $data = $collection->getColumnValues('variable_name');
        $data = array_flip($data);
        Mage::app()->saveCache(
            Mage::helper('core')->jsonEncode($data),
            self::CACHE_ID,
            [Mage_Core_Model_Resource_Db_Collection_Abstract::CACHE_TAG],
        );
        return $data;
    }

    /**
     * Get allowed types
     *
     * @return array<string, int>
     */
    public function getAllowedPaths(): array
    {
        $data = Mage::app()->getCache()->load(self::CACHE_ID);
        if ($data === false) {
            $paths = $this->_generateCache();
            $data = Mage::app()->getCache()->load(self::CACHE_ID);
            if ($data === false) {
                // The cache backend is disabled or did not keep the entry, so use the list that was just built
                return $paths;
            }
        }
        $decoded = Mage::helper('core')->jsonDecode((string) $data);
        return is_array($decoded) ? $decoded : [];
    }

    #[\Override]
    protected function _afterSave(Mage_Core_Model_Abstract $object): static
    {
        $this->_generateCache();
        return parent::_afterSave($object);
    }

    #[\Override]
    protected function _afterDelete(Mage_Core_Model_Abstract $object): static
    {
        $this->_generateCache();
        return parent::_afterDelete($object);
    }
}
