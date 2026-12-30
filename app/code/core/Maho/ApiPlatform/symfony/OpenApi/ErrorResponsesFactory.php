<?php

/**
 * Adds the errors that every operation can give to the OpenAPI document.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

namespace Maho\ApiPlatform\OpenApi;

use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\PathItem;
use ApiPlatform\OpenApi\Model\Response;
use ApiPlatform\OpenApi\OpenApi;

/**
 * API Platform documents 400, 403, 404 and 422 for some operations only. A bad token gives a 401 on every path.
 */
final readonly class ErrorResponsesFactory implements OpenApiFactoryInterface
{
    private const array READ = [400 => 'Invalid query parameter or header', 401 => 'The token is missing, not valid or expired'];

    private const array WRITE = [
        401 => 'The token is missing, not valid or expired',
        409 => 'The state of the record does not allow the action, or a request with the same X-Idempotency-Key still runs',
        429 => 'Too many requests. Retry-After gives the seconds to wait',
    ];

    public function __construct(private OpenApiFactoryInterface $decorated) {}

    #[\Override]
    public function __invoke(array $context = []): OpenApi
    {
        $openApi = ($this->decorated)($context);
        $paths = $openApi->getPaths();
        foreach ($paths->getPaths() as $path => $item) {
            $paths->addPath($path, $this->withErrors($item, str_contains($path, '{')));
        }
        return $openApi;
    }

    private function withErrors(PathItem $item, bool $hasRecord): PathItem
    {
        $write = self::WRITE + ($hasRecord ? [404 => 'Not found'] : []);
        foreach (['Get' => self::READ, 'Post' => $write, 'Put' => $write, 'Patch' => $write, 'Delete' => $write] as $method => $errors) {
            $operation = $item->{'get' . $method}();
            if ($operation instanceof Operation) {
                $item = $item->{'with' . $method}($this->withResponses($operation, $errors));
            }
        }
        return $item;
    }

    /**
     * @param array<int, string> $errors the description by status
     */
    private function withResponses(Operation $operation, array $errors): Operation
    {
        $responses = $operation->getResponses() ?? [];
        $content = array_find($responses, static fn(mixed $response, int|string $status): bool => (int) $status >= 400)?->getContent();
        foreach ($errors as $status => $description) {
            $responses[$status] ??= new Response($description, $content);
        }
        ksort($responses);
        return $operation->withResponses($responses);
    }
}
