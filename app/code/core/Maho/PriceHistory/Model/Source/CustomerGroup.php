<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * Every customer group, NOT LOGGED IN included.
 */
class Maho_PriceHistory_Model_Source_CustomerGroup
{
    /**
     * @return list<array{value: int, label: string}>
     */
    public function toOptionArray(): array
    {
        return array_map(
            static fn(array $option): array => ['value' => (int) $option['value'], 'label' => (string) $option['label']],
            Mage::getResourceModel('customer/group_collection')->loadData()->toOptionArray(),
        );
    }
}
