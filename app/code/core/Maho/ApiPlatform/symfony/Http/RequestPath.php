<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

namespace Maho\ApiPlatform\Http;

use Symfony\Component\HttpFoundation\Request;

/**
 * The path of a request as the router matches it.
 *
 * Request::getPathInfo() keeps the percent-encoding, but the router decodes the path once before it matches a
 * route. A listener that compares the raw path with a route prefix misses "/api/%67raphql", which the router
 * serves as "/api/graphql". Compare the result of of() instead.
 */
final class RequestPath
{
    public static function of(Request $request): string
    {
        return rawurldecode($request->getPathInfo());
    }
}
