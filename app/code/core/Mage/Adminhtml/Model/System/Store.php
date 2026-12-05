<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

/**
 * An option of a store view select: the empty option (''), the "All Store Views" option (0), a website with an
 * empty list, or a store group with the list of its store views. The value of a store view is its ID.
 * @phpstan-type StoreOption array{label: string, value: ''|0|list<array{label: string, value: ?int}>}
 *
 * A store view in the tree of getStoresStructure(). The value is the store view ID.
 * @phpstan-type StoreNode array{value: ?int, label: ?string}
 *
 * A store group in the tree of getStoresStructure(). The value is the store group ID, and the children are the
 * store views, by store view ID.
 * @phpstan-type GroupNode array{value: int, label: ?string, children: array<int, StoreNode>}
 *
 * A website in the tree of getStoresStructure(). The value is the website ID, and the children are the store
 * groups, by store group ID. The "All Store Views" entry has the value 0 and no children.
 * @phpstan-type WebsiteNode array{value: int, label: ?string, children?: array<int, GroupNode>}
 */
class Mage_Adminhtml_Model_System_Store extends \Maho\DataObject
{
    /**
     * Website collection
     * websiteId => Mage_Core_Model_Website
     *
     * @var array<Mage_Core_Model_Website>
     */
    protected array $_websiteCollection = [];

    /**
     * Group collection
     * groupId => Mage_Core_Model_Store_Group
     *
     * @var array<Mage_Core_Model_Store_Group>
     */
    protected array $_groupCollection = [];

    /**
     * Store collection
     * storeId => Mage_Core_Model_Store
     *
     * @var array<Mage_Core_Model_Store>
     */
    protected array $_storeCollection = [];

    /**
     * @var bool
     */
    private $_isAdminScopeAllowed = true;

    /**
     * Init model
     * Load Website, Group and Store collections
     */
    public function __construct()
    {
        parent::__construct();
        $this->reload();
    }

    /**
     * Load/Reload Website collection
     *
     * @return $this
     */
    protected function _loadWebsiteCollection()
    {
        $this->_websiteCollection = Mage::app()->getWebsites();
        return $this;
    }

    /**
     * Load/Reload Group collection
     *
     * @return $this
     */
    protected function _loadGroupCollection()
    {
        $this->_groupCollection = [];
        foreach (Mage::app()->getWebsites() as $website) {
            foreach ($website->getGroups() as $group) {
                $this->_groupCollection[$group->getId()] = $group;
            }
        }
        return $this;
    }

    /**
     * Load/Reload Store collection
     *
     * @return $this
     */
    protected function _loadStoreCollection()
    {
        $this->_storeCollection = Mage::app()->getStores();
        return $this;
    }

    /**
     * Retrieve store values for form
     *
     * @return list<StoreOption>
     */
    public function getStoreValuesForForm(bool $empty = false, bool $all = false): array
    {
        $options = [];
        if ($empty) {
            $options[] = [
                'label' => '',
                'value' => '',
            ];
        }
        if ($all && $this->_isAdminScopeAllowed) {
            $options[] = [
                'label' => Mage::helper('adminhtml')->__('All Store Views'),
                'value' => 0,
            ];
        }

        $nonEscapableNbspChar = html_entity_decode('&#160;', ENT_NOQUOTES, 'UTF-8');

        foreach ($this->_websiteCollection as $website) {
            $websiteShow = false;
            foreach ($this->_groupCollection as $group) {
                if ($website->getId() != $group->getWebsiteId()) {
                    continue;
                }
                $values    = [];
                $groupShow = false;
                foreach ($this->_storeCollection as $store) {
                    if ($group->getId() != $store->getGroupId()) {
                        continue;
                    }
                    if (!$websiteShow) {
                        $options[] = [
                            'label' => Mage::helper('core')->escapeHtml($website->getName()),
                            'value' => [],
                        ];
                        $websiteShow = true;
                    }
                    if (!$groupShow) {
                        $groupShow = true;
                        $values    = [];
                    }
                    $values[] = [
                        'label' => str_repeat($nonEscapableNbspChar, 4)
                            . Mage::helper('core')->escapeHtml($store->getName()),
                        'value' => $store->getId(),
                    ];
                }
                if ($groupShow) {
                    $options[] = [
                        'label' => str_repeat($nonEscapableNbspChar, 4)
                            . Mage::helper('core')->escapeHtml($group->getName()),
                        'value' => $values,
                    ];
                }
            }
        }
        return $options;
    }

