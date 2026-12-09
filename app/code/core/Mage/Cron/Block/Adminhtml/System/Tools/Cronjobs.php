<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Cron
 */

declare(strict_types=1);

class Mage_Cron_Block_Adminhtml_System_Tools_Cronjobs extends Mage_Adminhtml_Block_Widget_Grid_Container
{
    public function __construct()
    {
        $this->_blockGroup = 'cron';
        $this->_controller = 'adminhtml_system_tools_cronjobs';
        $this->_headerText = Mage::helper('cron')->__('Cron Jobs');
        parent::__construct();
        $this->_removeButton('add');

        $this->_addButton('clear_history', [
            'label' => Mage::helper('cron')->__('Clear History'),
            'onclick' => "setLocation('{$this->getUrl('*/*/clearHistory')}')",
            'class' => 'delete',
        ]);
    }
}
