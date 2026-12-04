<?php

/**
 * Run a report of Analytics for the GET and QUERY operations.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Reports
 */

declare(strict_types=1);

namespace Mage\Reports\Api;

use ApiPlatform\Metadata\Operation;
use Symfony\Component\HttpFoundation\JsonResponse;

final class AnalyticsReportProvider extends \Maho\ApiPlatform\Provider
{
    use AnalyticsAccessTrait;

    #[\Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        $access = $this->analyticsAccess($this->requireUser());
        $request = $this->analyticsRequest($this->analyticsInput($context), $access);
        return $this->respondRaw(\Mage::getService('reports/analytics')->run($request, $access));
    }
}
