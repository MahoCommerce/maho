<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Block_System_Convert_Profile_Run extends Mage_Adminhtml_Block_Abstract
{
    /**
     * Flag for batch model
     * @var bool
     */
    protected $_batchModelPrepared = false;
    /**
     * Batch model instance
     * @var Mage_Dataflow_Model_Batch
     */
    protected $_batchModel = null;
    /**
     * Preparing batch model (initialization)
     * @return $this
     */
    protected function _prepareBatchModel(): static
    {
        if ($this->_batchModelPrepared) {
            return $this;
        }
        $this->setShowFinished(true);
        $batchModel = Mage::getSingleton('dataflow/batch');
        $this->_batchModel = $batchModel;
        if ($batchModel->getId()) {
            if ($batchModel->getAdapter()) {
                $this->setBatchModelHasAdapter(true);
                $numberOfRecords = $this->getProfile()->getData('gui_data/import/number_of_records');
                if (!$numberOfRecords) {
                    $batchParams = $batchModel->getParams();
                    $numberOfRecords = $batchParams['number_of_records'] ?? 1;
                }
                $this->setNumberOfRecords($numberOfRecords);
                $this->setShowFinished(false);
                $batchImportModel = $batchModel->getBatchImportModel();
                $importIds = $batchImportModel->getIdCollection();
                $this->setBatchItemsCount(count($importIds));
                $this->setBatchConfig(
                    [
                        'styles' => [
                            'error' => [
                                'icon' => 'data:image/svg+xml,' . rawurlencode(Mage::helper('core')->getIconSvg('exclamation-circle')),
                                'bg'   => '#FDD',
                            ],
                            'message' => [
                                'icon' => 'data:image/svg+xml,' . rawurlencode(Mage::helper('core')->getIconSvg('circle-check')),
                                'bg'   => '#DDF',
                            ],
                            'loader'  => Mage::getDesign()->getSkinUrl('images/loading.svg'),
                        ],
                        'template' => '<li style="#{style}" id="#{id}">'
                                    . '<img id="#{id}_img" src="#{image}" class="v-middle" style="margin-right:5px">'
                                    . '<span id="#{id}_status" class="text">#{text}</span>'
                                    . '</li>',
                        'text'     => $this->__('Processed <strong>%s%% %s/%d</strong> records', '#{percent}', '#{updated}', $this->getBatchItemsCount()),
                        'successText'  => $this->__('Imported <strong>%s</strong> records', '#{updated}'),
                    ],
                );
                $jsonIds = array_chunk($importIds, $numberOfRecords);
                $importData = [];
                foreach ($jsonIds as $ids) {
                    $importData[] = [
                        'batch_id'   => $batchModel->getId(),
                        'rows[]'     => $ids,
                    ];
                }
                $this->setImportData($importData);
            } else {
                $this->setBatchModelHasAdapter(false);
                $batchModel->delete();
            }
        }
        $this->_batchModelPrepared = true;
        return $this;
    }
    /**
     * Return a batch model instance
     * @return Mage_Dataflow_Model_Batch
     */
    protected function _getBatchModel()
    {
        return $this->_batchModel;
    }
    /**
     * Return a batch model config JSON
     * @return string
     */
    public function getBatchConfigJson()
    {
        return Mage::helper('core')->jsonEncode(
            $this->getBatchConfig(),
        );
    }
    /**
     * Get a profile
     * @return object
     */
    public function getProfile()
    {
        return Mage::registry('current_convert_profile');
    }
    /**
     * Generating form key
     * @return string
     */
    #[\Override]
    public function getFormKey()
    {
        return Mage::getSingleton('core/session')->getFormKey();
    }
    /**
     * Return batch model and initialize it if need
     * @return Mage_Dataflow_Model_Batch
     */
    public function getBatchModel()
    {
        return $this->_prepareBatchModel()
            ->_getBatchModel();
    }
    /**
     * Generating exceptions data
     *
     * @return list<array{style: string, src: string, message: string, position: ?string}>
     */
    public function getExceptions(): array
    {
        if (!is_null(parent::getExceptions())) {
            return parent::getExceptions();
        }
        $exceptions = [];
        $this->getProfile()->run();
        foreach ($this->getProfile()->getExceptions() as $e) {
            switch ($e->getLevel()) {
                case \Maho\Convert\Exception::FATAL:
                    $iconSvg = Mage::helper('core')->getIconSvg('alert-circle');
                    $liStyle = 'background-color:#FBB; ';
                    break;
                case \Maho\Convert\Exception::ERROR:
                    $iconSvg = Mage::helper('core')->getIconSvg('alert-circle');
                    $liStyle = 'background-color:#FDD; ';
                    break;
                case \Maho\Convert\Exception::WARNING:
                    $iconSvg = Mage::helper('core')->getIconSvg('alert-triangle');
                    $liStyle = 'background-color:#FFD; ';
                    break;
                case \Maho\Convert\Exception::NOTICE:
                default:
                    $iconSvg = Mage::helper('core')->getIconSvg('circle-check');
                    $liStyle = 'background-color:#DDF; ';
                    break;
            }
            $exceptions[] = [
                'style'     => $liStyle,
                'src'       => 'data:image/svg+xml,' . rawurlencode($iconSvg),
                'message'   => $e->getMessage(),
                'position' => $e->getPosition(),
            ];
        }
        parent::setExceptions($exceptions);
        return $exceptions;
    }
}
