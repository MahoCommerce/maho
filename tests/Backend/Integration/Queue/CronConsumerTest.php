<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\Queue\Pool;
use Maho\Queue\PoolRegistry;
use Maho\Queue\QueueManager;
use Maho\Queue\Transport\DbTransport;

uses(Tests\MahoBackendTestCase::class);

/**
 * @return list<string> "pool:index" for each worker the watchdog would start
 */
function pendingWorkers(): array
{
    return array_map(
        fn(array $worker): string => $worker[0]->name . ':' . $worker[1],
        Mage::getModel('queue/cron')->workersToSpawn(),
    );
}

/**
 * @param callable():void $body
 */
function withAllPoolLocks(callable $body): void
{
    $lock = Mage::getSingleton('core/lock');
    $held = [];
    foreach (PoolRegistry::all() as $pool) {
        for ($index = 0; $index < $pool->count; $index++) {
            expect($lock->acquire($pool->lockName($index), machineLocal: true))->toBeTrue();
            $held[] = $pool->lockName($index);
        }
    }

    try {
        $body();
    } finally {
        foreach ($held as $name) {
            $lock->release($name);
        }
    }
}

beforeEach(function (): void {
    QueueManager::reset();
    clearQueueTable();
});

afterEach(function (): void {
    clearQueueTable();
    QueueManager::reset();
});

it('does not spawn a second worker while the pool lock is held', function (): void {
    QueueManager::dispatch(makeEmailMessage());

    withAllPoolLocks(function (): void {
        expect(pendingWorkers())->toBe([]);

        Mage::getModel('queue/cron')->process();
        $rows = fetchQueueRows();
        expect($rows)->toHaveCount(1);
        expect($rows[0]['status'])->toBe(DbTransport::STATUS_PENDING);
    });
});

it('keeps the resident tier running even with nothing queued', function (): void {
    expect(pendingWorkers())->toBe(['fast:0']);
});

it('starts the on-demand tier only once its queues have work due', function (): void {
    QueueManager::dispatch(
        makeEmailMessage(),
        delaySeconds: 7 * 86400,
        queue: 'newsletter',
    );
    expect(pendingWorkers())->toBe(['fast:0']);

    QueueManager::dispatch(makeEmailMessage('due now'), queue: 'newsletter');
    expect(pendingWorkers())->toBe(['fast:0', 'slow:0']);
});

it('stands aside for a hand-run exclusive worker', function (): void {
    QueueManager::dispatch(makeEmailMessage());

    $lock = Mage::getSingleton('core/lock');
    expect($lock->acquire(Pool::LOCK_PREFIX, machineLocal: true))->toBeTrue();
    try {
        expect(pendingWorkers())->toBe([]);
    } finally {
        $lock->release(Pool::LOCK_PREFIX);
    }
});

it('counts the on-demand workers already alive against the due budget', function (): void {
    withQueueConfig('<queue><pools><slow><count>3</count></slow></pools></queue>', function (): void {
        $lock = Mage::getSingleton('core/lock');
        $slow = PoolRegistry::get('slow');
        expect($slow?->count)->toBe(3);
        $held = $slow->lockName(0);
        expect($lock->acquire($held, machineLocal: true))->toBeTrue();

        try {
            QueueManager::dispatch(makeEmailMessage('due now'), queue: 'newsletter');

            // One message, one worker already consuming it: a second process would
            // boot only to idle straight back out.
            expect(pendingWorkers())->toBe(['fast:0']);
        } finally {
            $lock->release($held);
        }
    });
});

it('does not count a worker inside a long handler as free to take the next message', function (): void {
    withQueueConfig('<queue><pools><slow><count>3</count></slow></pools></queue>', function (): void {
        $lock = Mage::getSingleton('core/lock');
        $slow = PoolRegistry::get('slow');
        expect($slow?->count)->toBe(3);
        $held = $slow->lockName(0);
        expect($lock->acquire($held, machineLocal: true))->toBeTrue();

        try {
            QueueManager::dispatch(makeEmailMessage('long feed build'), queue: 'feed');
            QueueManager::dispatch(makeEmailMessage('due now'), queue: 'newsletter');

            // The live worker is busy on the feed build, so it cannot take the
            // newsletter: a free slot must be started rather than left idle behind it.
            expect([...QueueManager::workerTransport($slow)->get()])->toHaveCount(1);
            expect(pendingWorkers())->toBe(['fast:0', 'slow:1']);
        } finally {
            $lock->release($held);
        }
    });
});

it('removes old failed messages during cleanup', function (): void {
    $now = Mage_Core_Model_Locale::nowUtc();
    queueAdapter()->insert(QueueManager::tableName(), [
        'queue' => 'default',
        'status' => DbTransport::STATUS_FAILED,
        'message_class' => Mage_Core_Model_Email_SendMessage::class,
        'body' => serialize(makeEmailMessage()),
        'available_at' => $now,
        'processed_at' => agoUtc(40 * 86400),
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    queueAdapter()->insert(QueueManager::tableName(), [
        'queue' => 'default',
        'status' => DbTransport::STATUS_FAILED,
        'message_class' => Mage_Core_Model_Email_SendMessage::class,
        'body' => serialize(makeEmailMessage()),
        'available_at' => $now,
        'processed_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    Mage::getModel('queue/cron')->cleanup();

    $rows = fetchQueueRows();
    expect($rows)->toHaveCount(1);
    expect($rows[0]['processed_at'])->toBe($now);
});

it('starts the worker when the log directory does not exist yet', function (): void {
    $options = Mage::getConfig()->getOptions();
    $varDir = $options->getData('var_dir');
    $logDir = $options->getData('log_dir');
    $freshVarDir = sys_get_temp_dir() . '/maho_fresh_var_' . uniqid();
    mkdir($freshVarDir);
    $log = $freshVarDir . '/log/queue-worker.log';
    $readLog = fn(): string => is_file($log) ? (string) file_get_contents($log) : '';

    // The worker finds this lock held, prints one line and exits, so no resident worker stays behind.
    $pool = PoolRegistry::get('fast');
    $lock = Mage::getSingleton('core/lock');
    expect($lock->acquire($pool->lockName(0), machineLocal: true))->toBeTrue();
    $options->setData('var_dir', $freshVarDir)->setData('log_dir', $freshVarDir . '/log');

    try {
        new ReflectionMethod(Maho_Queue_Model_Cron::class, 'spawnWorker')
            ->invoke(Mage::getModel('queue/cron'), $pool, 0);

        $deadline = microtime(true) + 30;
        while (!str_contains($readLog(), 'already holds') && microtime(true) < $deadline) {
            usleep(100_000);
        }
        expect($readLog())->toContain('already holds ' . $pool->lockName(0));
    } finally {
        $options->setData('var_dir', $varDir)->setData('log_dir', $logDir);
        $lock->release($pool->lockName(0));
        if (is_file($log)) {
            unlink($log);
        }
        if (is_dir(dirname($log))) {
            rmdir(dirname($log));
        }
        rmdir($freshVarDir);
    }
});
