<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

use Maho\Data\Form\Element\Range;

uses(Tests\MahoBackendTestCase::class);

it('writes a range input with its limits and its value', function (): void {
    $element = new Range(['html_id' => 'size', 'name' => 'size', 'min' => 90, 'max' => 120, 'step' => 10, 'value' => 110]);
    $element->setForm(new Maho\Data\Form());

    expect($element->getElementHtml())
        ->toContain('type="range"')
        ->toContain('min="90"')
        ->toContain('max="120"')
        ->toContain('step="10"')
        ->toContain('value="110"');
});
