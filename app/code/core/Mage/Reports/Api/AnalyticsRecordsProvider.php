<?php

/**
 * List the rows behind the numbers of a report of Analytics.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Reports
 */

declare(strict_types=1);

namespace Mage\Reports\Api;

use ApiPlatform\Metadata\Operation;
use Maho\ApiPlatform\Http\RequestInput;
use Symfony\Component\HttpFoundation\JsonResponse;

final class AnalyticsRecordsProvider extends \Maho\ApiPlatform\Provider
{
    use AnalyticsAccessTrait;

    #[\Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        $access = $this->analyticsAccess($this->requireUser());
        $input = $this->analyticsInput($context);
        $read = RequestInput::of($input);
        $request = $this->analyticsRequest($input, $access, ['sort', 'limit', 'offset']);
        return $this->respondRaw(\Mage::getService('reports/analytics')->records(
            $request,
            $access,
            $read->string('sort'),
            $read->int('limit') ?? \Mage_Reports_Model_Analytics_Runner::RECORDS_LIMIT,
            max(0, $read->int('offset') ?? 0),
        ));
    }
}
