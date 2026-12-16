<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tax
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('rounds each amount of a group so that the group adds up to its rounded sum', function (array $amounts, array $rounded): void {
    expect(Mage::helper('tax')->roundTaxGroups(['group' => $amounts], 2))->toBe(['group' => $rounded]);
})->with([
    'positive amounts' => [[0.333, 0.333, 0.334], [0.33, 0.33, 0.34]],
    'negative amounts' => [[-0.333, -0.333], [-0.34, -0.33]],
    'amounts whose sum is zero' => [['a' => 1.0, 'b' => -1.0], ['a' => 1.0, 'b' => -1.0]],
    'amounts whose sum is near zero' => [['a' => 1.0, 'b' => -0.994], ['a' => 1.0, 'b' => -0.99]],
    'a zero amount' => [['a' => 0.0, 'b' => 0.25, 'c' => -0.25], ['a' => 0.0, 'b' => 0.25, 'c' => -0.25]],
    'a sum that misses a half cent by float noise' => [['a' => 0.95, 'b' => 1.045], ['a' => 0.95, 'b' => 1.05]],
]);

it('rounds each amount so that the amounts add up to the total that the caller gives', function (array $amounts, float $total, array $rounded): void {
    expect(Mage::helper('tax')->roundTaxAmounts($amounts, 2, $total))->toBe($rounded);
})->with([
    'positive amounts scaled to a share' => [['a' => 2.0, 'b' => 1.0], 1.5, ['a' => 1.0, 'b' => 0.5]],
    'amounts whose sum is zero' => [['a' => 1.0, 'b' => -1.0], 0.0, ['a' => 1.0, 'b' => -1.0]],
    'amounts whose sum is near zero' => [['a' => 1.0, 'b' => -0.994], 0.01, ['a' => 1.0, 'b' => -0.99]],
    'a total a cent above the sum' => [['a' => 1.0, 'b' => -0.004], 1.01, ['a' => 1.01, 'b' => 0.0]],
    'a total a cent below the sum' => [['a' => 1.0, 'b' => -0.004], 0.99, ['a' => 1.0, 'b' => -0.01]],
]);
