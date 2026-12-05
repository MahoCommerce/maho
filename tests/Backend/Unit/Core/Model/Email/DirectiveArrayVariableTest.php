<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * A directive parameter can name a template variable that holds an array. The directive converts the value to a
 * string, as {{var}} does, and does not stop the render with a TypeError.
 */
it('renders an htmlescape directive whose variable holds an array', function (): void {
    $filter = Mage::getModel('core/email_template_filter');
    $filter->setVariables(['list' => ['<b>', 'c']]);

    expect($filter->filter('{{htmlescape var=$list}}'))->toBeString();
});

it('renders a protocol directive whose URL variables hold an array', function (): void {
    $filter = Mage::getModel('core/email_template_filter');
    $filter->setVariables(['list' => ['a', 'b']]);

    expect($filter->filter('{{protocol http=$list https=$list}}'))->toBeString();
});
