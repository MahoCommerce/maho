<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\ArgumentCoercer;

final class ArgumentCoercerTarget
{
    public function call(string $label, ?int $position = null, bool $flag = false, float $amount = 0.0, int|string $mixed = 0, string ...$rest): array
    {
        return func_get_args();
    }

    public function __call(string $name, array $arguments): array
    {
        return $arguments;
    }
}

it('converts layout strings to the scalar type of each parameter', function () {
    $callback = [new ArgumentCoercerTarget(), 'call'];

    expect(call_user_func_array($callback, ArgumentCoercer::coerce($callback, ['Home', '10', '0', '2.5', '7', 'a', 'b'])))
        ->toBe(['Home', 10, false, 2.5, '7', 'a', 'b']);
});

it('matches string keys to parameter names', function () {
    $callback = [new ArgumentCoercerTarget(), 'call'];

    expect(ArgumentCoercer::coerce($callback, ['label' => 5, 'flag' => '1']))->toBe(['label' => '5', 'flag' => true]);
});

it('keeps null, arrays and values that do not fit the parameter', function () {
    $callback = [new ArgumentCoercerTarget(), 'call'];

    expect(ArgumentCoercer::coerce($callback, ['Home', null, [1], 'abc']))->toBe(['Home', null, [1], 'abc']);
});

it('converts an object with __toString for a string parameter, as an empty layout node', function () {
    $callback = [new ArgumentCoercerTarget(), 'call'];
    $node = new SimpleXMLElement('<params/>');

    expect(ArgumentCoercer::coerce($callback, [$node]))->toBe(['']);
});

it('leaves the arguments of a magic method as they are', function () {
    expect(ArgumentCoercer::coerce([new ArgumentCoercerTarget(), 'setPosition'], ['10']))->toBe(['10']);
});
