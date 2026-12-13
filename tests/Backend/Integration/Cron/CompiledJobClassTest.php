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
 * A job that a #[CronJob] attribute declares on a class that is not a model has no model alias, so its compiled
 * definition names the class itself.
 */

const CRON_COMPILED_JOB = 'cron_compiled_class_job';

class CronCompiledClassJob
{
    public static int $runs = 0;

    public function execute(Mage_Cron_Model_Schedule $schedule): void
    {
        self::$runs++;
    }
}

class CronCompiledClassObserver extends Mage_Cron_Model_Observer
{
    /**
     * @param array{module: string, alias: string, method: string, schedule: ?string, config_path: ?string} $jobDef
     */
    public function runCompiled(Mage_Cron_Model_Schedule $schedule, array $jobDef): self
    {
        return $this->_processCompiledJob($schedule, $jobDef, true);
    }
}

/**
 * @return array{module: string, alias: string, method: string, schedule: ?string, config_path: ?string}
 */
function cronCompiledJobDefinition(string $class): array
{
    return ['module' => 'Mage_Cron', 'alias' => $class, 'method' => 'execute', 'schedule' => '0 0 * * *', 'config_path' => null];
}

function withCronCompiledJob(string $class, callable $callback): void
{
    $property = new ReflectionProperty(Maho::class, 'compiledAttributes');
    $original = Maho::getCompiledAttributes();
    $patched = $original;
    $patched['crontab'][CRON_COMPILED_JOB] = cronCompiledJobDefinition($class);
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
    Maho\Db\TransactionCleanup::rollBackOpenTransactions(Mage::getSingleton('core/resource'));
    Mage::getModel('cron/schedule')->getCollection()->addFieldToFilter('job_code', CRON_COMPILED_JOB)->walk('delete');
});

it('runs a job that the attribute declares on a class that is not a model, with cron:run', function (): void {
    withCronCompiledJob(CronCompiledClassJob::class, function (): void {
        $command = new CronRun();
        new Application()->addCommand($command);
        $tester = new CommandTester($command);
        $code = $tester->execute(['mode' => CRON_COMPILED_JOB], ['interactive' => false]);

        expect($tester->getDisplay())->not->toContain('Invalid model/method definition')
            ->and($code)->toBe(Command::SUCCESS)
            ->and(CronCompiledClassJob::$runs)->toBe(1);
    });
});

it('runs a job that the attribute declares on a class that is not a model, in the scheduler', function (): void {
    $now = Mage::app()->getLocale()->formatDateForDb('now');
    /** @var Mage_Cron_Model_Schedule $schedule */
    $schedule = Mage::getModel('cron/schedule');
    $schedule->setJobCode(CRON_COMPILED_JOB)
        ->setStatus(Mage_Cron_Model_Schedule::STATUS_PENDING)
        ->setCreatedAt($now)
        ->setScheduledAt($now)
        ->save();

    new CronCompiledClassObserver()->runCompiled($schedule, cronCompiledJobDefinition(CronCompiledClassJob::class));

    expect(CronCompiledClassJob::$runs)->toBe(1)
        ->and($schedule->getStatus())->toBe(Mage_Cron_Model_Schedule::STATUS_SUCCESS);
});

it('refuses a definition of an XML job that names a class in place of a model alias', function (): void {
    expect(fn() => Mage::getService('cron/job')->resolveCallback(CronCompiledClassJob::class . '::execute'))
        ->toThrow(Mage_Core_Exception::class, Mage::helper('cron')->__('Invalid model/method definition, expecting "model/class::method".'));
});
