<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogRule
 */

declare(strict_types=1);

/**
 * Option source listing catalog price rules, used by the On Sale widget rule_id parameter.
 */
class Mage_CatalogRule_Model_Source_Rule
{
    /**
     * @return list<array{value: int|string, label: ?string}> the active rules by rule ID, after an option with the value '' for all active rules
     */
    public function toOptionArray(): array
    {
        $options = [
            ['value' => '', 'label' => Mage::helper('catalogrule')->__('-- All Active Rules --')],
        ];

        /** @var Mage_CatalogRule_Model_Resource_Rule_Collection $collection */
        $collection = Mage::getResourceModel('catalogrule/rule_collection');
        $collection->addFieldToSelect(['rule_id', 'name'])
            ->addFieldToFilter('is_active', 1)
            ->setOrder('name', Maho\Db\Select::SQL_ASC);

        foreach ($collection as $rule) {
            $options[] = [
                'value' => (int) $rule->getId(),
                'label' => $rule->getName(),
            ];
        }

        return $options;
    }
}
