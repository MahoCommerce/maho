<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe(\Maho\Filter\Template::class, function (): void {
    beforeEach(function (): void {
        $this->filter = new \Maho\Filter\Template();
        $this->filter->setVariables(['name' => 'Ada', 'empty' => '']);
    });

    test('an if block renders its body when the variable has a value', function (): void {
        expect($this->filter->filter('{{if name}}Hi {{var name}}{{else}}Hi guest{{/if}}'))->toBe('Hi Ada');
    });

    test('an if block renders its else body when the variable is empty', function (): void {
        expect($this->filter->filter('{{if empty}}Hi {{var name}}{{else}}Hi guest{{/if}}'))->toBe('Hi guest');
    });

    test('a depend block renders only when the variable has a value', function (): void {
        expect($this->filter->filter('[{{depend name}}{{var name}}{{/depend}}][{{depend empty}}x{{/depend}}]'))->toBe('[Ada][]');
    });

    test('each occurrence of a repeated directive renders', function (): void {
        expect($this->filter->filter('{{var name}} and {{var name}}'))->toBe('Ada and Ada');
    });

    test('an unknown directive stays as literal text', function (): void {
        expect($this->filter->filter('a {{unknown x}} b'))->toBe('a {{unknown x}} b');
    });

    test('a null value renders as an empty string', function (): void {
        expect($this->filter->filter(null))->toBe('');
    });

    $conditionValues = [
        'null' => [null, false],
        'false' => [false, false],
        'empty string' => ['', false],
        'int zero' => [0, false],
        'string zero' => ['0', false],
        'float zero' => [0.0, false],
        'empty array' => [[], false],
        'true' => [true, true],
        'int one' => [1, true],
        'string one' => ['1', true],
        'decimal string zero' => ['0.0000', true],
        'space' => [' ', true],
        'text' => ['abc', true],
        'array with a value' => [[0], true],
        'object' => [new \Maho\DataObject(), true],
    ];

    // Quote::getIsVirtual() returns the int 0, and a value from the database is the string "0"
    test('a depend block treats 0 and "0" as false', function (mixed $value, bool $isTrue): void {
        $this->filter->setVariables(['order' => new \Maho\DataObject(['is_virtual' => $value])]);

        expect($this->filter->filter('{{depend order.getIsVirtual()}}yes{{/depend}}'))->toBe($isTrue ? 'yes' : '');
    })->with($conditionValues);

    test('an if block treats 0 and "0" as false', function (mixed $value, bool $isTrue): void {
        $this->filter->setVariables(['order' => new \Maho\DataObject(['is_virtual' => $value])]);

        expect($this->filter->filter('{{if order.getIsVirtual()}}yes{{else}}no{{/if}}'))->toBe($isTrue ? 'yes' : 'no')
            ->and($this->filter->filter('{{if order.getIsVirtual()}}yes{{/if}}'))->toBe($isTrue ? 'yes' : '');
    })->with($conditionValues);
});
