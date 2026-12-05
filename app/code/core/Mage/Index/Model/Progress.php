<?php

/**
 * Per-run progress record for a backgrounded reindex, written to a file because reindexing flushes
 * cache tags and would wipe its own progress.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Index
 */

declare(strict_types=1);

use Maho\Job\StepState;

/**
 * @phpstan-type ProgressStep array{code: string, name: string, state: string, duration: ?float, message: ?string, progress?: int}
 * @phpstan-type ProgressRecord array{token: ?string, started_at: ?int, updated_at: int, finished: bool, steps: list<ProgressStep>}
 */
class Mage_Index_Model_Progress
{
    public const string VAR_SUBDIR = 'index_progress';

    /**
     * A record untouched for this long, with nothing holding the runner's lock, belongs to a worker
     * that was killed and will never write again.
     */
    public const int STALE_AFTER = 300;

    // \z rather than $, which would let a trailing newline into a file path
    protected const string TOKEN_PATTERN = '/\A[a-f0-9]{32}\z/';

    protected ?string $token = null;

    /**
     * @var list<ProgressStep>
     */
    protected array $steps = [];

    protected ?int $startedAt = null;

    protected bool $finished = false;

    public static function generateToken(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * @throws Mage_Core_Exception when the token is not one we generated
     */
    public function setToken(#[\SensitiveParameter]
        string $token): self
    {
        // Reaches us straight from the request and ends up in a file path
        if (!preg_match(self::TOKEN_PATTERN, $token)) {
            Mage::throwException(Mage::helper('index')->__('Invalid reindex token.'));
        }

        $this->token = $token;
        return $this;
    }

    public function getToken(): ?string
    {
        return $this->token;
    }

    /**
     * @throws Mage_Core_Exception when no token is set or the directory cannot be created
     */
    public function getFilePath(): string
    {
        if ($this->token === null) {
            Mage::throwException(Mage::helper('index')->__('Invalid reindex token.'));
        }

        $dir = Mage::getConfig()->getVarDir(static::VAR_SUBDIR);
        if ($dir === false) {
            Mage::throwException(Mage::helper('index')->__('Unable to create directory var/%s.', static::VAR_SUBDIR));
        }

        return $dir . DS . $this->token . '.json';
    }

    /**
     * Start a new record. Steps are ['code' => ..., 'name' => ...] in the order they will run.
     *
     * @param list<array{code: string, name: string}> $steps
     */
    public function init(array $steps): self
    {
        $this->token ??= self::generateToken();

        $this->startedAt = time();
        $this->finished = false;
        $this->steps = [];

        foreach ($steps as $step) {
            $this->steps[] = [
                'code'     => $step['code'],
                'name'     => $step['name'],
                'state'    => StepState::Queued->value,
                'duration' => null,
                'message'  => null,
            ];
        }

        return $this->write();
    }

    public function startStep(string $code): self
    {
        return $this->updateStep($code, StepState::Running);
    }

    public function finishStep(string $code, float $duration): self
    {
        return $this->updateStep($code, StepState::Success, ['duration' => round($duration, 2)]);
    }

    public function failStep(string $code, string $message, float $duration): self
    {
        return $this->updateStep($code, StepState::Error, [
            'duration' => round($duration, 2),
            'message'  => $message,
        ]);
    }

    public function skipStep(string $code, string $message): self
    {
        return $this->updateStep($code, StepState::Skipped, ['message' => $message]);
    }

    public function finish(): self
    {
        $this->finished = true;
        return $this->write();
    }

    /**
     * The record as this process knows it, without going back to disk.
     *
     * @return ProgressRecord
     */
    public function toArray(): array
    {
        return [
            'token'      => $this->token,
            'started_at' => $this->startedAt,
            'updated_at' => time(),
            'finished'   => $this->finished,
            'steps'      => $this->steps,
        ];
    }

    /**
     * Read the record back from disk, with the types that write() stores. Returns an empty array when the run is unknown.
     *
     * @return ProgressRecord|array{}
     */
    public function read(): array
    {
        $file = $this->getFilePath();
        if (!is_readable($file)) {
            return [];
        }

        try {
            $data = Mage::helper('core')->jsonDecode((string) file_get_contents($file));
        } catch (JsonException) {
            // A record we cannot parse is reported as unknown rather than failing the poll
            return [];
        }

        if (!is_array($data) || !is_array($data['steps'] ?? null)) {
            return [];
        }

        $record = [
            'token'      => is_string($data['token'] ?? null) ? $data['token'] : null,
            'started_at' => is_int($data['started_at'] ?? null) ? $data['started_at'] : null,
            'updated_at' => (int) ($data['updated_at'] ?? 0),
            'finished'   => (bool) ($data['finished'] ?? false),
            'steps'      => [],
        ];
        foreach ($data['steps'] as $step) {
            if (!is_array($step)) {
                continue;
            }
            $normalized = [
                'code'     => (string) ($step['code'] ?? ''),
                'name'     => (string) ($step['name'] ?? ''),
                'state'    => (string) ($step['state'] ?? ''),
                'duration' => isset($step['duration']) ? (float) $step['duration'] : null,
                'message'  => isset($step['message']) ? (string) $step['message'] : null,
            ];
            if (isset($step['progress'])) {
                $normalized['progress'] = (int) $step['progress'];
            }
            $record['steps'][] = $normalized;
        }
        return $record;
    }

    /**
     * Drop records left behind by runs nobody polled to the end. Returns the count removed.
     */
    public static function cleanupStale(int $olderThanSeconds = 86400): int
    {
        // Resolve without getVarDir(): a cleanup pass must not create the directory it cleans
        $dir = Mage::getBaseDir('var') . DS . static::VAR_SUBDIR;
        if (!is_dir($dir)) {
            return 0;
        }

        $cutoff = time() - $olderThanSeconds;
        $removed = 0;
        // The .tmp glob catches half-written records left behind by a worker killed inside write()
        foreach (array_merge(glob($dir . DS . '*.json') ?: [], glob($dir . DS . '*.tmp') ?: []) as $file) {
            $mtime = @filemtime($file);
            if ($mtime !== false && $mtime < $cutoff && @unlink($file)) {
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * @param array{duration?: float, message?: string, progress?: int} $extra
     */
    protected function updateStep(string $code, StepState $state, array $extra = []): self
    {
        foreach ($this->steps as &$step) {
            if ($step['code'] === $code) {
                $step = array_merge($step, $extra, ['state' => $state->value]);
                break;
            }
        }
        unset($step);

        return $this->write();
    }

    /**
     * Written to a temporary file and renamed, so a poller never reads a half-written document.
     */
    protected function write(): self
    {
        $file = $this->getFilePath();

        $tmp = $file . '.' . getmypid() . '.tmp';
        if (file_put_contents($tmp, Mage::helper('core')->jsonEncode($this->toArray())) === false) {
            // Silence here would surface as a run the poller eventually calls interrupted
            Mage::log('Could not write reindex progress to ' . $tmp, Mage::LOG_ERROR, forceLog: true);
            return $this;
        }

        if (!rename($tmp, $file)) {
            Mage::log('Could not publish reindex progress to ' . $file, Mage::LOG_ERROR, forceLog: true);
        }

        return $this;
    }
}
