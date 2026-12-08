<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Permissions_User_Edit_Tab_Roles extends Mage_Adminhtml_Block_Widget_Grid
{
    public function __construct()
    {
        parent::__construct();
        $this->setId('permissionsUserRolesGrid');
        $this->setDefaultSort('sort_order');
        $this->setDefaultDir('asc');
        //$this->setDefaultFilter(array('assigned_user_role'=>1));
        $this->setTitle(Mage::helper('adminhtml')->__('User Roles Information'));
        $this->setUseAjax();
    }

    #[\Override]
    protected function _prepareCollection(): static
    {
        $collection = Mage::getResourceModel('admin/role_collection');
        $collection->setRolesFilter();
        $this->setCollection($collection);
        return parent::_prepareCollection();
    }

    #[\Override]
    protected function _prepareColumns(): static
    {
        $this->addColumn('assigned_user_role', [
            'header_css_class' => 'a-center',
            'header'    => Mage::helper('adminhtml')->__('Assigned'),
            'type'      => 'radio',
            'html_name' => 'roles[]',
            'values'    => $this->_getSelectedRoles(),
            'align'     => 'center',
            'index'     => 'role_id',
            'filter_condition_callback' => $this->filterByUserAssignment(...),
        ]);

        /*$this->addColumn('role_id', array(
            'header'    =>Mage::helper('adminhtml')->__('Role ID'),
            'index'     =>'role_id',
            'align'     => 'right',
            'width'    => '50px'
        ));*/

        $this->addColumn('role_name', [
            'header'    => Mage::helper('adminhtml')->__('Role Name'),
            'index'     => 'role_name',
        ]);

        return parent::_prepareColumns();
    }

    #[\Override]
    public function getGridUrl(): string
    {
        return $this->getUrl('*/*/rolesGrid', ['user_id' => Mage::registry('permissions_user')->getUserId()]);
    }

    /**
     * Return the IDs of the roles of the user: the IDs that the request sends, or else the saved IDs
     *
     * @return list<int>
     */
    public function _getSelectedRoles(): array
    {
        $roles = $this->getRequest()->getParam('user_roles');
        if ($roles != '') {
            return array_values(array_map(intval(...), array_filter((array) $roles, is_string(...))));
        }
        /** @var Mage_Admin_Model_User $user */
        $user = Mage::registry('permissions_user');
        //checking if we have this data and we
        //don't need load it through resource model
        if ($user->hasData('roles')) {
            return array_values(array_map(intval(...), array_filter((array) $user->getData('roles'), is_string(...))));
        }
        return array_values(array_map(intval(...), $user->getRoles()));
    }

    /**
     * Selected role IDs as a JSON object with the IDs as keys, for the grid script
     */
    public function getSelectedRolesAsJson(): string
    {
        return Mage::helper('core')->jsonEncode((object) array_fill_keys($this->_getSelectedRoles(), 0));
    }

    private function filterByUserAssignment(Mage_Admin_Model_Resource_Role_Collection $collection, Mage_Adminhtml_Block_Widget_Grid_Column $column): void
    {
        $userRoles = $this->_getSelectedRoles();
        if (empty($userRoles)) {
            $userRoles = 0;
        }
        if ($column->getFilter()->getValue()) {
            $collection->addFieldToFilter('role_id', ['in' => $userRoles]);
        } elseif ($userRoles) {
            $collection->addFieldToFilter('role_id', ['nin' => $userRoles]);
        }
    }
}
