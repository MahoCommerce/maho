<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The VAT validation endpoint calls VIES. Only a role that can open a page with a VAT check may call it:
 * the General section of the configuration, an order address form or the address tab of a customer.
 */

/**
 * Log in an admin user whose role allows the given resources and all their parents, as the role editor saves it.
 *
 * @param list<string> $resources
 */
function validateVatAclLogin(array $resources): void
{
    $acl = Mage::getModel('admin/acl');
    Mage::getSingleton('admin/config')->loadAclResources($acl);

    $allowed = ['admin' => true];
    foreach ($resources as $resource) {
        $path = 'admin';
        foreach (explode('/', $resource) as $part) {
            $path .= '/' . $part;
            if (!$acl->hasResource($path)) {
                throw new RuntimeException("Unknown ACL resource $path");
            }
            $allowed[$path] = true;
        }
    }

    $rules = [];
    foreach ($acl->getResources() as $resourceId) {
        $rules[] = [
            'role_type' => 'G',
            'role_id' => 900101,
            'resource_id' => $resourceId,
            'privileges' => '',
            'assert_id' => 0,
            'permission' => isset($allowed[$resourceId]) ? 'allow' : 'deny',
        ];
    }

    $resource = Mage::getResourceModel('admin/acl');
    $resource->loadRoles($acl, [
        ['role_id' => 900101, 'parent_id' => 0, 'role_type' => 'G', 'user_id' => 0],
        ['role_id' => 900102, 'parent_id' => 900101, 'role_type' => 'U', 'user_id' => 900103],
    ]);
    $resource->loadRules($acl, $rules);

    $session = Mage::getSingleton('admin/session');
    $session->setUser(Mage::getModel('admin/user')->setUserId(900103));
    $session->setAcl($acl);
}

afterEach(function (): void {
    $session = Mage::getSingleton('admin/session');
    $session->setUser(null);
    $session->setAcl(null);
});

it('allows each VAT validation action only to the roles of the pages that call it', function (string $action, array $granted, bool $expected): void {
    validateVatAclLogin($granted);
    $controller = new Mage_Adminhtml_Customer_System_Config_ValidatevatController(
        (new Mage_Core_Controller_Request_Http())->setActionName($action),
        new Mage_Core_Controller_Response_Http(),
    );

    expect((fn(): bool => $this->_isAllowed())->call($controller))->toBe($expected);
})->with(function (): Generator {
    $orderResources = ['sales/order/actions/create', 'sales/order/actions/reorder', 'sales/order/actions/edit'];

    yield 'validate allowed with the General section' => ['validate', ['system/config/general'], true];
    yield 'validate allowed with Manage Customers' => ['validate', ['customer/manage'], true];
    foreach ($orderResources as $resource) {
        yield "validate allowed with $resource" => ['validate', [$resource], true];
        yield "validateAdvanced allowed with $resource" => ['validateAdvanced', [$resource], true];
    }

    yield 'validate denied with another configuration section' => ['validate', ['system/config/contacts'], false];
    yield 'validate denied with the Customer Configuration section' => ['validate', ['system/config/customer'], false];
    yield 'validate denied with order view' => ['validate', ['sales/order/actions/view'], false];
    yield 'validateAdvanced denied with the General section' => ['validateAdvanced', ['system/config/general'], false];
    yield 'validateAdvanced denied with another configuration section' => ['validateAdvanced', ['system/config/contacts'], false];
    yield 'validateAdvanced denied with Manage Customers' => ['validateAdvanced', ['customer/manage'], false];
});
