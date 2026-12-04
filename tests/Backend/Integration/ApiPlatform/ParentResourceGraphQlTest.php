<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Link;

uses(Tests\MahoBackendTestCase::class);

// API Platform generates default GraphQL queries and mutations for a resource that declares no graphQlOperations.
// The generated operations have no URI variable of the parent record, so for a resource under a parent URI
// (/products/{productId}/custom-options) they cannot work: a query answers "Product not found", a mutation fails.

beforeEach(function (): void {
    // The API kernel autoloads the Api classes; a backend test does not boot it
    static $registered = false;
    if (!$registered) {
        spl_autoload_register(function (string $class): void {
            if (!str_starts_with($class, 'Mage\\') && !str_starts_with($class, 'Maho\\')) {
                return;
            }
            $file = Mage::getBaseDir() . '/app/code/core/' . str_replace('\\', '/', $class) . '.php';
            if (is_file($file)) {
                require $file;
            }
        });
        $registered = true;
    }
});

/**
 * The API resources whose REST operations all take the ID of a parent record from the URI, by class name.
 *
 * @return array<string, ApiResource>
 */
function parentResourceGraphQlResources(): array
{
    $resources = [];
    foreach (glob(Mage::getBaseDir() . '/app/code/core/{Mage,Maho}/*/Api/*.php', GLOB_BRACE) ?: [] as $file) {
        $relative = substr($file, strlen(Mage::getBaseDir() . '/app/code/core/'), -4);
        $class = str_replace('/', '\\', $relative);
        if (!class_exists($class)) {
            continue;
        }
        foreach ((new ReflectionClass($class))->getAttributes(ApiResource::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
            /** @var ApiResource $resource */
            $resource = $attribute->newInstance();
            $parentLinks = 0;
            $operations = 0;
            foreach ($resource->getOperations() ?? [] as $operation) {
                if (!$operation instanceof HttpOperation || $operation->getName() === 'download_option_file') {
                    continue;
                }
                $operations++;
                foreach ($operation->getUriVariables() ?? [] as $variable) {
                    if ($variable instanceof Link && $variable->getFromClass() !== null && $variable->getFromClass() !== $class) {
                        $parentLinks++;
                        break;
                    }
                }
            }
            if ($operations > 0 && $parentLinks === $operations) {
                $resources[$class] = $resource;
            }
        }
    }
    return $resources;
}

it('finds the product sub-resources', function (): void {
    expect(array_keys(parentResourceGraphQlResources()))->toContain(
        'Mage\Catalog\Api\BundleOption',
        'Mage\Catalog\Api\ConfigurableSetup',
        'Mage\Catalog\Api\DownloadableLink',
        'Mage\Catalog\Api\GroupedProductLink',
        'Mage\Catalog\Api\ProductCustomOption',
        'Mage\Catalog\Api\ProductGroupPrice',
        'Mage\Catalog\Api\ProductLink',
        'Mage\Catalog\Api\ProductMedia',
        'Mage\Catalog\Api\ProductTierPrice',
    );
});

it('declares the GraphQL operations of each resource under a parent URI', function (): void {
    $generated = array_keys(array_filter(
        parentResourceGraphQlResources(),
        fn(ApiResource $resource): bool => $resource->getGraphQlOperations() === null,
    ));

    expect($generated)->toBe([]);
});
