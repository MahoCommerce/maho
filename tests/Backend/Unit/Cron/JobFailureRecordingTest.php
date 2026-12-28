<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Cron
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Tests the two in-process layers of the stuck-job fix (issue #1154): a job throwing a
 * \Throwable that is not an Exception (TypeError, ValueError, Error, ...) used to propagate
 * past the handler and leave the row at status = running, and a fatal error (OOM,
 * max_execution_time) is recorded by the shutdown handler that no try/catch can reach.
 */

/**
 * Exposes the protected execution helpers so the failure paths can be driven directly,
 * without a real crontab entry or an actually-fatal process.
 */
class CronFailureRecordingObserver extends Mage_Cron_Model_Observer
{
    public function runCallback(Mage_Cron_Model_Schedule $schedule, callable $callback): self
    {
        return $this->_executeScheduledJob($schedule, $callback);
    }

    /**
     * @param array{type: int, message: string, file: string, line: int}|null $error
     */
    public function recordFatal(Mage_Cron_Model_Schedule $schedule, ?array $error): void
    {
        $this->_recordFatalError($schedule, $error);
    }
}

function cronFailureObserver(): CronFailureRecordingObserver
{
    return new CronFailureRecordingObserver();
}

function makePendingSchedule(): Mage_Cron_Model_Schedule
{
    $now = Mage::app()->getLocale()->formatDateForDb('now');
    /** @var Mage_Cron_Model_Schedule $schedule */
    $schedule = Mage::getModel('cron/schedule');
    $schedule->setJobCode('unit_test_failing_job')
        ->setStatus(Mage_Cron_Model_Schedule::STATUS_PENDING)
        ->setCreatedAt($now)
        ->setScheduledAt($now)
        ->save();
    return $schedule;
}

afterEach(function (): void {
    Maho\Db\TransactionCleanup::rollBackOpenTransactions(Mage::getSingleton('core/resource'));
    Mage::getModel('cron/schedule')->getCollection()
        ->addFieldToFilter('job_code', 'unit_test_failing_job')
        ->walk('delete');
});

it('records an error when a job throws an Error rather than an Exception', function (): void {
    $schedule = makePendingSchedule();

    cronFailureObserver()->runCallback($schedule, function (): never {
        throw new TypeError('unit test type error');
    });

    $reloaded = Mage::getModel('cron/schedule')->load($schedule->getId());
    expect($reloaded->getStatus())->toBe(Mage_Cron_Model_Schedule::STATUS_ERROR);
    expect($reloaded->getMessages())->toContain('unit test type error');
});

it('still records an error when a job throws an Exception', function (): void {
    $schedule = makePendingSchedule();

    cronFailureObserver()->runCallback($schedule, function (): never {
        throw new RuntimeException('unit test runtime exception');
    });

    $reloaded = Mage::getModel('cron/schedule')->load($schedule->getId());
    expect($reloaded->getStatus())->toBe(Mage_Cron_Model_Schedule::STATUS_ERROR);
    expect($reloaded->getMessages())->toContain('unit test runtime exception');
});

it('rolls back transactions left open by a job before saving its outcome', function (): void {
    $schedule = makePendingSchedule();
    $connection = Mage::getSingleton('core/resource')->getConnection('core_write');

    cronFailureObserver()->runCallback($schedule, function () use ($connection): void {
        $connection->beginTransaction();
        $connection->beginTransaction();
    });

    expect($connection->getTransactionLevel())->toBe(0);
    $reloaded = Mage::getModel('cron/schedule')->load($schedule->getId());
    expect($reloaded->getStatus())->toBe(Mage_Cron_Model_Schedule::STATUS_ERROR)
        ->and($reloaded->getMessages())->toContain('The cron job left a transaction open');
});

it('refuses to start a job inside a caller transaction', function (): void {
    $schedule = makePendingSchedule();
    $connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    $connection->beginTransaction();
    try {
        $called = false;
        expect(function () use ($schedule, &$called): void {
            Mage::getService('cron/job')->execute($schedule, function () use (&$called): void {
                $called = true;
            });
        })->toThrow(LogicException::class)
            ->and($called)->toBeFalse()
            ->and($connection->getTransactionLevel())->toBe(1);
    } finally {
        $connection->rollBack();
    }
});

it('records a fatal error against a schedule still marked running', function (): void {
    $schedule = makePendingSchedule();
    $schedule->setStatus(Mage_Cron_Model_Schedule::STATUS_RUNNING)->save();

    cronFailureObserver()->recordFatal($schedule, [
        'type' => E_ERROR,
        'message' => 'Allowed memory size of 1 bytes exhausted',
        'file' => '/unit/test.php',
        'line' => 42,
    ]);

    $reloaded = Mage::getModel('cron/schedule')->load($schedule->getId());
    expect($reloaded->getStatus())->toBe(Mage_Cron_Model_Schedule::STATUS_ERROR);
    expect($reloaded->getMessages())->toContain('Allowed memory size of 1 bytes exhausted');
    expect($reloaded->getMessages())->toContain('/unit/test.php:42');
    expect($reloaded->getFinishedAt())->not->toBeEmpty();
});

it('restores the connection before recording a fatal outcome', function (): void {
    $schedule = makePendingSchedule();
    $schedule->setStatus(Mage_Cron_Model_Schedule::STATUS_RUNNING)->save();
    $connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    $connection->beginTransaction();

    cronFailureObserver()->recordFatal($schedule, [
        'type' => E_ERROR,
        'message' => 'Test fatal error',
        'file' => '/unit/test.php',
        'line' => 42,
    ]);

    expect($connection->getTransactionLevel())->toBe(0);
    $reloaded = Mage::getModel('cron/schedule')->load($schedule->getId());
    expect($reloaded->getStatus())->toBe(Mage_Cron_Model_Schedule::STATUS_ERROR);
});

it('ignores a non-fatal last error', function (): void {
    $schedule = makePendingSchedule();
    $schedule->setStatus(Mage_Cron_Model_Schedule::STATUS_RUNNING)->save();

    cronFailureObserver()->recordFatal($schedule, [
        'type' => E_WARNING,
        'message' => 'just a warning',
        'file' => '/unit/test.php',
        'line' => 42,
    ]);

    $reloaded = Mage::getModel('cron/schedule')->load($schedule->getId());
    expect($reloaded->getStatus())->toBe(Mage_Cron_Model_Schedule::STATUS_RUNNING);
    expect($reloaded->getMessages())->toBeEmpty();
});

it('ignores a schedule that already carries an outcome', function (): void {
    $schedule = makePendingSchedule();
    $schedule->setStatus(Mage_Cron_Model_Schedule::STATUS_SUCCESS)->save();

    cronFailureObserver()->recordFatal($schedule, [
        'type' => E_ERROR,
        'message' => 'another job died',
        'file' => '/unit/test.php',
        'line' => 42,
    ]);

    $reloaded = Mage::getModel('cron/schedule')->load($schedule->getId());
    expect($reloaded->getStatus())->toBe(Mage_Cron_Model_Schedule::STATUS_SUCCESS);
});

it('does nothing when there was no last error', function (): void {
    $schedule = makePendingSchedule();
    $schedule->setStatus(Mage_Cron_Model_Schedule::STATUS_RUNNING)->save();

    cronFailureObserver()->recordFatal($schedule, null);

    $reloaded = Mage::getModel('cron/schedule')->load($schedule->getId());
    expect($reloaded->getStatus())->toBe(Mage_Cron_Model_Schedule::STATUS_RUNNING);
});
