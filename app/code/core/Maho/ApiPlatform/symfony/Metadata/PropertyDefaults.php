<?php

/**
 * Gives the default values of the properties of a resource that do not accept null.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

namespace Maho\ApiPlatform\Metadata;

/**
 * A null in a REST body gives such a property its default value. An empty text is not a default: it marks a field that
 * needs a value, so a null for it is an error.
 */
final class PropertyDefaults
{
    /** @var array<class-string, array<string, mixed>> */
    private static array $defaults = [];

    /**
     * @param class-string $class
     * @return array<string, mixed> the default values by property name
     */
    public static function of(string $class): array
    {
        if (!isset(self::$defaults[$class])) {
            self::$defaults[$class] = [];
            foreach (new \ReflectionClass($class)->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
                if (!$property->isStatic() && $property->hasDefaultValue() && $property->getType()?->allowsNull() === false && $property->getDefaultValue() !== '') {
                    self::$defaults[$class][$property->getName()] = $property->getDefaultValue();
                }
            }
        }
        return self::$defaults[$class];
    }

    /**
     * Let the JSON schema of a PATCH body accept null for each property that a null resets.
     *
     * @param class-string $class
     * @param array<string, mixed>|\ArrayObject<string, mixed> $properties
     * @return array<string, mixed>|\ArrayObject<string, mixed>
     */
    public static function allowNull(string $class, array|\ArrayObject $properties): array|\ArrayObject
    {
        $defaults = self::of($class);
        foreach ($properties as $name => $schema) {
            $schema = $schema instanceof \ArrayObject ? $schema->getArrayCopy() : (array) $schema;
            if (array_key_exists($name, $defaults) && is_string($schema['type'] ?? null)) {
                $schema['type'] = [$schema['type'], 'null'];
            }
            if (isset($schema['enum']) && in_array('null', (array) ($schema['type'] ?? []), true) && !in_array(null, $schema['enum'], true)) {
                $schema['enum'][] = null;
            }
            $properties[$name] = $schema;
        }
        return $properties;
    }
}
