<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Index
 */

use Maho\Job\StepState;

/**
 * @phpstan-import-type ProgressRecord from Mage_Index_Model_Progress
 */
class Mage_Index_Adminhtml_ProcessController extends Mage_Adminhtml_Controller_Action
{
    public const string ADMIN_RESOURCE = 'system/index';

    /**
     * Initialize process object by request
     *
     * @return Mage_Index_Model_Process|false
     */
    protected function _initProcess(): \Mage_Index_Model_Process|false
    {
        try {
            return $this->processService()->getById((int) $this->getRequest()->getParam('process'));
        } catch (Mage_Core_Exception_NoSuchEntity) {
            return false;
        }
    }

    /**
     * Display processes grid action
     */
    #[Maho\Config\Route('/admin/process/list')]
    public function listAction(): void
    {
        $this->_title($this->__('System'))->_title($this->__('Index Management'));

        $this->loadLayout();
        $this->_setActiveMenu('system/index');
        $this->renderLayout();
    }

    /**
     * Process detail and edit action
     */
    #[Maho\Config\Route('/admin/process/edit')]
    public function editAction(): void
    {
        /** @var Mage_Index_Model_Process $process */
        $process = $this->_initProcess();
        if ($process) {
            $this
                ->_title($process->getIndexCode())
                ->_title($this->__('System'))
                ->_title($this->__('Index Management'))
                ->_title($this->__($process->getIndexer()->getName()));

            Mage::register('current_index_process', $process);
            $this
                ->loadLayout()
                ->_setActiveMenu('system/index')
                ->renderLayout();
        } else {
            $this->_getSession()->addError(
                Mage::helper('index')->__('Cannot initialize the indexer process.'),
            );
            $this->_redirect('*/*/list');
        }
    }

    /**
     * Save process data
     */
    #[Maho\Config\Route('/admin/process/save')]
    public function saveAction(): void
    {
        /** @var Mage_Index_Model_Process $process */
        $process = $this->_initProcess();
        if ($process) {
            $mode = $this->getRequest()->getPost('mode');
            try {
                if ($mode) {
                    $this->processService()->setMode($process, (string) $mode);
                }
                $this->_getSession()->addSuccess(
                    Mage::helper('index')->__('The index has been saved.'),
                );
            } catch (Mage_Core_Exception $e) {
                $this->_getSession()->addError($e->getMessage());
            } catch (Exception $e) {
                $this->_getSession()->addException(
                    $e,
                    Mage::helper('index')->__('There was a problem with saving process.'),
                );
            }
            $this->_redirect('*/*/list');
        } else {
            $this->_getSession()->addError(
                Mage::helper('index')->__('Cannot initialize the indexer process.'),
            );
            $this->_redirect('*/*/list');
        }
    }

    /**
     * Reindex all data what process is responsible
     */
    #[Maho\Config\Route('/admin/process/reindexProcess')]
    public function reindexProcessAction(): void
    {
        /** @var Mage_Index_Model_Process $process */
        $process = $this->_initProcess();
        if (!$process) {
            $this->getResponse()->setBodyJson([
                'error' => true,
                'message' => Mage::helper('index')->__('Cannot initialize the indexer process.'),
            ]);
            return;
        }

        $this->_startReindex([$process->getId()]);
    }

    /**
     * Reindex pending events for index process
     */
    #[Maho\Config\Route('/admin/process/reindexEvents')]
    public function reindexEventsAction(): void {}

    /**
     * Rebuild all processes index
     */
    #[Maho\Config\Route('/admin/process/reindexAll')]
    public function reindexAllAction(): void
    {
        $this->_startReindex(null);
    }

    /**
     * Mass rebuild selected processes index
     */
    #[Maho\Config\Route('/admin/process/massReindex')]
    public function massReindexAction(): void
    {
        $processIds = $this->getRequest()->getParam('process');
        if (empty($processIds) || !is_array($processIds)) {
            $this->getResponse()->setBodyJson([
                'error' => true,
                'message' => Mage::helper('index')->__('Please select Indexes'),
            ]);
            return;
        }

        $this->_startReindex($processIds);
    }

    /**
     * Report the state of a backgrounded reindex run
     */
    #[Maho\Config\Route('/admin/process/reindexStatus')]
    public function reindexStatusAction(): void
    {
        try {
            /** @var Mage_Index_Model_Progress $progress */
            $progress = Mage::getModel('index/progress');
            $record = $progress->setToken((string) $this->getRequest()->getParam('token'))->read();
        } catch (Mage_Core_Exception $e) {
            $this->getResponse()->setBodyJson(['error' => true, 'message' => $e->getMessage()]);
            return;
        }

        if (!$record) {
            $this->getResponse()->setBodyJson([
                'error' => true,
                'message' => Mage::helper('index')->__('Unknown reindex run.'),
            ]);
            return;
        }

        $this->getResponse()->setBodyJson($this->_detectInterruptedRun($record));
    }

