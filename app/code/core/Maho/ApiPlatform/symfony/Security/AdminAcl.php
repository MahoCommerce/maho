<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

namespace Maho\ApiPlatform\Security;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Static helper for inline admin-ACL checks.
 *
 * Mirrors `Mage_Adminhtml_Controller_Action::_isAllowed()`. Call from any
 * request-time code (handler methods, action methods, processors) that needs
 * to gate work behind the admin's Maho ACL:
 *
 *     AdminAcl::checkResource(\Mage\Sales\Api\Order::class);
 *     AdminAcl::checkPath(CustomerSegment::ACL_DELETE);
 *
 * The check reads the resource class's ADMIN_RESOURCE constant and calls
 * Mage::getSingleton('admin/session')->isAllowed() against it. The check is
 * a no-op if the current request isn't authenticated as an admin (so customer
 * and API-user tokens fall through to their own permission systems).
 *
 * Why static and not a Symfony service: this is meant to be a one-line
 * inline gate that any module's handler can drop in, with no constructor
 * plumbing. Modules don't need to register anything centrally, they just
 * import the resource class they're acting on and call this helper.
 */
final class AdminAcl
{
    /**
     * Throw 403 if the current request is an admin token whose ACL doesn't
     * permit the resource class's ADMIN_RESOURCE.
     *
     * @param class-string $resourceClass A class declaring `public const ADMIN_RESOURCE = '…';`, or a list of paths
     */
    public static function checkResource(string $resourceClass): void
    {
        if (!\Mage::getSingleton('admin/session')->getUser()) {
            // Not an admin context, let other gates handle this request.
            return;
        }

        $aclPaths = OperationAccessChecker::resolveAdminResources($resourceClass);
        if ($aclPaths === []) {
            // Default-deny: the resource didn't declare ADMIN_RESOURCE, so
            // it isn't an admin-callable surface. Same policy as
            // AdminAclListener for the REST surface.
            throw new AccessDeniedHttpException(
                sprintf('%s declares no ADMIN_RESOURCE constant.', $resourceClass),
            );
        }

        self::checkAnyPath($aclPaths);
    }

    /**
     * Throw 403 if the current request is an admin token whose ACL does not permit $aclPath.
     * Use it for an action that has its own ACL path, such as customer/customersegmentation/delete.
     */
    public static function checkPath(string $aclPath): void
    {
        self::checkAnyPath([$aclPath]);
    }

    /**
     * Throw 403 if the current request is an admin token whose ACL permits no path of $aclPaths. An empty list
     * needs no path.
     *
     * @param list<string> $aclPaths
     */
    public static function checkAnyPath(array $aclPaths): void
    {
        $session = \Mage::getSingleton('admin/session');
        if ($aclPaths !== [] && $session->getUser() && !array_any($aclPaths, static fn(string $path): bool => $session->isAllowed($path))) {
            throw new AccessDeniedHttpException(
                sprintf('Your admin role does not grant access to "%s".', implode('" or "', $aclPaths)),
            );
        }
    }
}
