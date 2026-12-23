<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

namespace Tests\Helpers;

use Maho\UtcClock;
use OTPHP\TOTP;

final class TwofaCode
{
    private const int MIN_SECONDS_LEFT = 5;

    /**
     * Return the current 2FA code of $secret. A code is valid only until its period ends, so when less than
     * 5 seconds are left, wait for the next period.
     */
    public static function current(#[\SensitiveParameter] string $secret): string
    {
        $totp = TOTP::createFromSecret($secret, new UtcClock());
        if ($totp->expiresIn() < self::MIN_SECONDS_LEFT) {
            sleep($totp->expiresIn() + 1);
        }
        return $totp->now();
    }
}
