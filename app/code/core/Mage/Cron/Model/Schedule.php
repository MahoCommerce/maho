<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Cron
 */

declare(strict_types=1);

/**
 * @method Mage_Cron_Model_Resource_Schedule _getResource()
 * @method Mage_Cron_Model_Resource_Schedule getResource()
 * @method Mage_Cron_Model_Resource_Schedule_Collection getCollection()
 * @method $this unsScheduleId()
 */
class Mage_Cron_Model_Schedule extends Mage_Core_Model_Abstract
{
    public const string STATUS_PENDING = 'pending';
    public const string STATUS_RUNNING = 'running';
    public const string STATUS_SUCCESS = 'success';
    public const string STATUS_MISSED = 'missed';
    public const string STATUS_ERROR = 'error';

    #[\Override]
    protected function _construct()
    {
        $this->_init('cron/schedule');
    }

    public function getIsError(): bool
    {
        return !empty($this->getData('is_error'));
    }

    /**
     * @param string $expr
     * @return $this
     * @throws Mage_Core_Exception
     */
    public function setCronExpr($expr)
    {
        $e = preg_split('#\s+#', $expr, -1, PREG_SPLIT_NO_EMPTY);
        if (count($e) < 5 || count($e) > 6) {
            throw Mage::exception('Mage_Cron', 'Invalid cron expression: ' . $expr);
        }

        $this->setCronExprArr($e);
        return $this;
    }

    /**
     * Checks the observer's cron expression against time
     *
     * Supports $this->setCronExpr('* 0-5,10-59/5 2-10,15-25 january-june/2 mon-fri')
     *
     * @param string|int $time
     * @return bool
     */
    public function trySchedule($time)
    {
        $e = $this->getCronExprArr();
        if (!$e || !$time) {
            return false;
        }
        if (!is_numeric($time)) {
            $time = strtotime($time);
        }

        if ($time === false) {
            $time = null;
        }

        $dt = Mage::app()->getLocale()->utcToStore(null, $time);

        $match = $this->matchCronExpression($e[0], (int) $dt->format('i'))
            && $this->matchCronExpression($e[1], (int) $dt->format('G'))
            && $this->matchCronExpression($e[2], (int) $dt->format('j'))
            && $this->matchCronExpression($e[3], (int) $dt->format('n'))
            && $this->matchCronExpression($e[4], (int) $dt->format('w'));

        if ($match) {
            $this->setCreatedAt(Mage::app()->getLocale()->formatDateForDb('now'));
            $this->setScheduledAt(gmdate('Y-m-d H:i:00', $time));
        }
        return $match;
    }

    /**
     * @param string $expr
     * @param int $num
     * @return bool
     * @throws Mage_Core_Exception
     */
    public function matchCronExpression($expr, $num)
    {
        // handle ALL match
        if ($expr === '*') {
            return true;
        }

        // handle multiple options
        if (str_contains($expr, ',')) {
            return array_any(explode(',', $expr), fn($e) => $this->matchCronExpression($e, $num));
        }

        // handle modulus
        if (str_contains($expr, '/')) {
            $e = explode('/', $expr);
            if (count($e) !== 2) {
                throw Mage::exception('Mage_Cron', "Invalid cron expression, expecting 'match/modulus': " . $expr);
            }
            if (!is_numeric($e[1])) {
                throw Mage::exception('Mage_Cron', 'Invalid cron expression, expecting numeric modulus: ' . $expr);
            }
            $expr = $e[0];
            $mod = $e[1];
        } else {
            $mod = 1;
        }

        // handle all match by modulus
        if ($expr === '*') {
            $from = 0;
            $to = 60;
        } elseif (str_contains($expr, '-')) { // handle range
            $e = explode('-', $expr);
            if (count($e) !== 2) {
                throw Mage::exception('Mage_Cron', "Invalid cron expression, expecting 'from-to' structure: " . $expr);
            }

            $from = $this->getNumeric($e[0]);
            $to = $this->getNumeric($e[1]);
        } else { // handle regular token
            $from = $this->getNumeric($expr);
            $to = $from;
        }

        if ($from === false || $to === false) {
            throw Mage::exception('Mage_Cron', 'Invalid cron expression: ' . $expr);
        }

        return ($num >= $from) && ($num <= $to) && ($num % $mod === 0);
    }

    /**
     * @param int|string $value
     * @return int|string|false
     */
    public function getNumeric($value)
    {
        static $data = [
            'jan' => 1,
            'feb' => 2,
            'mar' => 3,
            'apr' => 4,
            'may' => 5,
            'jun' => 6,
            'jul' => 7,
            'aug' => 8,
            'sep' => 9,
            'oct' => 10,
            'nov' => 11,
            'dec' => 12,

            'sun' => 0,
            'mon' => 1,
            'tue' => 2,
            'wed' => 3,
            'thu' => 4,
            'fri' => 5,
            'sat' => 6,
        ];

        if (is_numeric($value)) {
            return $value;
        }

        if (is_string($value)) {
            $value = strtolower(substr($value, 0, 3));
            if (isset($data[$value])) {
                return $data[$value];
            }
        }

        return false;
    }

    /**
     * Sets a job to STATUS_RUNNING only if it is currently in STATUS_PENDING.
     * Returns true if status was changed and false otherwise.
     *
     * @param string $oldStatus
     * This is used to implement locking for cron jobs.
     *
     * @return bool
     */
    public function tryLockJob($oldStatus = self::STATUS_PENDING)
    {
        $result = $this->_getResource()->trySetJobStatusAtomic($this->getId(), self::STATUS_RUNNING, $oldStatus);
        if ($result) {
            $this->setStatus(self::STATUS_RUNNING);
        }
        return $result;
    }

    /**
     * @return list<string>|false|null
     */
    public function getCronExprArr(): array|false|null
    {
        return $this->getData('cron_expr_arr');
    }

    /**
     * @param list<string>|false|null $value
     */
    public function setCronExprArr(array|false|null $value): static
    {
        return $this->setData('cron_expr_arr', $value);
    }

    public function getExecutedAt(): ?string
    {
        $value = $this->getData('executed_at');
        return $value === null ? null : (string) $value;
    }

    public function setExecutedAt(?string $value): static
    {
        return $this->setData('executed_at', $value);
    }

    public function getFinishedAt(): ?string
    {
        $value = $this->getData('finished_at');
        return $value === null ? null : (string) $value;
    }

    public function setFinishedAt(?string $value): static
    {
        return $this->setData('finished_at', $value);
    }

    public function setIsError(?bool $value = true): static
    {
        return $this->setData('is_error', $value);
    }

    public function getJobCode(): ?string
    {
        $value = $this->getData('job_code');
        return $value === null ? null : (string) $value;
    }

    public function setJobCode(?string $value): static
    {
        return $this->setData('job_code', $value);
    }

    public function getMessages(): ?string
    {
        $value = $this->getData('messages');
        return $value === null ? null : (string) $value;
    }

    public function setMessages(?string $value): static
    {
        return $this->setData('messages', $value);
    }

    public function getScheduledAt(): ?string
    {
        $value = $this->getData('scheduled_at');
        return $value === null ? null : (string) $value;
    }

    public function setScheduledAt(?string $value): static
    {
        return $this->setData('scheduled_at', $value);
    }

    public function getStatus(): ?string
    {
        $value = $this->getData('status');
        return $value === null ? null : (string) $value;
    }

    public function setStatus(?string $value): static
    {
        return $this->setData('status', $value);
    }

}
