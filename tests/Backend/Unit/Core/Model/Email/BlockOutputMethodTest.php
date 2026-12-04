<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The output parameter of {{block}} called any method of the block that takes no argument.
 */
it('calls only the output methods that a template expression can call', function (string $output, string $expected): void {
    $permission = $this->createPartialMock(Mage_Admin_Model_Block::class, ['isTypeAllowed']);
    $permission->method('isTypeAllowed')->willReturn(true);
    $filter = Mage::getModel('core/email_template_filter');
    new ReflectionProperty($filter, '_permissionBlock')->setValue($filter, $permission);

    expect($filter->filter('{{block type="core/text" text="hello" output="' . $output . '"}}'))->toBe($expected);
})->with([
    'a getter' => ['getText', 'hello'],
    'the default' => ['toHtml', 'hello'],
    'a method that is not a getter' => ['toJson', 'hello'],
    'a method that changes the block' => ['unsetData', 'hello'],
]);
