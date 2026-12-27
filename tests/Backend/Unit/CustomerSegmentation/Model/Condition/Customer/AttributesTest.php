<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('Customer Attributes Condition', function (): void {
    beforeEach(function (): void {
        $this->condition = Mage::getModel('customersegmentation/segment_condition_customer_attributes');
    });

    test('can get attribute options', function (): void {
        $options = $this->condition->getAttributeOption();

        expect($options)->toBeArray();
        expect(count($options))->toBeGreaterThan(0);

        // Should include basic customer attributes
        expect($options)->toHaveKey('email');
        expect($options)->toHaveKey('firstname');
        expect($options)->toHaveKey('lastname');
    });

    test('can handle different operators', function (): void {
        $this->condition->setAttribute('entity_id');
        $this->condition->setValue('100');

        // Test equals
        $this->condition->setOperator('==');
        expect($this->condition->validate(new \Maho\DataObject(['entity_id' => '100'])))->toBeTrue();
        expect($this->condition->validate(new \Maho\DataObject(['entity_id' => '101'])))->toBeFalse();

        // Test not equals
        $this->condition->setOperator('!=');
        expect($this->condition->validate(new \Maho\DataObject(['entity_id' => '100'])))->toBeFalse();
        expect($this->condition->validate(new \Maho\DataObject(['entity_id' => '101'])))->toBeTrue();
    });

    test('offers the options of the gender attribute', function (): void {
        $this->condition->setAttribute('gender');

        $labels = array_column($this->condition->getValueSelectOptions(), 'label');

        expect($labels)->toContain('Male', 'Female');
    });
});
