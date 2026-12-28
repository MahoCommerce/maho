<?php

/**
 * Check that the token of the request can use the attributes or the sets of one entity type.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

namespace Mage\Eav\Api;

use Maho\ApiPlatform\Security\AdminAcl;
use Maho\ApiPlatform\Security\ApiUser;

/**
 * The security expression of an operation accepts a token that can use one entity type. This check then takes the
 * entity type of the request: an admin token needs the ACL resource of the admin page of the type, and a service
 * token needs the permission of the type, such as attributes/customer.write. A write changes all stores, so a token
 * with a store restriction can only read.
 */
trait EntityTypeAccessTrait
{
    abstract protected function requireUser(): ApiUser;

    abstract protected function assertUnrestricted(ApiUser $user): void;

    /**
     * @param class-string<Attribute>|class-string<AttributeSet> $resourceClass
     * @param 'read'|'write'|'delete' $operation
     * @throws \Mage_Core_Exception_Forbidden
     */
    private function checkEntityTypeAccess(string $resourceClass, string $entityTypeCode, string $operation): void
    {
        $user = $this->requireUser();
        if ($user->isApiUser()) {
            $permission = $resourceClass::PERMISSION_RESOURCE . "/{$entityTypeCode}.{$operation}";
            if (!$user->hasPermission($permission)) {
                throw new \Mage_Core_Exception_Forbidden(sprintf('The token does not have the permission "%s".', $permission));
            }
            if ($operation !== 'read') {
                $this->assertUnrestricted($user);
            }
            return;
        }
        if ($user->getAdminId() === null) {
            throw new \Mage_Core_Exception_Forbidden('This endpoint needs an admin token or a service token.');
        }

        $entityType = \Mage::getSingleton('eav/config')->getEntityType($entityTypeCode);
        AdminAcl::checkPath(\Mage::helper('eav')->getAdminPageSettings($entityType)->acl ?? $resourceClass::PRODUCT_ADMIN_RESOURCE);
    }
}
