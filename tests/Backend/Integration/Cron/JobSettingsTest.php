<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Cron
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * System > Tools > Cron Jobs saves the status of a job in the store configuration, under default/crontab/jobs. For a
 * job that the XML of a module declares, that setting must not hide the callback and the schedule of the job.
 */

const CRON_SETTINGS_JOB = 'cron_settings_job';
const CRON_SETTINGS_PATH = 'crontab/jobs/' . CRON_SETTINGS_JOB;

class CronSettings_Model_Job
{
    public static int $runs = 0;

    public function execute(Mage_Cron_Model_Schedule $schedule): void
    {
        self::$runs++;
    }
}

/**
 * Declare the job as the config.xml of a module does. Save the settings first, because that loads the configuration again.
 *
 * @param 'config_path'|'cron_expr' $node
 */
function cronSettingsDeclareJob(string $node, string $value): void
{
    $config = Mage::getConfig();
    $config->setNode('global/models/cronsettings/class', 'CronSettings_Model');
    $config->setNode(CRON_SETTINGS_PATH . '/run/model', 'cronsettings/job::execute');
    $config->setNode(CRON_SETTINGS_PATH . "/schedule/{$node}", $value);
}

beforeEach(function (): void {
    CronSettings_Model_Job::$runs = 0;
});

afterEach(function (): void {
    Mage::getModel('cron/schedule')->getCollection()->addFieldToFilter('job_code', CRON_SETTINGS_JOB)->walk('delete');
    Mage::getConfig()->deleteConfig(CRON_SETTINGS_PATH . '/schedule/enabled');
    Mage::getConfig()->deleteConfig(CRON_SETTINGS_PATH . '/schedule/cron_expr');
    Mage::getConfig()->reinit();
});

it('keeps the callback and the schedule of an XML job when the admin saves its status', function (bool $enabled): void {
    Mage::helper('cron')->setJobEnabled(CRON_SETTINGS_JOB, $enabled);
    cronSettingsDeclareJob('cron_expr', '15 3 * * *');

    expect(Mage::helper('cron')->getConfiguredJobs()[CRON_SETTINGS_JOB])->toBe([
        'job_code' => CRON_SETTINGS_JOB,
        'model_method' => 'cronsettings/job::execute',
        'cron_expr' => '15 3 * * *',
        'config_path' => '',
        'enabled' => $enabled,
    ]);
})->with(['enabled' => true, 'disabled' => false]);

it('keeps the callback of an XML job when its schedule is saved under crontab/jobs', function (): void {
    Mage::getConfig()->saveConfig(CRON_SETTINGS_PATH . '/schedule/cron_expr', '0 4 * * *');
    Mage::getConfig()->reinit();
    Mage::app()->reinitStores();
    cronSettingsDeclareJob('config_path', CRON_SETTINGS_PATH . '/schedule/cron_expr');
    // A value of its own for the store, to see that the schedule comes from config_path
    Mage::app()->getStore()->setConfig(CRON_SETTINGS_PATH . '/schedule/cron_expr', '0 5 * * *');

    expect(Mage::helper('cron')->getConfiguredJobs()[CRON_SETTINGS_JOB])->toBe([
        'job_code' => CRON_SETTINGS_JOB,
        'model_method' => 'cronsettings/job::execute',
        'cron_expr' => '0 5 * * *',
        'config_path' => CRON_SETTINGS_PATH . '/schedule/cron_expr',
        'enabled' => true,
    ]);
});

it('runs an XML job now when the admin saved its status', function (): void {
    Mage::helper('cron')->setJobEnabled(CRON_SETTINGS_JOB, true);
    cronSettingsDeclareJob('cron_expr', '15 3 * * *');

    $schedule = Mage::getService('cron/job')->run(CRON_SETTINGS_JOB);

    expect($schedule->getStatus())->toBe(Mage_Cron_Model_Schedule::STATUS_SUCCESS)
        ->and(CronSettings_Model_Job::$runs)->toBe(1);
});
