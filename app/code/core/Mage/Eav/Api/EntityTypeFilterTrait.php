<?php

/**
 * Read the entity type that a list of attributes or of attribute sets needs.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

namespace Mage\Eav\Api;

use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

trait EntityTypeFilterTrait
{
    /**
     * @param array<string, mixed> $filters
     * @throws BadRequestHttpException when the entity type is missing or the admin does not manage it
     */
    private function readEntityTypeFilter(array $filters, bool $withSets = false): string
    {
        $code = $filters['entityType'] ?? null;
        $codes = \Mage::helper('eav')->getManagedEntityTypeCodes($withSets);
        if (!is_string($code) || $code === '') {
            throw new BadRequestHttpException('The entityType query parameter is required. It must be one of: ' . implode(', ', $codes));
        }
        if (!in_array($code, $codes, true)) {
            throw new BadRequestHttpException(sprintf('"%s" is not a valid entityType. It must be one of: %s', $code, implode(', ', $codes)));
        }
        return $code;
    }
}
