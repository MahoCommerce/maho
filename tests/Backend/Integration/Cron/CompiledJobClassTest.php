<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use MahoCLI\Commands\CronRun;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

uses(Tests\MahoBackendTestCase::class);

/**
 * The compiler stores the class name in place of a model alias for a #[CronJob] job on a class that is not a model.
 */

const CRON_COMPILED_CLASS_JOB = 'cron_compiled_class_job';

class CronCompiledClassJob
{
    public static int $runs = 0;

    public function execute(Mage_Cron_Model_Schedule $schedule): void
    {
        self::$runs++;
    }
}

function withCronCompiledClassJob(callable $callback): void
{
    $property = new ReflectionProperty(Maho::class, 'compiledAttributes');
    $original = Maho::getCompiledAttributes();
    $patched = $original;
    $patched['crontab'][CRON_COMPILED_CLASS_JOB] = [
        'module' => 'Mage_Cron',
        'alias' => CronCompiledClassJob::class,
        'method' => 'execute',
        'schedule' => 'always',
        'config_path' => null,
    ];
    $property->setValue(null, $patched);
    try {
        $callback();
    } finally {
        $property->setValue(null, $original);
    }
}

beforeEach(function (): void {
    CronCompiledClassJob::$runs = 0;
});

afterEach(function (): void {
    Mage::getModel('cron/schedule')->getCollection()->addFieldToFilter('job_code', CRON_COMPILED_CLASS_JOB)->walk('delete');
});

it('runs the job with cron:run', function (): void {
    withCronCompiledClassJob(function (): void {
        $command = new CronRun();
        new Application()->addCommand($command);
        $tester = new CommandTester($command);

        expect($tester->execute(['mode' => CRON_COMPILED_CLASS_JOB], ['interactive' => false]))->toBe(Command::SUCCESS)
            ->and(CronCompiledClassJob::$runs)->toBe(1);
    });
});

it('runs the job in the scheduler', function (): void {
    withCronCompiledClassJob(function (): void {
        new Mage_Cron_Model_Observer()->dispatchAlways(new Maho\Event\Observer());

        expect(CronCompiledClassJob::$runs)->toBe(1);
    });
});
