<?php

/**
 * Edit page of a scheduled assistant task.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Ai
 */

declare(strict_types=1);

class Maho_Ai_Block_Adminhtml_Schedule_Edit extends Mage_Adminhtml_Block_Widget_Form_Container
{
    public function __construct()
    {
        parent::__construct();

        $this->_objectId = 'id';
        $this->_blockGroup = 'ai';
        $this->_controller = 'adminhtml_schedule';

        $schedule = Mage::registry('ai_task_schedule');
        if ($schedule instanceof Maho_Ai_Model_Task_Schedule && $schedule->getId()) {
            $this->_addButton('run', [
                'label' => Mage::helper('ai')->__('Run Now'),
                'onclick' => Mage::helper('core/js')->getSetLocationJs($this->getUrl('*/*/run', ['id' => $schedule->getId()])),
            ], -1);
        }
    }

    #[\Override]
    public function getHeaderText(): string
    {
        $schedule = Mage::registry('ai_task_schedule');
        if ($schedule instanceof Maho_Ai_Model_Task_Schedule && $schedule->getId()) {
            return Mage::helper('ai')->__("Edit Scheduled Task '%s'", $this->escapeHtml((string) $schedule->getTitle()));
        }

        return Mage::helper('ai')->__('New Scheduled Task');
    }
}
