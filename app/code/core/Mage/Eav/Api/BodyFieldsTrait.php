<?php

/**
 * Read the fields that the bodies of attributes and of attribute sets share.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

namespace Mage\Eav\Api;

use Maho\ApiPlatform\Http\RequestInput;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

trait BodyFieldsTrait
{
    private const array IGNORED_FIELDS = ['extensions', '@context', '@id', '@type'];

    /**
     * Return the entityType field of a body that creates a record.
     *
     * @throws \Mage_Core_Exception_Input when the field is missing or the admin does not manage the entity type
     */
    private function readEntityType(RequestInput $input, bool $withSets = false): string
    {
        $code = $input->string('entityType');
        $codes = \Mage::helper('eav')->getManagedEntityTypeCodes($withSets);
        if ($code === null || !in_array($code, $codes, true)) {
            throw new \Mage_Core_Exception_Input()
                ->addError('entity_type', \Mage::helper('eav')->__('The entity type must be one of: %s', implode(', ', $codes)));
        }
        return $code;
    }

    /**
     * Return the object $field of $body: an ID of a store view or of a website, and a text for each. null and an empty
     * text both give an empty text. Return null when the body does not have the field.
     *
     * @param array<string, mixed> $body
     * @return array<int, string>|null
     */
    private function readIdMap(array $body, string $field): ?array
    {
        $map = RequestInput::of($body)->array($field);
        if ($map === null) {
            return null;
        }
        $input = RequestInput::of($map, $field);
        $result = [];
        foreach (array_keys($map) as $key) {
            // A JSON list also has the key 0, which is no store view and no website
            if (!is_int($key) || $key < 1) {
                throw new BadRequestHttpException(sprintf('%s must be an object whose keys are IDs, for example {"1": "text"}', $field));
            }
            $result[$key] = trim($input->string((string) $key) ?? '');
        }
        return $result;
    }
}
