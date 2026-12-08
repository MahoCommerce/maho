<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Page_Header extends Mage_Adminhtml_Block_Template
{
    public function __construct()
    {
        parent::__construct();
        $this->setTemplate('page/header.phtml');
    }

    public function getHomeLink(): string
    {
        return $this->getUrl('adminhtml');
    }

    public function getUser(): ?Mage_Admin_Model_User
    {
        return Mage::getSingleton('admin/session')->getUser();
    }

    public function getLogoutLink(): string
    {
        return $this->getUrl('adminhtml/index/logout');
    }
}
