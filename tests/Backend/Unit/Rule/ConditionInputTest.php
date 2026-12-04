<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Every rule module (price rules, payment restrictions, dynamic categories, customer segments, link rules) loads its
 * conditions with loadPost(). A condition type could name any model, a posted *_serialized value replaced the tree,
 * and the condition editor printed the stored value raw in an HTML attribute.
 */
it('escapes the value of a condition that the editor shows as text', function (): void {
    $form = new \Maho\Data\Form();
    $element = $form->addField('cond_value', 'text', [
        'name' => 'rule[conditions][1--1][value]',
        'value' => '"><img src=x onerror=alert(1)>',
    ]);
    $element->setShowAsText(true);

    $html = new Mage_Rule_Block_Editable()->render($element);

    expect($html)->not->toContain('"><img')
        ->and($html)->toContain('&quot;&gt;&lt;img');
});

it('builds a condition only from a rule condition model', function (): void {
    $combine = Mage::getModel('salesrule/rule_condition_combine')->setPrefix('conditions');

    $combine->loadArray(['conditions' => [
        ['type' => 'core/store', 'attribute' => 'code'],
        ['type' => 'salesrule/rule_condition_address', 'attribute' => 'base_subtotal', 'operator' => '>=', 'value' => '10'],
    ]]);

    expect($combine->getConditions())->toHaveCount(1)
        ->and($combine->getConditions()[0])->toBeInstanceOf(Mage_SalesRule_Model_Rule_Condition_Address::class);
});

it('ignores a posted stored tree', function (): void {
    $rule = Mage::getModel('catalogrule/rule');

    $rule->loadPost([
        'name' => 'Summer',
        'conditions_serialized' => '{"type":"catalogrule\/rule_condition_combine","conditions":[{"type":"core\/store"}]}',
        'actions_serialized' => '{"type":"catalogrule\/rule_action_collection"}',
    ]);

    expect($rule->getData('name'))->toBe('Summer')
        ->and($rule->hasData('conditions_serialized'))->toBeFalse()
        ->and($rule->hasData('actions_serialized'))->toBeFalse();
});
