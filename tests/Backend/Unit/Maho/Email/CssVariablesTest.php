<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\Email\CssVariables;

describe(CssVariables::class, function (): void {
    test('reads a root rule of a compiled stylesheet, with other selectors and inside a layer', function (): void {
        $css = '@layer base{:where(:root),[data-theme=maho]{color-scheme:light;--color-primary:#0b6d9f}}'
            . '@layer theme{:root,:host{--radius-box:1rem}}';

        expect(CssVariables::ofRoot($css))->toBe(['--color-primary' => '#0b6d9f', '--radius-box' => '1rem']);
    });

    test('leaves out the dark values, wherever they stand in the file', function (): void {
        $css = '@media (prefers-color-scheme:dark){:root{--color-primary:#4cb2e2}}'
            . ':root:where(:not([data-color-scheme=light])){--color-primary:#111111}'
            . '[data-theme=dark]{--color-primary:#222222}'
            . ':root{--color-primary:#0b6d9f}';

        expect(CssVariables::ofRoot($css))->toBe(['--color-primary' => '#0b6d9f']);
    });

    test('leaves out a value with a condition, and a variable of any other element', function (): void {
        $css = ':root{--color-primary:#0b6d9f}'
            . '@supports (color:color-mix(in lab,red,red)){:root{--color-primary:oklch(50% .1 240)}}'
            . '@media (min-width:40rem){:root{--radius-box:2rem}}'
            . '.footer{--footer-bg:#000000}';

        expect(CssVariables::ofRoot($css))->toBe(['--color-primary' => '#0b6d9f']);
    });

    test('skips a declaration in a comment, and keeps a brace or a semicolon in a string', function (): void {
        $css = ":root {\n  /* --color-primary: #333333; */\n  --color-primary: #284570;\n  --quote: \"a;b}c\";\n}";

        expect(CssVariables::ofRoot($css))->toBe(['--color-primary' => '#284570', '--quote' => '"a;b}c"']);
    });

    test('gives the wanted variables and the variables that they refer to', function (): void {
        $variables = ['--color-primary' => 'var(--brand)', '--brand' => 'var(--brand-base, #000)', '--brand-base' => '#284570', '--other' => '1px'];

        expect(CssVariables::withReferences($variables, ['--color-primary', '--missing']))
            ->toBe(['--color-primary' => 'var(--brand)', '--brand' => 'var(--brand-base, #000)', '--brand-base' => '#284570']);
    });
});