    /**
     * Retrieve stores structure
     *
     * @param array<int|string|null> $storeIds the store views to keep, all when empty
     * @param array<int|string|null> $groupIds the store groups to keep, all when empty
     * @param array<int|string|null> $websiteIds the websites to keep, all when empty
     * @return array<int, WebsiteNode> the websites, by website ID
     */
    public function getStoresStructure(bool $isAll = false, array $storeIds = [], array $groupIds = [], array $websiteIds = []): array
    {
        $out = [];
        $websites = $this->getWebsiteCollection();

        if ($isAll) {
            $out[] = [
                'value' => 0,
                'label' => Mage::helper('adminhtml')->__('All Store Views'),
            ];
        }

        foreach ($websites as $website) {
            $websiteId = (int) $website->getId();
            if ($websiteIds && !in_array($websiteId, $websiteIds)) {
                continue;
            }
            $groups = [];
            foreach ($website->getGroups() as $group) {
                $groupId = (int) $group->getId();
                if ($groupIds && !in_array($groupId, $groupIds)) {
                    continue;
                }
                $stores = [];
                foreach ($group->getStores() as $store) {
                    $storeId = $store->getId();
                    if ($storeIds && !in_array($storeId, $storeIds)) {
                        continue;
                    }
                    $stores[$storeId] = [
                        'value' => $storeId,
                        'label' => $store->getName(),
                    ];
                }
                if ($stores) {
                    $groups[$groupId] = [
                        'value' => $groupId,
                        'label' => $group->getName(),
                        'children' => $stores,
                    ];
                }
            }
            if ($groups) {
                $out[$websiteId] = [
                    'value' => $websiteId,
                    'label' => $website->getName(),
                    'children' => $groups,
                ];
            }
        }
        return $out;
    }

    /**
     * Website label/value array getter, compatible with form dropdown options
     *
     * @return list<array{label: ?string, value: int|''}> the websites, with the website IDs as values
     */
    public function getWebsiteValuesForForm(bool $empty = false, bool $all = false): array
    {
        $options = [];
        if ($empty) {
            $options[] = [
                'label' => Mage::helper('adminhtml')->__('-- Please Select --'),
                'value' => '',
            ];
        }
        if ($all && $this->_isAdminScopeAllowed) {
            $options[] = [
                'label' => Mage::helper('adminhtml')->__('Admin'),
                'value' => 0,
            ];
        }

        foreach ($this->_websiteCollection as $website) {
            $options[] = [
                'label' => $website->getName(),
                'value' => (int) $website->getId(),
            ];
        }
        return $options;
    }

    /**
     * Get websites as id => name associative array
     *
     * @return array<int, ?string>
     */
    public function getWebsiteOptionHash(bool $withDefault = false): array
    {
        $options = [];
        foreach (Mage::app()->getWebsites($withDefault && $this->_isAdminScopeAllowed) as $website) {
            $options[(int) $website->getId()] = $website->getName();
        }
        return $options;
    }

    /**
     * Get store views as id => name associative array
     *
     * @return array<int, ?string>
     */
    public function getStoreOptionHash(bool $withDefault = false): array
    {
        $options = [];
        foreach (Mage::app()->getStores($withDefault && $this->_isAdminScopeAllowed) as $store) {
            $options[(int) $store->getId()] = $store->getName();
        }
        return $options;
    }

    /**
     * Get store groups as id => name associative array
     *
     * @return array<int, ?string>
     */
    public function getStoreGroupOptionHash(): array
    {
        $options = [];
        foreach ($this->_groupCollection as $group) {
            $options[(int) $group->getId()] = $group->getName();
        }
        return $options;
    }