    /**
     * Kick off a reindex that outlives the request.
     *
     * The client gets the run token straight away and polls reindexStatus for the rest; a null
     * $processIds means every visible index.
     *
     * @param array<int|string>|null $processIds
     */
    protected function _startReindex(?array $processIds): void
    {
        /** @var Mage_Index_Model_Runner $runner */
        $runner = Mage::getModel('index/runner');
        $queue = $this->processService()->getQueue($processIds);

        if (!$queue) {
            $this->getResponse()->setBodyJson([
                'error' => true,
                'message' => Mage::helper('index')->__('Cannot initialize the indexer process.'),
            ]);
            return;
        }

        Mage_Index_Model_Progress::cleanupStale();

        /** @var Mage_Index_Model_Progress $progress */
        $progress = Mage::getModel('index/progress');
        $progress->init($runner->getSteps($queue));

        $this->_sendAndDetach($progress->toArray());

        try {
            $runner->run($queue, $progress);
        } catch (Throwable $e) {
            Mage::logException($e);
        } finally {
            $this->_endRequest();
        }
    }

    /**
     * Answer the client with $record now, and keep the request alive for the reindex.
     *
     * @param ProgressRecord $record
     */
    protected function _sendAndDetach(array $record): void
    {
        $this->getResponse()->sendJsonAndDetach($record);
    }

    /**
     * End the request, so that the framework does not send a second response.
     */
    protected function _endRequest(): void
    {
        exit;
    }

    /**
     * A worker killed mid-reindex never writes to its record again. Left alone the client would
     * poll a "running" run forever, so report it as interrupted once nothing holds the runner's
     * lock for the step, which only a live worker can be holding.
     *
     * @param ProgressRecord $record from Mage_Index_Model_Progress::read()
     * @return ProgressRecord
     */
    protected function _detectInterruptedRun(array $record): array
    {
        if (!empty($record['finished'])
            || time() - (int) ($record['updated_at'] ?? 0) < Mage_Index_Model_Progress::STALE_AFTER
        ) {
            return $record;
        }

        /** @var Mage_Core_Model_Lock $lock */
        $lock = Mage::getSingleton('core/lock');

        $steps = $record['steps'] ?? [];
        foreach ($steps as &$step) {
            if ($step['state'] === StepState::Running->value) {
                if ($lock->isHeld(Mage_Index_Model_Runner::lockName((string) $record['token'], $step['code']))) {
                    // Still working, it just has nothing to report mid-index
                    return $record;
                }
                $step['state'] = StepState::Error->value;
                $step['message'] = Mage::helper('index')->__('The reindex process was interrupted.');
            } elseif ($step['state'] === StepState::Queued->value) {
                $step['state'] = StepState::Skipped->value;
                $step['message'] = Mage::helper('index')->__('Not started.');
            }
        }
        unset($step);

        $record['steps'] = $steps;
        $record['finished'] = true;
        return $record;
    }

    /**
     * Mass change index mode of selected processes index
     */
    #[Maho\Config\Route('/admin/process/massChangeMode')]
    public function massChangeModeAction(): void
    {
        $processIds = $this->getRequest()->getParam('process');
        if (empty($processIds) || !is_array($processIds)) {
            $this->_getSession()->addError(Mage::helper('index')->__('Please select Index(es)'));
        } else {
            try {
                $counter = 0;
                $mode = (string) $this->getRequest()->getParam('index_mode');
                foreach ($processIds as $processId) {
                    try {
                        $process = $this->processService()->getById((int) $processId);
                    } catch (Mage_Core_Exception_NoSuchEntity) {
                        continue;
                    }
                    $this->processService()->setMode($process, $mode);
                    $counter++;
                }
                $this->_getSession()->addSuccess(
                    Mage::helper('index')->__('Total of %d index(es) have changed index mode.', $counter),
                );
            } catch (Mage_Core_Exception $e) {
                $this->_getSession()->addError($e->getMessage());
            } catch (Exception $e) {
                $this->_getSession()->addException($e, Mage::helper('index')->__('Cannot initialize the indexer process.'));
            }
        }

        // The grid posts mass-actions over ajax, so the messages are picked up on the reload
        $this->getResponse()->setBodyJson(['success' => true]);
    }

    protected function processService(): Mage_Index_Service_Process
    {
        return Mage::getService('index/process');
    }
}
