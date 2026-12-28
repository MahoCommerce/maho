<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Mage_Cron_Service_Job::execute() calls each job with one Mage_Cron_Model_Schedule. A job method whose first
 * parameter takes another class, such as Maho\Event\Observer, stops with a TypeError each time it runs.
 */

it('gives each configured cron job a method that accepts the schedule', function (): void {
    $offenders = [];

    foreach (Mage::helper('cron')->getConfiguredJobs() as $jobCode => $job) {
        if ($job['model_method'] === '') {
            continue;
        }
        $service = Mage::getService('cron/job');
        $callback = isset($job['alias'], $job['method'])
            ? $service->resolveModelCallback($job['alias'], $job['method'])
            : $service->resolveCallback($job['model_method']);
        $parameters = new ReflectionMethod($callback[0], $callback[1])->getParameters();
        if ($parameters === []) {
            continue;
        }
        $type = $parameters[0]->getType();
        if ($type !== null && !cronParameterAccepts($type, Mage_Cron_Model_Schedule::class)) {
            $offenders[] = "$jobCode: " . $job['model_method'];
        }
    }

    expect($offenders)->toBe([], "These cron job methods do not accept a Mage_Cron_Model_Schedule:\n" . implode("\n", $offenders));
});

function cronParameterAccepts(ReflectionType $type, string $class): bool
{
    $types = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];
    foreach ($types as $single) {
        if (!$single instanceof ReflectionNamedType) {
            continue;
        }
        $name = $single->getName();
        if ($name === 'mixed' || $name === 'object' || is_a($class, $name, true)) {
            return true;
        }
    }
    return false;
}