    /**
     * Retrieve Website name by Id
     *
     * @param int $websiteId
     * @return string|null
     */
    public function getWebsiteName($websiteId)
    {
        foreach ($this->_websiteCollection as $website) {
            if ($website->getId() == $websiteId) {
                return $website->getName();
            }
        }
        return null;
    }

    /**
     * Retrieve Group name by Id
     *
     * @param int $groupId
     * @return string|null
     */
    public function getGroupName($groupId)
    {
        foreach ($this->_groupCollection as $group) {
            if ($group->getId() == $groupId) {
                return $group->getName();
            }
        }
        return null;
    }

    /**
     * Retrieve Store name by Id
     *
     * @param int $storeId
     * @return string|null
     */
    public function getStoreName($storeId)
    {
        if (isset($this->_storeCollection[$storeId])) {
            return $this->_storeCollection[$storeId]->getName();
        }
        return null;
    }

    /**
     * Retrieve store name with website and website store
     *
     * @param  int $storeId
     * @return Mage_Core_Model_Store
     **/
    public function getStoreData($storeId)
    {
        return $this->_storeCollection[$storeId] ?? null;
    }

    /**
     * Retrieve store name with website and website store
     *
     * @param  int $storeId
     * @return string
     **/
    public function getStoreNameWithWebsite($storeId)
    {
        $name = '';
        if (is_array($storeId)) {
            $names = [];
            foreach ($storeId as $id) {
                $names[] = $this->getStoreNameWithWebsite($id);
            }
            $name = implode(', ', $names);
        } else {
            if (isset($this->_storeCollection[$storeId])) {
                $data = $this->_storeCollection[$storeId];
                $name .= $this->getWebsiteName($data->getWebsiteId());
                $name .= ($name ? '/' : '') . $this->getGroupName($data->getGroupId());
                $name .= ($name ? '/' : '') . $data->getName();
            }
        }
        return $name;
    }

    /**
     * Retrieve Website collection as array
     *
     * @return array<Mage_Core_Model_Website>
     */
    public function getWebsiteCollection(): array
    {
        return $this->_websiteCollection;
    }

    /**
     * Retrieve Group collection as array
     *
     * @return array<Mage_Core_Model_Store_Group>
     */
    public function getGroupCollection(): array
    {
        return $this->_groupCollection;
    }

    /**
     * Retrieve Store collection as array
     *
     * @return array<Mage_Core_Model_Store>
     */
    public function getStoreCollection(): array
    {
        return $this->_storeCollection;
    }

    /**
     * Load/Reload collection(s) by type
     * Allowed types: website, group, store or null for all
     *
     * @param string $type
     * @return $this
     */
    public function reload($type = null)
    {
        if (is_null($type)) {
            $this->_loadWebsiteCollection();
            $this->_loadGroupCollection();
            $this->_loadStoreCollection();
        } else {
            switch ($type) {
                case 'website':
                    $this->_loadWebsiteCollection();
                    break;
                case 'group':
                    $this->_loadGroupCollection();
                    break;
                case 'store':
                    $this->_loadStoreCollection();
                    break;
                default:
                    break;
            }
        }
        return $this;
    }

    /**
     * Retrieve store path with website and website store
     *
     * @param  int $storeId
     * @return string
     **/
    public function getStoreNamePath($storeId)
    {
        $name = '';
        if (is_array($storeId)) {
            $names = [];
            foreach ($storeId as $id) {
                $names[] = $this->getStoreNamePath($id);
            }
            $name = implode(', ', $names);
        } else {
            if (isset($this->_storeCollection[$storeId])) {
                $data = $this->_storeCollection[$storeId];
                $name .= $this->getWebsiteName($data->getWebsiteId());
                $name .= ($name ? '/' : '') . $this->getGroupName($data->getGroupId());
            }
        }
        return $name;
    }

    /**
     * Specify whether to show admin-scope options
     *
     * @param bool $value
     * @return $this
     */
    public function setIsAdminScopeAllowed($value)
    {
        $this->_isAdminScopeAllowed = (bool) $value;
        return $this;
    }
}
