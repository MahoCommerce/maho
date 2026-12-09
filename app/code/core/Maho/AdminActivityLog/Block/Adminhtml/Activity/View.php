<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_AdminActivityLog
 */

declare(strict_types=1);

class Maho_AdminActivityLog_Block_Adminhtml_Activity_View extends Mage_Adminhtml_Block_Widget_Form_Container
{
    public function __construct()
    {
        $this->_objectId = 'activity_id';
        $this->_controller = 'adminhtml_activity';
        $this->_blockGroup = 'adminactivitylog';
        $this->_mode = 'view';

        parent::__construct();

        $this->_removeButton('save');
        $this->_removeButton('delete');
        $this->_removeButton('reset');

        $this->_updateButton('back', 'label', Mage::helper('adminactivitylog')->__('Back'));
        $this->_updateButton('back', 'onclick', 'setLocation(\'' . $this->getUrl('*/*/index') . '\')');
    }

    #[\Override]
    public function getHeaderText(): string
    {
        $activity = Mage::registry('current_activity');
        if ($activity && $activity->getId()) {
            return Mage::helper('adminactivitylog')->__('View Activity Log Entry #%s', $activity->getId());
        }
        return '';
    }

}
