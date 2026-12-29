<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Index
 */

declare(strict_types=1);

use Mage_Adminhtml_Block_Widget_Grid_Massaction_Abstract as MassAction;

class Mage_Index_Block_Adminhtml_Process_Grid extends Mage_Adminhtml_Block_Widget_Grid
{
    protected ?Mage_Index_Model_Process $_processModel = null;

    /**
     * Mass-action block
     */
    #[\Override]
    protected string $_massactionBlockName = 'index/adminhtml_process_grid_massaction';

    public function __construct()
    {
        parent::__construct();
        $this->_processModel = Mage::getSingleton('index/process');
        $this->setId('indexer_processes_grid');
        $this->setDefaultSort('ended_at');
        $this->_filterVisibility = false;
        $this->_pagerVisibility  = false;
    }

    /**
     * Prepare grid collection
     */
    #[\Override]
    protected function _prepareCollection(): static
    {
        $collection = Mage::getResourceModel('index/process_collection');
        $this->setCollection($collection);
        parent::_prepareCollection();

        return $this;
    }

    /**
     * Add name and description to collection elements
     */
    #[\Override]
    protected function _afterLoadCollection(): static
    {
        /** @var Mage_Index_Model_Resource_Event $eventResource */
        $eventResource = Mage::getResourceSingleton('index/event');
        /** @var Mage_Index_Model_Process $item */
        foreach ($this->_collection as $key => $item) {
            if (!$item->getIndexer()->isVisible()) {
                $this->_collection->removeItemByKey($key);
                continue;
            }
            $item->setName($item->getIndexer()->getName());
            $item->setDescription($item->getIndexer()->getDescription());
            $item->setUpdateRequired(match (true) {
                $eventResource->hasFailedEvents($item) => 2,
                $eventResource->hasUnprocessedEvents($item) => 1,
                default => 0,
            });
            if ($item->isLocked()) {
                $item->setStatus(Mage_Index_Model_Process::STATUS_RUNNING);
            }
        }
        return $this;
    }

    /**
     * Prepare grid columns
     */
    #[\Override]
    protected function _prepareColumns(): static
    {
        $this->addColumn('indexer_code', [
            'header'    => Mage::helper('index')->__('Index'),
            'width'     => '180',
            'align'     => 'left',
            'index'     => 'name',
            'sortable'  => false,
        ]);

        $this->addColumn('description', [
            'header'    => Mage::helper('index')->__('Description'),
            'align'     => 'left',
            'index'     => 'description',
            'sortable'  => false,
        ]);

        $this->addColumn('mode', [
            'header'    => Mage::helper('index')->__('Mode'),
            'width'     => '150',
            'align'     => 'left',
            'index'     => 'mode',
            'type'      => 'options',
            'options'   => $this->_processModel->getModesOptions(),
        ]);

        $this->addColumn('status', [
            'header'    => Mage::helper('index')->__('Status'),
            'width'     => '120',
            'align'     => 'left',
            'index'     => 'status',
            'type'      => 'options',
            'options'   => $this->_processModel->getStatusesOptions(),
            'frame_callback' => $this->decorateStatus(...),
        ]);

        $this->addColumn('update_required', [
            'header'    => Mage::helper('index')->__('Update Required'),
            'sortable'  => false,
            'width'     => '120',
            'align'     => 'left',
            'index'     => 'update_required',
            'type'      => 'options',
            'options'   => $this->_processModel->getUpdateRequiredOptions(),
            'frame_callback' => $this->decorateUpdateRequired(...),
        ]);

        $this->addColumn('ended_at', [
            'header'    => Mage::helper('index')->__('Updated At'),
            'type'      => 'datetime',
            'align'     => 'left',
            'index'     => 'ended_at',
            'frame_callback' => $this->decorateDate(...),
        ]);

        $this->addColumn(
            'action',
            [
                'width'     => '100',
                'type'      => 'action',
                'getter'    => 'getId',
                'actions'   => [
                    [
                        'caption'   => Mage::helper('index')->__('Reindex Data'),
                        'url'       => '#',
                        'onclick'   => 'indexReindexProcess($process_id); return false;',
                    ],
                ],
                'is_system' => true,
            ],
        );

        parent::_prepareColumns();

        return $this;
    }

    /**
     * Decorate status column values
     */
    public function decorateStatus(string $value, Mage_Index_Model_Process $row, Mage_Adminhtml_Block_Widget_Grid_Column $column, bool $isExport): string
    {
        $class = '';
        switch ($row->getStatus()) {
            case Mage_Index_Model_Process::STATUS_PENDING:
                $class = 'grid-severity-notice';
                break;
            case Mage_Index_Model_Process::STATUS_RUNNING:
                $class = 'grid-severity-major';
                break;
            case Mage_Index_Model_Process::STATUS_REQUIRE_REINDEX:
                $class = 'grid-severity-critical';
                break;
        }
        return '<span class="' . $class . '"><span>' . $value . '</span></span>';
    }

    /**
     * Decorate "Update Required" column values
     */
    public function decorateUpdateRequired(string $value, Mage_Index_Model_Process $row, Mage_Adminhtml_Block_Widget_Grid_Column $column, bool $isExport): string
    {
        $class = '';
        switch ($row->getUpdateRequired()) {
            case 0:
                $class = 'grid-severity-notice';
                break;
            case 1:
            case 2:
                $class = 'grid-severity-critical';
                break;
        }
        return '<span class="' . $class . '"><span>' . $value . '</span></span>';
    }

    /**
     * Decorate last run date coumn
     */
    public function decorateDate(string $value, Mage_Index_Model_Process $row, Mage_Adminhtml_Block_Widget_Grid_Column $column, bool $isExport): string
    {
        if (!$value) {
            return $this->__('Never');
        }
        return $value;
    }

    #[\Override]
    public function getRowUrl(\Maho\DataObject $row): string
    {
        return $this->getUrl('*/*/edit', ['process' => $row->getId()]);
    }

    /**
     * Add mass-actions to grid
     */
    #[\Override]
    protected function _prepareMassaction(): static
    {
        $this->setMassactionIdField('process_id');
        $this->getMassactionBlock()->setFormFieldName('process');

        // Reindexing answers with a run token instead of redirecting, so the dialog can take over
        $this->getMassactionBlock()->setUseAjax(true);

        $modeOptions = Mage::getModel('index/process')->getModesOptions();

        $this->getMassactionBlock()->addItem(MassAction::CHANGE_MODE, [
            'label'         => Mage::helper('index')->__('Change Index Mode'),
            'url'           => $this->getUrl('*/*/massChangeMode'),
            'complete'      => 'indexMassChangeModeComplete',
            'additional'    => [
                'mode'      => [
                    'name'      => 'index_mode',
                    'type'      => 'select',
                    'class'     => 'required-entry',
                    'label'     => Mage::helper('index')->__('Index mode'),
                    'values'    => $modeOptions,
                ],
            ],
        ]);

        $this->getMassactionBlock()->addItem(MassAction::REINDEX, [
            'label'    => Mage::helper('index')->__('Reindex Data'),
            'url'      => $this->getUrl('*/*/massReindex'),
            'complete' => 'indexReindexMassComplete',
            'selected' => true,
        ]);

        return $this;
    }
}
