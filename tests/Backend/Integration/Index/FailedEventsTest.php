<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Index
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

class FailedEventsIndexer extends Mage_Tag_Model_Indexer_Summary
{
    public int $fullReindexes = 0;

    public bool $failsToProcess = true;

    #[\Override]
    public function matchEvent(Mage_Index_Model_Event $event): bool
    {
        return true;
    }

    #[\Override]
    public function processEvent(Mage_Index_Model_Event $event): self
    {
        return $this->failsToProcess ? throw new RuntimeException('failed event cause') : $this;
    }

    #[\Override]
    public function reindexAll(): void
    {
        $this->fullReindexes++;
    }
}

function failedEventsLog(Mage_Index_Model_Process $process, int $entityPk): void
{
    /** @var Mage_Index_Model_Event $event */
    $event = Mage::getModel('index/event')
        ->setEntity('failed_events_test')
        ->setType(Mage_Index_Model_Event::TYPE_SAVE)
        ->setEntityPk($entityPk)
        ->setNewData([]);
    $event->addProcessId((int) $process->getId(), Mage_Index_Model_Process::EVENT_STATUS_NEW);
    $event->save();
}

function failedEventsGridValue(Mage_Index_Model_Process $process): int
{
    $grid = new Mage_Index_Block_Adminhtml_Process_Grid();
    $collection = Mage::getResourceModel('index/process_collection')->load();
    $grid->setCollection($collection);
    new ReflectionMethod($grid, '_afterLoadCollection')->invoke($grid);
    return $collection->getItemById($process->getId())->getUpdateRequired();
}

beforeEach(function (): void {
    /** @var Mage_Index_Model_Process $process */
    $process = Mage::getModel('index/process')->load('tag_summary', 'indexer_code');
    $this->status = $process->getStatus();
    $this->indexer = new FailedEventsIndexer();
    new ReflectionProperty(Mage_Index_Model_Process::class, '_indexer')->setValue($process, $this->indexer);
    $process->getResource()->updateStatus($process, Mage_Index_Model_Process::STATUS_PENDING);
    Mage::getResourceSingleton('index/event')->updateProcessEvents($process);
    $this->process = $process;
});

afterEach(function (): void {
    $resource = Mage::getSingleton('core/resource');
    $resource->getConnection('core_write')
        ->delete($resource->getTableName('index/event'), ['entity = ?' => 'failed_events_test']);
    $this->process->getResource()->updateStatus($this->process, $this->status);
});

it('shows a failed event in the grid, the notice and the API', function (): void {
    failedEventsLog($this->process, 1);
    expect(failedEventsGridValue($this->process))->toBe(1);

    $this->process->indexEvents();

    $dto = new Mage\Index\Api\IndexProcess();
    Mage\Index\Api\IndexProcess::afterLoad($dto, $this->process);
    expect(failedEventsGridValue($this->process))->toBe(2)
        ->and(new Mage_Index_Block_Adminhtml_Notifications()->getProcessesForReindex())
        ->toContain($this->process->getIndexer()->getName())
        ->and($dto->updateRequired)->toBeTrue();
});

it('still asks for a reindex after a later save of the same entity', function (): void {
    failedEventsLog($this->process, 1);
    $this->process->indexEvents();

    $this->indexer->failsToProcess = false;
    failedEventsLog($this->process, 1);
    $this->process->indexEvents();

    expect($this->process->load($this->process->getId())->getStatus())
        ->toBe(Mage_Index_Model_Process::STATUS_REQUIRE_REINDEX);
});

it('rebuilds the whole index when a failed event and a new event wait', function (): void {
    failedEventsLog($this->process, 1);
    $this->process->indexEvents();
    failedEventsLog($this->process, 2);

    $this->process->reindexEverything();

    expect($this->indexer->fullReindexes)->toBe(1)
        ->and(failedEventsGridValue($this->process))->toBe(0);
});
