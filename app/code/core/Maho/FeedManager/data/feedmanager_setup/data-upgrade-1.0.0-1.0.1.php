<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_FeedManager
 */

declare(strict_types=1);

/** @var Mage_Core_Model_Resource_Setup $this */
$installer = $this;
$installer->startSetup();

$connection = $installer->getConnection();
$dynamicRuleTable = $installer->getTable('feedmanager/dynamic_rule');

// The rule engine does not know the operators of data-install-1.0.0.php, and no rule form offers them.
// So a stored one always comes from the installed rule, also in a rule that the merchant changed.
// The engine cannot compare two attributes, so 'lt_attr' becomes the check for a value.
$replaceOldOperators = static function (array $condition) use (&$replaceOldOperators): array {
    if (isset($condition['conditions'])) {
        $condition['conditions'] = array_map($replaceOldOperators, $condition['conditions']);
    }
    if (($condition['operator'] ?? null) === 'eq') {
        $condition['operator'] = '==';
    } elseif (($condition['operator'] ?? null) === 'notnull') {
        $condition['operator'] = 'is_not_empty';
    } elseif (($condition['operator'] ?? null) === 'lt_attr') {
        $condition['operator'] = 'is_not_empty';
        $condition['value'] = '';
    }
    return $condition;
};

$buildConditions = static fn(string $aggregator, array ...$conditions): array => [
    'type' => 'feedmanager/rule_condition_combine',
    'attribute' => null,
    'operator' => null,
    'value' => '1',
    'is_value_processed' => null,
    'aggregator' => $aggregator,
    'conditions' => array_map(static fn(array $condition): array => [
        'type' => 'feedmanager/rule_condition_product',
        'attribute' => $condition[0],
        'operator' => $condition[1],
        'value' => $condition[2],
        'is_value_processed' => false,
    ], $conditions),
];
$installedCase = static fn(?array $conditions, string $type, ?string $value, ?string $attribute): array => [
    'conditions' => $conditions,
    'output_type' => $type,
    'output_value' => $value,
    'output_attribute' => $attribute,
    'combined_position' => 'prefix',
    'is_default' => $type === 'static' && $conditions === null,
];
$savedCase = static fn(?array $conditions, string $type, string $value, string $attribute): array => [
    'output_type' => $type,
    'output_value' => $value,
    'output_attribute' => $attribute,
    'combined_position' => 'prefix',
    'is_default' => $conditions === null,
    'conditions' => $conditions,
];

// A save in the rule form stored '==' in place of the old operators, in exactly the layout of $formConditions.
// Stock Status and Availability are correct after such a save.
$formConditions = [
    'identifier_exists' => [
        $buildConditions('any', ['gtin', '==', ''], ['mpn', '==', '']),
        $buildConditions('any', ['gtin', 'is_not_empty', ''], ['mpn', 'is_not_empty', '']),
    ],
    'sale_price' => [
        $buildConditions('all', ['special_price', '==', 0], ['special_price', '==', 0]),
        $buildConditions('all', ['special_price', 'is_not_empty', '']),
    ],
];

// The only case is the Fallback row of the form, so that the merchant can add cases before it
$salePriceCases = [$savedCase(null, 'attribute', '', '_sale_price')];
$unchangedSalePriceCases = [
    [
        $installedCase(
            $buildConditions('all', ['special_price', 'notnull', ''], ['special_price', 'lt_attr', 'price']),
            'attribute',
            null,
            'special_price',
        ),
        $installedCase(null, 'static', '', null),
    ],
    [
        $savedCase($formConditions['sale_price'][0], 'attribute', '', 'special_price'),
        $savedCase(null, 'static', '', ''),
    ],
];

$rules = $connection->fetchAll(
    $connection->select()
        ->from($dynamicRuleTable, ['code', 'cases', 'description'])
        ->where('code IN (?)', ['stock_status', 'availability', 'identifier_exists', 'sale_price']),
);

foreach ($rules as $rule) {
    $stored = Mage::helper('core/string')->unserialize($rule['cases']);
    if (!is_array($stored)) {
        continue;
    }

    [$formCondition, $repairedCondition] = $formConditions[$rule['code']] ?? [null, null];
    $repairCase = static function (mixed $case) use ($rule, $replaceOldOperators, $formCondition, $repairedCondition): mixed {
        if (!is_array($case) || !is_array($case['conditions'] ?? null)) {
            return $case;
        }
        if ($case['conditions'] !== $formCondition) {
            $case['conditions'] = $replaceOldOperators($case['conditions']);
            return $case;
        }
        $case['conditions'] = $repairedCondition;
        // A combined output keeps the attribute, because an empty sale price leaves only the text of the merchant
        if ($rule['code'] === 'sale_price' && $case['output_type'] === 'attribute' && $case['output_attribute'] === 'special_price') {
            $case['output_attribute'] = '_sale_price';
        }
        return $case;
    };
    $cases = $rule['code'] === 'sale_price' && in_array($stored, $unchangedSalePriceCases, true)
        ? $salePriceCases
        : array_map($repairCase, $stored);
    if ($cases === $stored) {
        continue;
    }

    $data = [
        'cases' => Mage::helper('core')->jsonEncode($cases),
        'updated_at' => Mage::app()->getLocale()->formatDateForDb('now'),
    ];
    // The new text is wrong for a rule that keeps the output of the merchant
    if ($cases === $salePriceCases
        && $rule['description'] === 'Returns special_price if it exists and is less than regular price, otherwise empty'
    ) {
        $data['description'] = 'Returns the current price when it is lower than the regular price, otherwise empty';
    }
    $connection->update($dynamicRuleTable, $data, ['code = ?' => $rule['code']]);
}

$installer->endSetup();
