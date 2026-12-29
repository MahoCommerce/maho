<?php

/**
 * Mirrors every HTTP operation of a resource as an MCP tool.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

namespace Maho\ApiPlatform\Metadata;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\ErrorResource;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\McpTool;
use ApiPlatform\Metadata\McpToolCollection;
use ApiPlatform\Metadata\NotExposed;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameterInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use Maho\ApiPlatform\Mcp\SourceOperationResolver;
use Maho\Config\ApiResource as MahoApiResource;

/**
 * API Platform exposes nothing to MCP unless a resource declares `mcp: [...]`, so
 * this derives that list from the operations already declared. Third-party resources
 * are covered without their authors doing anything.
 *
 * Priority 150 puts it outside every metadata factory but the cache, so operations
 * arrive resolved and the tool copies `security` (and the rest) verbatim.
 *
 * Opting out, in order of granularity: `mahoMcp: false` on a Maho-attributed
 * resource, `mcp: []` on any resource, or `extraProperties: ['maho_mcp' => false]`
 * on a single operation. The last one is for operations MCP can't represent, such
 * as one returning a raw file download.
 *
 * @phpstan-type PropertySchema array{type: string, enum?: mixed, description?: string}
 * @phpstan-type ArgumentSchema array{}|array{properties: array<string, PropertySchema>, required: list<string>}
 */
