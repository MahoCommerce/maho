<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Helper_Js extends Mage_Core_Helper_Js
{
    #[\Override]
    protected ?string $_moduleName = 'Mage_Adminhtml';

    /**
     * Decode serialized grid data
     *
     * Ignores non-numeric array keys
     *
     * '1&2&3&4' will be decoded into [1, 2, 3, 4];
     *
     * otherwise the following format is anticipated:
     * 1=<encoded string>&2=<encoded string>:
     * [
     *   1 => [...],
     *   2 => [...],
     * ]
     *
     * The values of an entry are its strings, as the grid serializer posts them. Other values are ignored.
     *
     * @return list<int>|array<int, array<int|string, string>> the IDs, or the fields of each ID, by ID
     */
    public function decodeGridSerializedInput(string $encoded): array
    {
        $isSimplified = !str_contains($encoded, '=');
        $result = [];
        parse_str($encoded, $decoded);
        foreach ($decoded as $key => $value) {
            if (is_numeric($key)) {
                if ($isSimplified) {
                    $result[] = (int) $key;
                } else {
                    parse_str(base64_decode($value), $fields);
                    $result[(int) $key] = array_filter($fields, is_string(...));
                }
            }
        }
        return $result;
    }
}
