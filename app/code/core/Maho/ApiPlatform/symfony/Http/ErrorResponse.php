<?php

/**
 * The JSON error body of the API: `error`, `message` and `code`. The code is always the HTTP status.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

namespace Maho\ApiPlatform\Http;

use Symfony\Component\HttpFoundation\JsonResponse;

final class ErrorResponse extends JsonResponse
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(int $status, string $error, string $message, array $headers = [])
    {
        parent::__construct(['error' => $error, 'message' => $message, 'code' => $status], $status, $headers);
    }
}
