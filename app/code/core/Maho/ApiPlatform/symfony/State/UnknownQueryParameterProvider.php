<?php

/**
 * Refuses a query parameter that a REST list does not know, and gives `q` its real name, `search`.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

namespace Maho\ApiPlatform\State;

use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Maho\ApiPlatform\Metadata\ListFilterResourceMetadataCollectionFactory;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Without this check, a list ignores a filter with a wrong name and returns every record.
 *
 * @implements ProviderInterface<object>
 */
final readonly class UnknownQueryParameterProvider implements ProviderInterface
{
    /** Every list takes these. */
    private const array COMMON = ['page', 'itemsPerPage', 'pageSize', 'store'];

    /**
     * @param ProviderInterface<object> $decorated
     */
    public function __construct(private ProviderInterface $decorated) {}

    #[\Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $request = $context['request'] ?? null;
        $names = $operation->getExtraProperties()[ListFilterResourceMetadataCollectionFactory::QUERY_PARAMETERS] ?? null;
        if ($request instanceof Request && $operation instanceof HttpOperation && is_array($names)) {
            $sent = $request->attributes->get('_api_query_parameters') ?? [];
            $this->assertKnown(array_map(strval(...), array_keys($sent)), $names);
            if (isset($sent['q']) && !in_array('q', $names, true)) {
                // The read provider takes the filters from "_api_filters" before the query string
                $filters = array_diff_key($sent, ['q' => true]) + ['search' => $sent['q']];
                $request->attributes->set('_api_filters', $filters);
            }
        }

        return $this->decorated->provide($operation, $uriVariables, $context);
    }

    /**
     * @param list<string> $sent
     * @param list<string> $names
     */
    private function assertKnown(array $sent, array $names): void
    {
        $known = [...$names, ...self::COMMON, ...(in_array('search', $names, true) ? ['q'] : [])];
        $unknown = array_filter($sent, static fn(string $name): bool => !array_any(
            $known,
            static fn(string $pattern): bool => str_ends_with($pattern, '*') ? str_starts_with($name, rtrim($pattern, '*')) : $name === $pattern,
        ));
        if ($unknown !== []) {
            throw new BadRequestHttpException(sprintf(
                'Unknown query parameter: %s. This list accepts: %s.',
                implode(', ', $unknown),
                implode(', ', [...$names, ...self::COMMON]),
            ));
        }
    }
}
