<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

class Mage_Core_Helper_Array extends Mage_Core_Helper_Abstract
{
    #[\Override]
    protected ?string $_moduleName = 'Mage_Core';

    /**
     * Merge array recursive without overwrite keys.
     * PHP function array_merge_recursive merge array
     * with overwrite num keys
     *
     * @template TValue
     * @param array<int|string, TValue> $baseArray
     * @param array<int|string, TValue> $mergeArray
     * @return array<int|string, TValue>
     */
    public function mergeRecursiveWithoutOverwriteNumKeys(array $baseArray, array $mergeArray): array
    {
        foreach ($mergeArray as $key => $value) {
            if (is_array($value)) {
                if (is_array($baseArray[$key] ?? null)) {
                    $baseArray[$key] = $this->mergeRecursiveWithoutOverwriteNumKeys($baseArray[$key], $value);
                } else {
                    $baseArray[$key] = $value;
                }
            } else {
                if ($key) {
                    $baseArray[$key] = $value;
                } else {
                    $baseArray[] = $value;
                }
            }
        }

        return $baseArray;
    }
}