final readonly class McpToolResourceMetadataCollectionFactory implements ResourceMetadataCollectionFactoryInterface
{
    /**
     * Carries the derived filter schema to {@see \Maho\ApiPlatform\Mcp\ToolSchemaFactory},
     * which builds the advertised input schema but only receives the operation.
     */
    public const string LIST_ARGUMENTS = 'maho_mcp_list_arguments';

    /** Per-operation opt-out, set as `extraProperties: ['maho_mcp' => false]`. */
    public const string OPERATION_OPT_OUT = 'maho_mcp';

    /**
     * The section of a plain API Platform resource that the grant of another resource protects,
     * set as `extraProperties: ['maho_mcp_section' => 'Customers']`, so its tools load with the tools of that resource.
     */
    public const string RESOURCE_SECTION = 'maho_mcp_section';

    /** `Put` and `Patch` share `update`; the de-duplication below keeps the first. */
    private const array VERB_SUFFIX = [
        'GET' => 'get',
        'HEAD' => 'get',
        'POST' => 'create',
        'PUT' => 'update',
        'PATCH' => 'update',
        'DELETE' => 'delete',
    ];

    public function __construct(
        private ResourceMetadataCollectionFactoryInterface $decorated,
    ) {}

    #[\Override]
    public function create(string $resourceClass): ResourceMetadataCollection
    {
        $collection = $this->decorated->create($resourceClass);

        foreach ($collection as $index => $resource) {
            // Plain `ApiPlatform\Metadata\ApiResource` counts too. Maho's subclass marks a
            // resource as a grantable permission subject, which product sub-resources
            // deliberately aren't (they gate on the parent's `products/write`), and that
            // says nothing about whether an agent should be able to call them.
            if ($resource instanceof ErrorResource) {
                continue;
            }
            if ($resource instanceof MahoApiResource && $resource->mahoMcp === false) {
                continue;
            }
            if ($resource->getMcp() !== null) {
                continue;
            }

            $tools = $this->deriveTools($resourceClass, $resource);
            if ($tools !== []) {
                $collection[$index] = $resource->withMcp($tools);
            }
        }

        return $collection;
    }

    /**
     * @return array<string, McpTool>
     */
    private function deriveTools(string $resourceClass, ApiResource $resource): array
    {
        $prefix = $this->toolNamePrefix($resourceClass, $resource);

        $tools = [];
        foreach ($resource->getOperations() ?? [] as $sourceName => $operation) {
            // NotExposed is injected by API Platform for resources with no item GET so
            // an IRI can still be generated. It routes nowhere, so it isn't a tool.
            if (!$operation instanceof HttpOperation || $operation instanceof NotExposed) {
                continue;
            }
            if (($operation->getExtraProperties()[self::OPERATION_OPT_OUT] ?? null) === false) {
                continue;
            }

            $suffix = self::VERB_SUFFIX[strtoupper($operation->getMethod())] ?? null;
            if ($suffix === null) {
                continue;
            }
            if ($operation instanceof CollectionOperationInterface && $suffix === 'get') {
                $suffix = 'list';
            }

            $name = $this->toolName($prefix, $operation, $suffix);
            if (isset($tools[$name])) {
                continue;
            }

            $arguments = $operation instanceof CollectionOperationInterface ? $this->listArguments($operation) : [];

            $tools[$name] = $this->buildTool(
                $name,
                $sourceName,
                $suffix,
                $operation,
                $resource,
                $arguments,
            );
        }

        return $tools;
    }

    /**
     * Mirrors `ApiPermissionCompiler::deriveSectionFromNamespace()` so a tool name and
     * the permission section an operator grants in the admin agree.
     */
    private function toolNamePrefix(string $resourceClass, ApiResource $resource): string
    {
        $section = $resource instanceof MahoApiResource
            ? $resource->mahoSection
            : ($resource->getExtraProperties()[self::RESOURCE_SECTION] ?? null);
        if (!is_string($section) || $section === '') {
            $parts = explode('\\', $resourceClass);
            array_pop($parts);
            $section = match (true) {
                $parts === [] => 'other',
                in_array($parts[0], ['Mage', 'Maho'], true) && isset($parts[1]) => $parts[1],
                default => $parts[count($parts) - 1],
            };
        }

        return $this->snake($section);
    }

    /**
     * `/carts/{id}/items/{itemId}/gift-message` + `update` →
     * `checkout_carts_items_gift_message_update`. Built from the URI's static segments
     * because resources like Cart expose a dozen operations sharing one HTTP method.
     */
    private function toolName(string $prefix, HttpOperation $operation, string $suffix): string
    {
        $path = (string) $operation->getUriTemplate();
        $path = preg_replace('#\{[^}]*\}#', '', $path) ?? '';

        $segments = [];
        foreach (explode('/', $path) as $segment) {
            $segment = $this->snake($segment);
            if ($segment !== '' && $segment !== 'rest' && $segment !== 'v2') {
                $segments[] = $segment;
            }
        }

        return implode('_', [$prefix, ...$segments, $suffix]);
    }

    /** Tool names are wire identity, so anything outside `[a-z0-9_]` is folded away. */
    private function snake(string $value): string
    {
        $value = preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $value) ?? $value;
        $value = strtolower($value);
        $value = preg_replace('/[^a-z0-9]+/', '_', $value) ?? $value;

        return trim($value, '_');
    }

    /**
     * What a list tool accepts beyond pagination: the query parameters that the collection operation
     * declares, see {@see ListFilterResourceMetadataCollectionFactory}.
     *
     * @return ArgumentSchema
     */
    private function listArguments(HttpOperation $operation): array
    {
        $properties = [];
        $required = [];
        foreach ($operation->getParameters() ?? [] as $key => $parameter) {
            $key = $parameter->getKey() ?? $key;
            if (!$parameter instanceof QueryParameterInterface) {
                continue;
            }
            $schema = $parameter->getSchema() ?? [];
            $properties[$key] = array_filter([
                'type' => in_array($schema['type'] ?? null, ['integer', 'number', 'boolean'], true) ? $schema['type'] : 'string',
                'enum' => $schema['enum'] ?? null,
                'description' => $parameter->getDescription(),
            ], static fn(mixed $value): bool => $value !== null && $value !== '');
            if ($parameter->getRequired() === true) {
                $required[] = $key;
            }
        }

        return $properties === [] ? [] : ['properties' => $properties, 'required' => $required];
    }

    /**
     * @param ArgumentSchema $listArguments
     */
    private function buildTool(
        string $name,
        string $sourceName,
        string $suffix,
        HttpOperation $operation,
        ApiResource $resource,
        array $listArguments,
    ): McpTool {
        $class = $operation instanceof CollectionOperationInterface ? McpToolCollection::class : McpTool::class;

        return new $class(
            name: $name,
            title: sprintf('%s %s', ucfirst($suffix), preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', ' ', $operation->getShortName() ?? 'record')),
            description: $this->description($operation, $resource),
            annotations: $this->annotations($operation),
            method: $operation->getMethod(),
            uriTemplate: $operation->getUriTemplate(),
            inputFormats: $operation->getInputFormats(),
            outputFormats: $operation->getOutputFormats(),
            uriVariables: $operation->getUriVariables(),
            requirements: $operation->getRequirements(),
            shortName: $operation->getShortName(),
            class: $operation->getClass(),
            normalizationContext: $operation->getNormalizationContext(),
            denormalizationContext: $operation->getDenormalizationContext(),
            security: $operation->getSecurity(),
            securityMessage: $operation->getSecurityMessage(),
            openapi: $operation->getOpenapi(),
            input: $operation->getInput(),
            output: $operation->getOutput(),
            provider: $operation->getProvider(),
            processor: $operation->getProcessor(),
            stateOptions: $operation->getStateOptions(),
            extraProperties: $operation->getExtraProperties() + array_filter([
                SourceOperationResolver::SOURCE_OPERATION => $sourceName,
                self::LIST_ARGUMENTS => $listArguments,
            ], boolval(...)),
        );
    }

    /**
     * @return array{readOnlyHint: bool, destructiveHint: bool, idempotentHint: bool, openWorldHint: bool}
     */
    private function annotations(HttpOperation $operation): array
    {
        $method = strtoupper($operation->getMethod());

        return [
            'readOnlyHint' => $method === 'GET' || $method === 'HEAD',
            // Only a delete removes what an agent can't put back, so clients don't
            // prompt on every write.
            'destructiveHint' => $operation instanceof Delete,
            'idempotentHint' => !$operation instanceof Post,
            'openWorldHint' => false,
        ];
    }

    /**
     * An operation with no `description:` inherits the resource's, which describes
     * the resource ("CMS Block resource") rather than the action, so a get and a list
     * end up advertising identical text and a model can't tell them apart. Fall back
     * to a generated sentence in that case.
     */
    private function description(HttpOperation $operation, ApiResource $resource): string
    {
        $description = $operation->getDescription();

        if ($description === null || $description === $resource->getDescription()) {
            return $this->generatedDescription($operation);
        }

        return $description;
    }

    private function generatedDescription(HttpOperation $operation): string
    {
        $shortName = $operation->getShortName() ?? 'record';
        $method = strtoupper($operation->getMethod());

        return match (true) {
            $operation instanceof CollectionOperationInterface => sprintf('List %s records, one page at a time.', $shortName),
            $method === 'GET', $method === 'HEAD' => sprintf('Fetch one %s by its identifier.', $shortName),
            $method === 'POST' => sprintf('Create a %s.', $shortName),
            $method === 'DELETE' => sprintf('Delete one %s by its identifier.', $shortName),
            default => sprintf('Update one %s by its identifier.', $shortName),
        };
    }
}
