<?php

/**
 * Convert the arguments of a call to the scalar types of its parameters, as PHP did before strict types.
 *
 * Layout XML, template directives and API clients give arguments as strings. Use this class before a dynamic
 * call with such arguments, so that a typed parameter gets the value that PHP gave it in coercive mode.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho;

use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;

final class ArgumentCoercer
{
    /**
     * Return $args with each scalar converted to the type of its parameter in $callable.
     *
     * @param array<array-key, mixed> $args
     * @return array<array-key, mixed>
     */
    public static function coerce(callable $callable, array $args): array
    {
        $reflection = self::reflect($callable);
        if ($reflection === null) {
            return $args;
        }
        $params = $reflection->getParameters();
        if ($params === []) {
            return $args;
        }
        $last = end($params);
        $position = 0;
        foreach ($args as $key => $value) {
            if (is_string($key)) {
                $param = array_find($params, fn(\ReflectionParameter $candidate): bool => $candidate->getName() === $key);
            } else {
                $param = $params[$position] ?? ($last->isVariadic() ? $last : null);
                $position++;
            }
            if ($param !== null) {
                $args[$key] = self::coerceValue($value, $param->getType());
            }
        }
        return $args;
    }

    /**
     * Convert $value to the scalar type that $type accepts, with the rules of the coercive mode.
     */
    public static function coerceValue(mixed $value, ?ReflectionType $type): mixed
    {
        if ($type === null || $value === null || (!is_scalar($value) && !$value instanceof \Stringable)) {
            return $value;
        }
        $names = [];
        foreach ($type instanceof ReflectionUnionType ? $type->getTypes() : [$type] as $named) {
            if (!$named instanceof ReflectionNamedType) {
                return $value;
            }
            $names[$named->getName()] = true;
        }
        if (isset($names['mixed'])) {
            return $value;
        }
        if (isset($names['true']) || isset($names['false'])) {
            $names['bool'] = true;
        }
        if ($value instanceof \Stringable) {
            if (isset($names['object'])) {
                return $value;
            }
            foreach (array_keys($names) as $name) {
                if ($value instanceof $name) {
                    return $value;
                }
            }
            return isset($names['string']) ? (string) $value : $value;
        }
        $kind = get_debug_type($value);
        if (isset($names[$kind])) {
            return $value;
        }
        if (is_string($value)) {
            if (is_numeric($value)) {
                $number = $value + 0;
                if (isset($names['int']) && (is_int($number) || !isset($names['float']))) {
                    return (int) $number;
                }
                if (isset($names['float'])) {
                    return (float) $number;
                }
            }
            return isset($names['bool']) ? (bool) $value : $value;
        }
        if (is_int($value) && isset($names['float'])) {
            return (float) $value;
        }
        if (is_float($value) && isset($names['int']) && $value === floor($value)) {
            return (int) $value;
        }
        if (isset($names['string'])) {
            return (string) $value;
        }
        if (isset($names['int']) && !is_float($value)) {
            return (int) $value;
        }
        if (isset($names['float'])) {
            return (float) $value;
        }
        if (isset($names['bool'])) {
            return (bool) $value;
        }
        return $value;
    }

    private static function reflect(callable $callable): ?ReflectionFunctionAbstract
    {
        try {
            if (is_array($callable)) {
                [$target, $method] = $callable;
                if (!method_exists($target, $method)) {
                    return null;
                }
                return new ReflectionMethod($target, $method);
            }
            if (is_string($callable) && str_contains($callable, '::')) {
                return new ReflectionMethod($callable);
            }
            if ($callable instanceof \Closure || is_string($callable)) {
                return new ReflectionFunction($callable);
            }
            return new ReflectionMethod($callable, '__invoke');
        } catch (\ReflectionException) {
            return null;
        }
    }
}
