<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Api
 */

declare(strict_types=1);

/**
 * @method Mage_Api_Model_Resource_Roles _getResource()
 * @method Mage_Api_Model_Resource_Roles getResource()
 *
 * @deprecated since 26.7 Use Maho_ApiPlatform instead.
 */
class Mage_Api_Model_Roles extends Mage_Core_Model_Abstract
{
    /**
     * Filters
     */
    protected ?array $_filters = null;

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('api/roles');
    }

    /**
     * @return $this
     */
    public function update(): static
    {
        $this->getResource()->update($this);
        return $this;
    }

    public function getUsersCollection(): Mage_Api_Model_Resource_Roles_User_Collection
    {
        return Mage::getResourceModel('api/roles_user_collection');
    }

    public function getResourcesTree(): \Maho\Simplexml\Element
    {
        return $this->_buildResourcesArray(null, null, 0, null, true);
    }

    /**
     * @return array<string, array{name: string, level: int}>
     */
    public function getResourcesList(): array
    {
        return $this->_buildResourcesArray();
    }

    /**
     * @return list<string>
     */
    public function getResourcesList2D(): array
    {
        return $this->_buildResourcesArray(null, null, 0, true);
    }

    public function getRoleUsers(): array
    {
        return $this->getResource()->getRoleUsers($this);
    }

    /**
     * @return ($rawNodes is true ? \Maho\Simplexml\Element : ($represent2Darray is null ? array<string, array{name: string, level: int}> : list<string>))
     */
    protected function _buildResourcesArray(
        ?\Maho\Simplexml\Element $resource = null,
        ?string $parentName = null,
        int $level = 0,
        ?bool $represent2Darray = null,
        bool $rawNodes = false,
        string $module = 'adminhtml',
    ): array|\Maho\Simplexml\Element {
        static $result;

        if (is_null($resource)) {
            // The recursive calls share $result, so each call from outside starts with an empty list
            $result = [];
            $resource = Mage::getSingleton('api/config')->getNode('acl/resources');
            if (!$resource) {
                return $rawNodes ? new \Maho\Simplexml\Element('<resources/>') : [];
            }
            $resourceName = null;
            $level = -1;
        } else {
            $resourceName = $parentName;
            if ($resource->getName() != 'title' && $resource->getName() != 'sort_order'
                && $resource->getName() != 'children'
            ) {
                $resourceName = (is_null($parentName) ? '' : $parentName . '/') . $resource->getName();

                //assigning module for its' children nodes
                if ($resource->getAttribute('module')) {
                    $module = (string) $resource->getAttribute('module');
                }

                if ($rawNodes) {
                    $resource->addAttribute('aclpath', $resourceName);
                }

                $resource->title = Mage::helper($module)->__((string) $resource->title);

                if (is_null($represent2Darray)) {
                    $result[$resourceName]['name']  = (string) $resource->title;
                    $result[$resourceName]['level'] = $level;
                } else {
                    $result[] = $resourceName;
                }
            }
        }

        $children = $resource->children();
        if (empty($children)) {
            if ($rawNodes) {
                return $resource;
            }
            return $result;
        }
        foreach ($children as $child) {
            $this->_buildResourcesArray($child, $resourceName, $level + 1, $represent2Darray, $rawNodes, $module);
        }
        if ($rawNodes) {
            return $resource;
        }
        return $result;
    }

    /**
     * Filter data before save
     *
     * @return $this
     */
    #[\Override]
    protected function _beforeSave(): static
    {
        $this->filter();
        parent::_beforeSave();
        return $this;
    }

    /**
     * Filter set data
     *
     * @return $this
     */
    public function filter(): static
    {
        $data = $this->getData();
        if (!$this->_filters || !$data) {
            return $this;
        }
        /** @var Mage_Core_Model_Input_Filter $filter */
        $filter = Mage::getModel('core/input_filter');
        $filter->setFilters($this->_filters);
        $this->setData($filter->filter($data));
        return $this;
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

    public function getParentId(): ?int
    {
        $value = $this->getData('parent_id');
        return $value === null ? null : (int) $value;
    }

    public function setParentId(?int $value): static
    {
        return $this->setData('parent_id', $value);
    }

    public function getPid(): ?int
    {
        $value = $this->getData('pid');
        return $value === null ? null : (int) $value;
    }

    public function getRoleName(): ?string
    {
        $value = $this->getData('role_name');
        return $value === null ? null : (string) $value;
    }

    public function setRoleName(?string $value): static
    {
        return $this->setData('role_name', $value);
    }

    public function getRoleType(): ?string
    {
        $value = $this->getData('role_type');
        return $value === null ? null : (string) $value;
    }

    public function setRoleType(?string $value): static
    {
        return $this->setData('role_type', $value);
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

    public function getTreeLevel(): ?int
    {
        $value = $this->getData('tree_level');
        return $value === null ? null : (int) $value;
    }

    public function setTreeLevel(?int $value): static
    {
        return $this->setData('tree_level', $value);
    }

    public function getUserId(): ?int
    {
        $value = $this->getData('user_id');
        return $value === null ? null : (int) $value;
    }

    public function setUserId(?int $value): static
    {
        return $this->setData('user_id', $value);
    }

}
