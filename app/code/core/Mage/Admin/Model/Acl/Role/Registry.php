<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Admin
 */

declare(strict_types=1);

class Mage_Admin_Model_Acl_Role_Registry extends \Laminas\Permissions\Acl\Role\Registry
{
    /**
     * Add $parent to the parents of the $role node
     */
    public function addParent(
        \Laminas\Permissions\Acl\Role\RoleInterface|string $role,
        \Laminas\Permissions\Acl\Role\RoleInterface|string $parent,
    ): self {
        try {
            if ($role instanceof \Laminas\Permissions\Acl\Role\RoleInterface) {
                $roleId = $role->getRoleId();
            } else {
                $roleId = $role;
                $role = $this->get($role);
            }
        } catch (\Laminas\Permissions\Acl\Exception\InvalidArgumentException $e) {
            throw new \Laminas\Permissions\Acl\Exception\InvalidArgumentException("Child Role id '$roleId' does not exist", previous: $e);
        }

        try {
            if ($parent instanceof \Laminas\Permissions\Acl\Role\RoleInterface) {
                $roleParentId = $parent->getRoleId();
            } else {
                $roleParentId = $parent;
            }
            $roleParent = $this->get($roleParentId);
        } catch (\Laminas\Permissions\Acl\Exception\InvalidArgumentException $e) {
            throw new \Laminas\Permissions\Acl\Exception\InvalidArgumentException("Parent Role id '$roleParentId' does not exist", previous: $e);
        }
        $this->roles[$roleId]['parents'][$roleParentId] = $roleParent;
        $this->roles[$roleParentId]['children'][$roleId] = $role;
        return $this;
    }
}
