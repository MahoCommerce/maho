<?php

/**
 * Gives a field that is null in a REST body the default value of its property.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

namespace Maho\ApiPlatform\Serializer;

use Maho\ApiPlatform\Metadata\PropertyDefaults;
use Maho\ApiPlatform\Resource;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * A property that does not accept null, such as `bool $isActive = true`, would refuse the null. A GraphQL mutation
 * ignores a null.
 */
final class NullToDefaultDenormalizer implements DenormalizerInterface, DenormalizerAwareInterface
{
    use DenormalizerAwareTrait;

    #[\Override]
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        foreach (PropertyDefaults::of($type) as $property => $default) {
            if (array_key_exists($property, $data) && $data[$property] === null) {
                $data[$property] = $default;
            }
        }
        return $this->denormalizer->denormalize($data, $type, $format, [self::class => true] + $context);
    }

    #[\Override]
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return !isset($context[self::class]) && $format !== 'graphql' && is_array($data) && is_subclass_of($type, Resource::class);
    }

    /**
     * @return array<string, bool|null>
     */
    #[\Override]
    public function getSupportedTypes(?string $format): array
    {
        return ['object' => false];
    }
}
