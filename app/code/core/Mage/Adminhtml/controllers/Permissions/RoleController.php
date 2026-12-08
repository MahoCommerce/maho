<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Permissions_RoleController extends Mage_Adminhtml_Controller_Action
{
    public const string ADMIN_RESOURCE = 'system/acl/roles';

    /**
     * Preparing layout for output
     */
    protected function _initAction(): static
    {
        $this->loadLayout();
        $this->_setActiveMenu('system/acl/roles');
        $this->_addBreadcrumb($this->__('System'), $this->__('System'));
        $this->_addBreadcrumb($this->__('Permissions'), $this->__('Permissions'));
        $this->_addBreadcrumb($this->__('Roles'), $this->__('Roles'));
        return $this;
    }

    /**
     * Initialize role model by passed parameter in request
     */
    protected function _initRole(string $requestVariable = 'rid'): Mage_Admin_Model_Roles
    {
        $this->_title($this->__('System'))
             ->_title($this->__('Permissions'))
             ->_title($this->__('Roles'));

        $role = Mage::getModel('admin/roles')->load($this->getRequest()->getParam($requestVariable));
        // preventing edit of relation role
        if ($role->getId() && $role->getRoleType() != 'G') {
            $role->unsetData($role->getIdFieldName());
        }

        Mage::register('current_role', $role);
        return Mage::registry('current_role');
    }

    /**
     * Show grid with roles existing in systems
     */
    #[Maho\Config\Route('/admin/permissions_role/index')]
    public function indexAction(): void
    {
        $this->_title($this->__('System'))
             ->_title($this->__('Permissions'))
             ->_title($this->__('Roles'));

        $this->_initAction();
        $this->renderLayout();
    }

    /**
     * Action for ajax request from grid
     */
    #[Maho\Config\Route('/admin/permissions_role/roleGrid')]
    public function roleGridAction(): void
    {
        $this->loadLayout();
        $this->getResponse()->setBody($this->getLayout()->getBlock('adminhtml.permission.role.grid')->toHtml());
    }

    #[Maho\Config\Route('/admin/permissions_role/editRole')]
    public function editRoleAction(): void
    {
        $role = $this->_initRole();
        $this->_initAction();

        if ($role->getId()) {
            $breadCrumb      = $this->__('Edit Role');
            $breadCrumbTitle = $this->__('Edit Role');
        } else {
            $breadCrumb = $this->__('Add New Role');
            $breadCrumbTitle = $this->__('Add New Role');
        }

        $this->_title($role->getId() ? $role->getRoleName() : $this->__('New Role'));

        $this->_addBreadcrumb($breadCrumb, $breadCrumbTitle);

        $this->_addContent(
            $this->getLayout()->createBlock('adminhtml/permissions_buttons')
                ->setRoleId($role->getId())
                ->setRoleInfo($role)
                ->setTemplate('permissions/roleinfo.phtml'),
        );
        $this->_addJs(
            $this->getLayout()->createBlock('adminhtml/template')->setTemplate('permissions/role_users_grid_js.phtml'),
        );
        $this->renderLayout();
    }

    /**
     * Remove role action
     */
    #[Maho\Config\Route('/admin/permissions_role/delete')]
    public function deleteAction(): void
    {
        $role = $this->_initRole('role_id');
        if (!$role->getId()) {
            Mage::getSingleton('adminhtml/session')->addError($this->__('This Role no longer exists.'));
            $this->_redirect('*/*/');
            return;
        }

        //Validate current admin password
        $currentPassword = $this->getRequest()->getParam('current_password');
        $this->getRequest()->setParam('current_password', null);
        $result = $this->_validateCurrentPassword(is_string($currentPassword) ? $currentPassword : null);

        if (is_array($result)) {
            foreach ($result as $error) {
                $this->_getSession()->addError($error);
            }
            $this->_redirect('*/*/editrole', ['rid' => $role->getId()]);
            return;
        }

        $currentUser = Mage::getModel('admin/user')->setId(Mage::getSingleton('admin/session')->getUser()->getId());

        if (in_array($role->getId(), $currentUser->getRoles())) {
            Mage::getSingleton('adminhtml/session')->addError($this->__('Self-assigned roles cannot be deleted.'));
            $this->_redirect('*/*/editrole', ['rid' => $role->getId()]);
            return;
        }

        try {
            $role->delete();
            Mage::getSingleton('adminhtml/session')->addSuccess($this->__('The role has been deleted.'));
        } catch (Exception $e) {
            Mage::logException($e);
            Mage::getSingleton('adminhtml/session')->addError($this->__('An error occurred while deleting this role.'));
        }

        $this->_redirect('*/*/');
    }

    /**
     * Role form submit action to save or create new role
     */
    #[Maho\Config\Route('/admin/permissions_role/saveRole')]
    public function saveRoleAction(): void
    {
        $rid        = $this->getRequest()->getParam('role_id', false);
        $resource   = $this->getRequest()->getParam('resource', false);
        $resource   = explode(',', is_string($resource) ? $resource : '');
        $roleUsers  = $this->getRequest()->getParam('in_role_user');
        parse_str(is_string($roleUsers) ? $roleUsers : '', $roleUsers);
        $roleUsers = array_keys($roleUsers);

        $oldRoleUsers = $this->getRequest()->getParam('in_role_user_old');
        parse_str(is_string($oldRoleUsers) ? $oldRoleUsers : '', $oldRoleUsers);
        $oldRoleUsers = array_keys($oldRoleUsers);

        $isAll = $this->getRequest()->getParam('all');
        if ($isAll) {
            $resource = ['all'];
        }

        $role = $this->_initRole('role_id');
        if (!$role->getId() && $rid) {
            Mage::getSingleton('adminhtml/session')->addError($this->__('This Role no longer exists.'));
            $this->_redirect('*/*/');
            return;
        }

        //Validate current admin password
        $currentPassword = $this->getRequest()->getParam('current_password');
        $this->getRequest()->setParam('current_password', null);
        $result = $this->_validateCurrentPassword(is_string($currentPassword) ? $currentPassword : null);

        if (is_array($result)) {
            foreach ($result as $error) {
                $this->_getSession()->addError($error);
            }
            $this->_redirect('*/*/editrole', ['rid' => $rid]);
            return;
        }

        if ($this->_changesOwnRole($role, $roleUsers, $oldRoleUsers)) {
            $this->_getSession()->addError($this->__('You cannot change your own role.'));
            $this->_redirect('*/*/editrole', ['rid' => $rid]);
            return;
        }

        try {
            $roleName = $this->getRequest()->getParam('rolename', false);

            $role->setName($roleName)
                 ->setPid($this->getRequest()->getParam('parent_id', false))
                 ->setRoleType('G');
            Mage::dispatchEvent(
                'admin_permissions_role_prepare_save',
                ['object' => $role, 'request' => $this->getRequest()],
            );
            $role->save();

            Mage::getModel('admin/rules')
                ->setRoleId($role->getId() === null ? null : (int) $role->getId())
                ->setResources($resource)
                ->saveRel();

            foreach ($oldRoleUsers as $oUid) {
                $this->_deleteUserFromRole((int) $oUid, (int) $role->getId());
            }

            foreach ($roleUsers as $nRuid) {
                $this->_addUserToRole((int) $nRuid, (int) $role->getId());
            }

            Mage::getSingleton('adminhtml/session')->addSuccess($this->__('The role has been successfully saved.'));
        } catch (Mage_Core_Exception $e) {
            Mage::getSingleton('adminhtml/session')->addError($e->getMessage());
        } catch (Exception $e) {
            Mage::logException($e);
            Mage::getSingleton('adminhtml/session')->addError($this->__('An error occurred while saving this role.'));
        }

        $this->_redirect('*/*/');
    }

    /**
     * Action for ajax request from assigned users grid
     */
    #[Maho\Config\Route('/admin/permissions_role/editrolegrid')]
    public function editrolegridAction(): void
    {
        $this->getResponse()->setBody(
            $this->getLayout()->createBlock('adminhtml/permissions_role_grid_user')->toHtml(),
        );
    }

    /**
     * Return true when the save removes the current admin user from $role, or moves this user to $role.
     *
     * The save removes each user of $oldRoleUsers from the role and adds each user of $roleUsers. Adding a
     * user moves it from its current role.
     *
     * @param array<int|string> $roleUsers
     * @param array<int|string> $oldRoleUsers
     */
    protected function _changesOwnRole(Mage_Admin_Model_Roles $role, array $roleUsers, array $oldRoleUsers): bool
    {
        $userId = (int) Mage::getSingleton('admin/session')->getUser()->getId();
        $isMember = (int) $role->getId() > 0 && in_array(
            (int) $role->getId(),
            array_map(intval(...), Mage::getModel('admin/user')->setId($userId)->getRoles()),
            true,
        );
        $isAdded = in_array($userId, array_map(intval(...), $roleUsers), true);
        $isRemoved = in_array($userId, array_map(intval(...), $oldRoleUsers), true) && !$isAdded;

        return $isMember ? $isRemoved : $isAdded;
    }

    /**
     * Remove user from role
     *
     * @return true
     */
    protected function _deleteUserFromRole(int $userId, int $roleId): bool
    {
        try {
            Mage::getModel('admin/user')
                ->setRoleId($roleId)
                ->setUserId($userId)
                ->deleteFromRole();
        } catch (Exception $e) {
            throw $e;
        }
        return true;
    }

    /**
     * Assign user to role
     */
    protected function _addUserToRole(int $userId, int $roleId): bool
    {
        $user = Mage::getModel('admin/user')->load($userId);
        $user->setRoleId($roleId)->setUserId($userId);

        if ($user->roleUserExists() === true) {
            return false;
        }
        $user->add();
        return true;
    }

    /**
     * Action to refresh role-rule relations.
     * This method will make sure the rendered ACL resource tree checkboxes match the actual ACL permissions.
     * To be used after adding a new ACL resource via config
     */
    #[Maho\Config\Route('/admin/permissions_role/refreshRoles')]
    public function refreshRolesAction(): void
    {
        $resourceAcl = Mage::getResourceModel('admin/acl')->loadAcl();
        $roles = Mage::getResourceModel('admin/role_collection')->setRolesFilter()->getItems();
        try {
            foreach ($roles as $role) {
                $roleTypeId = $role->getRoleType() . $role->getRoleId();
                $selectedResourceIds = [];
                if ($resourceAcl->isAllowed($roleTypeId, 'all')) {
                    $selectedResourceIds = ['all'];
                } else {
                    foreach ($resourceAcl->getResources() as $resource) {
                        if ($resourceAcl->isAllowed($roleTypeId, $resource)) {
                            $selectedResourceIds[] = $resource;
                        }
                    }
                }

                Mage::getModel('admin/rules')
                    ->setRoleId($role->getId() === null ? null : (int) $role->getId())
                    ->setResources($selectedResourceIds)
                    ->saveRel();
            }

            $users = Mage::getResourceModel('admin/user_collection');
            foreach ($users as $user) {
                $user->getResource()->saveReloadAclFlag($user, 1);
            }

            Mage::getSingleton('adminhtml/session')->addSuccess($this->__('The roles have been refreshed.'));
        } catch (Mage_Core_Exception $e) {
            Mage::getSingleton('adminhtml/session')->addError($e->getMessage());
        } catch (Exception $e) {
            Mage::logException($e);
            Mage::getSingleton('adminhtml/session')->addError($this->__('An error occurred while refreshing roles.'));
        }

        $this->_redirect('*/*/');
    }
}
