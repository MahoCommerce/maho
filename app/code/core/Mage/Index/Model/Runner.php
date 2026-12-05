<?php

/**
 * Runs a batch of index processes, reporting each one as it goes.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Index
 */

declare(strict_types=1);

use Maho\Job\StepState;

class Mage_Index_Model_Runner
{
    /**
     * Name of the lock this runner holds for the whole of one step. A process releases its own lock
     * partway through reindexAll() and keeps working, so that one cannot answer "is the worker
     * still alive", which is what the poller needs. Scoped to the run, otherwise a later run
     * rebuilding the same index would keep a dead run's dialog spinning.
     */
    public static function lockName(#[\SensitiveParameter]
        string $token, string $code): string
    {
        return 'index_run_' . $token . '_' . $code;
    }

    /**
     * Resolve process ids into the ordered list of processes that will actually run.
     *
     * Dependencies are expanded up front, so the caller can show every index that is about to be
     * rebuilt. Left to itself, reindexEverything() reindexes a dependency silently from inside
     * another process's call and the caller never learns it happened.
     *
     * Passing null means "every visible index".
     *
     * @param array<int|string>|null $processIds
     * @return list<Mage_Index_Model_Process> dependency-first, de-duplicated
     */
    public function buildQueue(?array $processIds = null): array
    {
        /** @var Mage_Index_Model_Indexer $indexer */
        $indexer = Mage::getSingleton('index/indexer');

        $requested = [];
        if ($processIds === null) {
            foreach ($indexer->getProcessesCollection() as $process) {
                $requested[] = $process;
            }
        } else {
            foreach ($processIds as $processId) {
                $process = $indexer->getProcessById((int) $processId);
                if ($process) {
                    $requested[] = $process;
                }
            }
        }

        $queue = [];
        foreach ($requested as $process) {
            $this->addToQueue($process, $queue, $indexer);
        }

        return array_values($queue);
    }

    /**
     * Split $queue into lanes. A process and the processes it depends on are in the same lane,
     * so two lanes can run at the same time. Each lane keeps the order of $queue.
     *
     * @param Mage_Index_Model_Process[] $queue
     * @return list<list<Mage_Index_Model_Process>>
     */
    public function buildLanes(array $queue): array
    {
        $parent = [];
        foreach ($queue as $process) {
            $parent[$process->getIndexerCode()] = $process->getIndexerCode();
        }

        $find = function (string $code) use (&$parent, &$find): string {
            return $parent[$code] === $code ? $code : $parent[$code] = $find($parent[$code]);
        };

        foreach ($queue as $process) {
            foreach ($process->getDepends() as $dependency) {
                if (isset($parent[$dependency])) {
                    $parent[$find($process->getIndexerCode())] = $find($dependency);
                }
            }
        }

        $lanes = [];
        foreach ($queue as $process) {
            $lanes[$find($process->getIndexerCode())][] = $process;
        }
        return array_values($lanes);
    }

    /**
     * Reindex every process in the queue, writing per-index state to the progress record.
     *
     * The process service skips an index that is working now and keeps going after a failing one.
     */
    /**
     * @param list<Mage_Index_Model_Process> $processes
     */
    public function run(array $processes, Mage_Index_Model_Progress $progress): void
    {
        /** @var Mage_Core_Model_Lock $lock */
        $lock = Mage::getSingleton('core/lock');
        $lockName = fn(Mage_Index_Model_Process $process): string => self::lockName((string) $progress->getToken(), (string) $process->getIndexerCode());

        /** @var Mage_Index_Service_Process $service */
        $service = Mage::getService('index/process');
        $service->reindexQueue(
            $processes,
            function (Mage_Index_Model_Process $process) use ($lock, $lockName, $progress): void {
                $lock->acquire($lockName($process));
                $progress->startStep((string) $process->getIndexerCode());
            },
            function (Mage_Index_Model_Process $process, array $result) use ($lock, $lockName, $progress): void {
                $lock->release($lockName($process));
                $code = (string) $process->getIndexerCode();
                match ($result['state']) {
                    StepState::Success => $progress->finishStep($code, $result['duration']),
                    StepState::Skipped => $progress->skipStep($code, (string) $result['message']),
                    default => $progress->failStep($code, (string) $result['message'], $result['duration']),
                };
            },
        );

        $progress->finish();
    }

    /**
     * Convert a queue entry into the shape Mage_Index_Model_Progress::init() expects.
     *
     * @param list<Mage_Index_Model_Process> $processes
     * @return list<array{code: string, name: string}>
     */
    public function getSteps(array $processes): array
    {
        $steps = [];
        foreach ($processes as $process) {
            $steps[] = [
                'code' => (string) $process->getIndexerCode(),
                'name' => $process->getIndexer()->getName(),
            ];
        }
        return $steps;
    }

    /**
     * @param array<int, Mage_Index_Model_Process> $queue keyed by process id
     */
    protected function addToQueue(Mage_Index_Model_Process $process, array &$queue, Mage_Index_Model_Indexer $indexer): void
    {
        $id = (int) $process->getId();
        if (isset($queue[$id]) || !$process->getIndexer()->isVisible()) {
            return;
        }

        // Reserve the slot before recursing, so a dependency cycle cannot loop forever
        $queue[$id] = $process;

        foreach ($process->getDepends() as $code) {
            $dependency = $indexer->getProcessByCode($code);
            if ($dependency) {
                $this->addToQueue($dependency, $queue, $indexer);
            }
        }

        // Re-append so dependencies, added above, come first
        unset($queue[$id]);
        $queue[$id] = $process;
    }
}
