<?php

/**
 * Gives each REST list the names of its query parameters.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

namespace Maho\ApiPlatform\Metadata;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Parameters;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;

/**
 * The args of the GraphQL query `collection_query` are the filters of the list on the base path of the resource
 * (`/orders`, not `/customers/me/orders`). This class adds each one as a {@see ListFilter}, so the OpenAPI document,
 * the MCP tools and the check of unknown parameters read one source. A list with other filters declares its own.
 */
final readonly class ListFilterResourceMetadataCollectionFactory implements ResourceMetadataCollectionFactoryInterface
{
    /** Extra property of a list: the names of the query parameters that it accepts. A name that ends with * is a prefix. */
    public const string QUERY_PARAMETERS = 'maho_query_parameters';

    private const array PAGINATION_ARGS = ['page' => true, 'pageSize' => true];

    public function __construct(
        private ResourceMetadataCollectionFactoryInterface $decorated,
    ) {}

    #[\Override]
    public function create(string $resourceClass): ResourceMetadataCollection
    {
        $collection = $this->decorated->create($resourceClass);

        foreach ($collection as $resource) {
            $operations = $resource->getOperations();
            if ($operations === null) {
                continue;
            }
            $basePath = $this->basePath($resource);
            $filters = $this->graphQlFilters($resource);
            $lists = [];
            foreach ($operations as $name => $operation) {
                if (!$operation instanceof HttpOperation || !$operation instanceof CollectionOperationInterface) {
                    continue;
                }
                $parameters = iterator_to_array($operation->getParameters() ?? []);
                if ($operation->getUriTemplate() === $basePath) {
                    $parameters += $filters;
                }
                if ($operation->getMethod() === HttpOperation::METHOD_GET && $parameters !== []) {
                    $operation = $operation->withParameters(new Parameters($parameters));
                }
                $declared = $operation->getExtraProperties()[self::QUERY_PARAMETERS] ?? [];
                $lists[$name] = [$operation, [...array_map(strval(...), array_keys($parameters)), ...$declared]];
            }

            // A QUERY takes the parameters of the GET on the same path in its body
            $names = [];
            foreach ($lists as [$operation, $keys]) {
                $names[$operation->getUriTemplate()] = array_values(array_unique([...$names[$operation->getUriTemplate()] ?? [], ...$keys]));
            }
            foreach ($lists as $name => [$operation]) {
                $operations->add($name, $operation->withExtraProperties(
                    [self::QUERY_PARAMETERS => $names[$operation->getUriTemplate()]] + $operation->getExtraProperties(),
                ));
            }
        }

        return $collection;
    }

    /**
     * @return array<string, ListFilter>
     */
    private function graphQlFilters(ApiResource $resource): array
    {
        $filters = [];
        foreach ($resource->getGraphQlOperations() ?? [] as $operation) {
            if (!$operation instanceof QueryCollection || $operation->getName() !== 'collection_query') {
                continue;
            }
            // `args` replaces the generated args, `extraArgs` adds to them
            foreach (array_diff_key(($operation->getArgs() ?? []) + ($operation->getExtraArgs() ?? []), self::PAGINATION_ARGS) as $name => $definition) {
                $type = (string) ($definition['type'] ?? 'String');
                $filters[(string) $name] = (new ListFilter(
                    (string) ($definition['description'] ?? ''),
                    match (rtrim($type, '!')) {
                        'Int' => 'integer',
                        'Float' => 'number',
                        'Boolean' => 'boolean',
                        default => 'string',
                    },
                    required: str_ends_with($type, '!'),
                ))->withKey((string) $name);
            }
        }
        return $filters;
    }

    /**
     * Return the shortest path of a list of $resource, without its placeholders.
     */
    private function basePath(ApiResource $resource): ?string
    {
        $basePath = null;
        $depth = PHP_INT_MAX;
        foreach ($resource->getOperations() ?? [] as $operation) {
            if (!$operation instanceof HttpOperation || !$operation instanceof CollectionOperationInterface) {
                continue;
            }
            $path = preg_replace('#\{[^}]*\}#', '', (string) $operation->getUriTemplate()) ?? '';
            $segments = count(array_filter(explode('/', $path), boolval(...)));
            if ($segments < $depth) {
                $basePath = $operation->getUriTemplate();
                $depth = $segments;
            }
        }
        return $basePath;
    }
}
