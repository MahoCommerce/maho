<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Permissions_Role_Grid_User extends Mage_Adminhtml_Block_Widget_Grid
{
    public function __construct()
    {
        parent::__construct();
        $this->setDefaultSort('role_user_id');
        $this->setDefaultDir('asc');
        $this->setId('roleUserGrid');
        $this->setDefaultFilter(['in_role_users' => 1]);
        $this->setUseAjax();
    }

    #[\Override]
    protected function _prepareCollection(): static
    {
        $roleId = $this->getRequest()->getParam('rid');
        Mage::register('RID', $roleId);
        $collection = Mage::getModel('admin/roles')->getUsersCollection();
        $this->setCollection($collection);
        return parent::_prepareCollection();
    }

    #[\Override]
    protected function _prepareColumns(): static
    {
        $this->addColumn('in_role_users', [
            'header_css_class' => 'a-center',
            'type'      => 'checkbox',
            'name'      => 'in_role_users',
            'values'    => $this->_getUsers(),
            'align'     => 'center',
            'index'     => 'user_id',
            'filter_condition_callback' => $this->filterByRoleMembership(...),
        ]);

        $this->addColumn('role_user_id', [
            'header'    => Mage::helper('adminhtml')->__('User ID'),
            'width'     => 5,
            'align'     => 'left',
            'index'     => 'user_id',
        ]);

        $this->addColumn('role_user_username', [
            'header'    => Mage::helper('adminhtml')->__('User Name'),
            'align'     => 'left',
            'index'     => 'username',
        ]);

        $this->addColumn('role_user_firstname', [
            'header'    => Mage::helper('adminhtml')->__('First Name'),
            'align'     => 'left',
            'index'     => 'firstname',
        ]);

        $this->addColumn('role_user_lastname', [
            'header'    => Mage::helper('adminhtml')->__('Last Name'),
            'align'     => 'left',
            'index'     => 'lastname',
        ]);

        $this->addColumn('role_user_email', [
            'header'    => Mage::helper('adminhtml')->__('Email'),
            'width'     => 40,
            'align'     => 'left',
            'index'     => 'email',
        ]);

        $this->addColumn('role_user_is_active', [
            'header'    => Mage::helper('adminhtml')->__('Status'),
            'index'     => 'is_active',
            'align'     => 'left',
            'type'      => 'options',
            'options'   => ['1' => Mage::helper('adminhtml')->__('Active'), '0' => Mage::helper('adminhtml')->__('Inactive')],
        ]);

        /*
         $this->addColumn('grid_actions',
             [
                 'header'=>Mage::helper('adminhtml')->__('Actions'),
                 'width'=>5,
                 'sortable'=>false,
                 'filter'    =>false,
                 'type' => 'action',
                 'actions'   => [
                                     [
                                         'caption' => Mage::helper('adminhtml')->__('Remove'),
                                         'onClick' => 'role.deleteFromRole($role_id);'
                                     ]
                                 ]
             ]
         );
         */

        return parent::_prepareColumns();
    }

    #[\Override]
    public function getGridUrl(): string
    {
        $roleId = $this->getRequest()->getParam('rid');
        return $this->getUrl('*/*/editrolegrid', ['rid' => $roleId]);
    }

    /**
     * Return the IDs of the users of the role: the IDs that the request sends, or else the saved IDs
     *
     * @return list<int>
     */
    public function _getUsers(): array
    {
        $users = $this->getRequest()->getParam('in_role_user');
        if ($users != '') {
            return array_values(array_map(intval(...), array_filter((array) $users, is_string(...))));
        }
        $roleId = ($this->getRequest()->getParam('rid') > 0) ? $this->getRequest()->getParam('rid') : Mage::registry('RID');
        return array_values(array_map(intval(...), Mage::getModel('admin/roles')->setId($roleId)->getRoleUsers()));
    }

    /**
     * Role user IDs as a JSON object with the IDs as keys, for the grid script
     */
    public function getUsersAsJson(): string
    {
        return Mage::helper('core')->jsonEncode((object) array_fill_keys($this->_getUsers(), 0));
    }

    private function filterByRoleMembership(Mage_Admin_Model_Resource_Roles_User_Collection $collection, Mage_Adminhtml_Block_Widget_Grid_Column $column): void
    {
        $inRoleIds = $this->_getUsers();
        if (empty($inRoleIds)) {
            $inRoleIds = 0;
        }
        if ($column->getFilter()->getValue()) {
            $collection->addFieldToFilter('user_id', ['in' => $inRoleIds]);
        } elseif ($inRoleIds) {
            $collection->addFieldToFilter('user_id', ['nin' => $inRoleIds]);
        }
    }
}
