<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho;

/**
 * @phpstan-type Timer array{start: float|false, count: int, sum: float|int, realmem: int, emalloc: int, realmem_start?: int, emalloc_start?: int}
 * @phpstan-type SpanAttributes array<string, string|int|float|bool|null>
 */
class Profiler
{
    /** @var array<string, Timer> */
    private static array $_timers = [];
    private static bool $_enabled = false;
    private static bool $_memory_get_usage = false;

    /**
     * Stacks of active OpenTelemetry spans indexed by timer name.
     * Each name holds a LIFO stack so re-entrant timers with the same name
     * (e.g. two anonymous blocks both keyed 'BLOCK:...') end their own span
     * instead of orphaning the outer one.
     * @var array<string, list<\Maho_OpenTelemetry_Model_Span>>
     */
    private static array $_spans = [];

    /**
     * Profiler timer prefixes that should create OpenTelemetry spans.
     * Only meaningful high-level operations are included to avoid noise.
     * BLOCK: and cache. are the two high-volume sources and each has its own
     * config switch, checked below.
     *
     * @var list<string>
     */
    private static array $_spanPrefixes = [
        'mage::app::init',
        'mage::app::dispatch',
        'mage::dispatch',
        'dispatch.controller.action',
        'OBSERVER:',
        'BLOCK:',
        'cache.',
        'cron.job',
        'email.send',
        'image.process',
        'index.reindex',
        'payment.',
    ];

    public static function enable(): void
    {
        self::$_enabled = true;
        self::$_memory_get_usage = function_exists('memory_get_usage');
    }

    public static function disable(): void
    {
        self::$_enabled = false;
    }

    public static function reset(string $timerName): void
    {
        self::$_timers[$timerName] = [
            'start' => false,
            'count' => 0,
            'sum' => 0,
            'realmem' => 0,
            'emalloc' => 0,
        ];
    }

    public static function resume(string $timerName): void
    {
        if (!self::$_enabled) {
            return;
        }

        if (empty(self::$_timers[$timerName])) {
            self::reset($timerName);
        }
        if (self::$_memory_get_usage) {
            self::$_timers[$timerName]['realmem_start'] = memory_get_usage(true);
            self::$_timers[$timerName]['emalloc_start'] = memory_get_usage();
        }
        self::$_timers[$timerName]['start'] = microtime(true);
        self::$_timers[$timerName]['count']++;
    }

    /**
     * Start profiling timer and create OpenTelemetry span
     *
     * @param string $timerName The name for the profiler timer (will be used as span name)
     * @param SpanAttributes|callable(): SpanAttributes $attributes Optional OpenTelemetry span attributes.
     *        Pass a callable on hot paths: it only runs if a span is created.
     */
    public static function start(string $timerName, array|callable $attributes = []): void
    {
        self::resume($timerName);

        // Match before asking for the tracer: booting one reads store config, and a
        // 'CORE::create_object_of::' timer wraps the constructor that read re-enters.
        $prefix = array_find(self::$_spanPrefixes, fn(string $candidate): bool => str_starts_with($timerName, $candidate));
        if ($prefix === null) {
            return;
        }

        $tracer = \Mage::getTracer();
        if ($tracer === null || !$tracer->isRecording()) {
            return;
        }
        if ($prefix === 'BLOCK:' && !$tracer->isBlockTracingEnabled()) {
            return;
        }
        if ($prefix === 'cache.' && !$tracer->isCacheTracingEnabled()) {
            return;
        }

        self::$_spans[$timerName][] = $tracer->startSpan(
            $timerName,
            is_callable($attributes) ? $attributes() : $attributes,
        );
    }

    public static function pause(string $timerName): void
    {
        if (!self::$_enabled) {
            return;
        }

        $time = microtime(true); // Get current time as quick as possible to make more accurate calculations

        if (empty(self::$_timers[$timerName])) {
            self::reset($timerName);
        }
        if (false !== self::$_timers[$timerName]['start']) {
            self::$_timers[$timerName]['sum'] += $time - self::$_timers[$timerName]['start'];
            self::$_timers[$timerName]['start'] = false;
            if (self::$_memory_get_usage) {
                self::$_timers[$timerName]['realmem'] += memory_get_usage(true) - self::$_timers[$timerName]['realmem_start'];
                self::$_timers[$timerName]['emalloc'] += memory_get_usage() - self::$_timers[$timerName]['emalloc_start'];
            }
        }
    }

    public static function stop(string $timerName): void
    {
        self::pause($timerName);

        // End the most recent OTel span for this timer name, if one was created
        if (!empty(self::$_spans[$timerName])) {
            $span = array_pop(self::$_spans[$timerName]);
            if (self::$_spans[$timerName] === []) {
                unset(self::$_spans[$timerName]);
            }
            try {
                $span->end();
            } catch (\Throwable) {
                // Don't let span errors affect profiler
            }
        }
    }

    /**
     * @return false|Timer|int|float
     */
    public static function fetch(string $timerName, string $key = 'sum'): false|array|int|float
    {
        if (empty(self::$_timers[$timerName])) {
            return false;
        }
        if (empty($key)) {
            return self::$_timers[$timerName];
        }
        switch ($key) {
            case 'sum':
                $sum = self::$_timers[$timerName]['sum'];
                if (self::$_timers[$timerName]['start'] !== false) {
                    $sum += microtime(true) - self::$_timers[$timerName]['start'];
                }
                return $sum;

            case 'count':
                $count = self::$_timers[$timerName]['count'];
                return $count;

            case 'realmem':
                self::$_timers[$timerName]['realmem'] ??= -1;
                return self::$_timers[$timerName]['realmem'];

            case 'emalloc':
                self::$_timers[$timerName]['emalloc'] ??= -1;
                return self::$_timers[$timerName]['emalloc'];

            default:
                if (!empty(self::$_timers[$timerName][$key])) {
                    return self::$_timers[$timerName][$key];
                }
        }
        return false;
    }

    /**
     * @return array<string, Timer>
     */
    public static function getTimers(): array
    {
        return self::$_timers;
    }

    /**
     * Output SQL Profiler
     */
    public static function getSqlProfiler(mixed $res): string
    {
        if (!$res) {
            return '';
        }
        $out = '';
        $profiler = $res->getProfiler();
        if ($profiler->getEnabled()) {
            $totalTime    = $profiler->getTotalElapsedSecs();
            $queryCount   = $profiler->getTotalNumQueries();
            $longestTime  = 0;
            $longestQuery = null;

            foreach ($profiler->getQueryProfiles() as $query) {
                if ($query->getElapsedSecs() > $longestTime) {
                    $longestTime  = $query->getElapsedSecs();
                    $longestQuery = $query->getQuery();
                }
            }

            $out .= 'Executed ' . $queryCount . ' queries in ' . $totalTime . ' seconds' . '<br>';
            $out .= 'Average query length: ' . $totalTime / $queryCount . ' seconds' . '<br>';
            $out .= 'Queries per second: ' . $queryCount / $totalTime . '<br>';
            $out .= 'Longest query length: ' . $longestTime . '<br>';
            $out .= 'Longest query: <br>' . $longestQuery . '<hr>';
        }
        return $out;
    }
}
