<?php

/**
 * An error response of the PayPal REST API.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Paypal
 */

declare(strict_types=1);

/**
 * @phpstan-type PaypalError array{name?: string, message?: string, debug_id?: string, details?: list<array{issue?: string, description?: string, ...}>, ...}
 */
class Maho_Paypal_Model_Api_Exception extends Mage_Core_Exception
{
    public const string ISSUE_INSTRUMENT_DECLINED = 'INSTRUMENT_DECLINED';

    /**
     * @param PaypalError $error The decoded body of the response, empty when it is not JSON
     */
    public function __construct(
        private readonly string $operation,
        private readonly int $httpStatus,
        private readonly array $error,
    ) {
        $description = $error['details'][0]['description'] ?? $error['message'] ?? $this->getIssue() ?? "HTTP {$httpStatus}";
        parent::__construct(Mage::helper('paypal')->__('PayPal returned an error: %s', $description));
    }

    /**
     * The API call that failed, such as captureOrder.
     */
    public function getOperation(): string
    {
        return $this->operation;
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    /**
     * The code of the first detail, such as INSTRUMENT_DECLINED, or the name of the error when it has no details.
     */
    public function getIssue(): ?string
    {
        return $this->error['details'][0]['issue'] ?? $this->error['name'] ?? null;
    }

    /**
     * The ID that PayPal support asks for to find the request.
     */
    public function getDebugId(): ?string
    {
        return $this->error['debug_id'] ?? null;
    }

    /**
     * @return PaypalError
     */
    public function getError(): array
    {
        return $this->error;
    }

    /**
     * True when the bank or the card issuer refused the funding source that the buyer chose.
     */
    public function isInstrumentDeclined(): bool
    {
        return $this->getIssue() === self::ISSUE_INSTRUMENT_DECLINED;
    }
}
