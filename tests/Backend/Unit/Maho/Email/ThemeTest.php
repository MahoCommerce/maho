<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\Email\Theme;

describe(Theme::class, function (): void {
    test('a color converts to a six digit hex color', function (string $value, ?string $hex): void {
        expect(Theme::toHex($value))->toBe($hex);
    })->with([
        'short hex' => ['#FA0', '#ffaa00'],
        'hex with alpha' => ['#0b6d9f80', '#0b6d9f'],
        'rgb' => ['rgb(11, 109, 159)', '#0b6d9f'],
        'rgb with alpha' => ['rgb(11 109 159 / 50%)', '#0b6d9f'],
        'oklch of Tailwind blue-600' => ['oklch(54.6% 0.245 262.881)', '#155dfc'],
        'oklch of white' => ['oklch(1 0 0)', '#ffffff'],
        'a color-mix of the admin tokens' => ['color-mix(in oklab, #ffffff, #000000 4%)', '#f5f5f5'],
        'a color-mix with the first weight' => ['color-mix(in srgb, #000000 25%, #ffffff)', '#bfbfbf'],
        'a color-mix of a variable' => ['color-mix(in oklab, var(--a), #000000 4%)', null],
        'a color name' => ['red', null],
        'a variable' => ['var(--color-primary)', null],
    ]);

    test('a length converts to whole px', function (string $value, ?int $pixels): void {
        expect(Theme::toPixels($value))->toBe($pixels);
    })->with([
        'px' => ['6px', 6],
        'rem' => ['.5rem', 8],
        'em' => ['1em', 16],
        'zero' => ['0', 0],
        'a percent' => ['50%', null],
        'a calc' => ['calc(1rem + 2px)', null],
    ]);

    test('a font stack gets single quotes, loses the keywords of browsers, and ends with a generic family', function (): void {
        expect(Theme::toFontStack('"Instrument Sans", ui-sans-serif, system-ui, -apple-system, Arial'))
            ->toBe("'Instrument Sans', -apple-system, Arial, sans-serif");
    });

    test('a font stack that could close a style attribute is refused', function (): void {
        expect(Theme::toFontStack('Arial; background:url(x)'))->toBeNull()
            ->and(Theme::toFontStack('Arial</style>'))->toBeNull();
    });

    test('a theme with no variables has the colors of the default theme', function (): void {
        $theme = Theme::fromVariables([]);

        expect($theme->primary)->toBe('#0b6d9f')
            ->and($theme->primaryContent)->toBe('#f4faff')
            ->and($theme->surface)->toBe('#ffffff')
            ->and($theme->pageBackground)->toBe('#f6f6f5')
            ->and($theme->buttonRadius)->toBe(8)
            ->and($theme->fallbackFont)->toBe('Arial');
    });

    test('a variable that names another variable takes its value', function (): void {
        $theme = Theme::fromVariables([
            '--color-neutral' => '#202020',
            '--footer-bg' => 'var(--color-neutral)',
            '--footer-ink' => 'var(--missing, #fafafa)',
        ]);

        expect($theme->footerBackground)->toBe('#202020')
            ->and($theme->footerText)->toBe('#fafafa');
    });

    test('a theme color without its text color gets a text color that reads on it', function (): void {
        expect(Theme::fromVariables(['--color-primary' => '#ffe066'])->primaryContent)->toBe('#101418')
            ->and(Theme::fromVariables(['--color-primary' => '#1a1a2e'])->primaryContent)->toBe('#ffffff');
    });

    test('a value that an email cannot use falls back to the default theme', function (): void {
        $theme = Theme::fromVariables([
            '--color-primary' => 'color-mix(in oklab, red 50%, blue)',
            '--radius-field' => 'calc(var(--size) * 2)',
            '--title-weight' => 'heavy',
        ]);

        expect($theme->primary)->toBe('#0b6d9f')
            ->and($theme->buttonRadius)->toBe(8)
            ->and($theme->headingWeight)->toBe(700);
    });

    test('the button style follows the theme', function (): void {
        $theme = Theme::fromVariables(['--btn-case' => 'uppercase', '--btn-tracking' => '0.08em', '--radius-field' => '0']);

        expect($theme->buttonCase)->toBe('uppercase')
            ->and($theme->buttonTracking)->toBe('0.08em')
            ->and($theme->buttonRadius)->toBe(0);
    });

    test('a named background of the page builder has a fill and a text color', function (): void {
        $theme = Theme::fromVariables([]);

        expect($theme->background('primary'))->toBe([$theme->primary, $theme->primaryContent])
            ->and($theme->background('muted'))->toBe([$theme->mutedSurface, $theme->text])
            ->and($theme->background('none'))->toBeNull();
    });

    test('a mix of two colors lies between them', function (): void {
        expect(Theme::mix('#000000', '#ffffff', 0.5))->toBe('#808080')
            ->and(Theme::mix('#123456', '#ffffff', 1.0))->toBe('#123456');
    });

    test('a button letter case in capitals matches as in the storefront', function (): void {
        expect(Theme::fromVariables(['--btn-case' => 'Uppercase'])->buttonCase)->toBe('uppercase')
            ->and(Theme::fromVariables(['--btn-case' => 'uppercase'])->buttonCase)->toBe('uppercase');
    });

    test('a mix with two weights uses their ratio', function (): void {
        expect(Theme::toHex('color-mix(in srgb, #000000 80%, #ffffff 40%)'))->toBe('#555555')
            ->and(Theme::toHex('color-mix(in srgb, #000000 25%, #ffffff)'))->toBe('#bfbfbf');
    });

    test('a font name with an apostrophe stays a valid CSS string', function (): void {
        expect(Theme::toFontStack('"O\'Brien Sans", Arial, sans-serif'))->toBe("'O\\'Brien Sans', Arial, sans-serif");
    });

    test('a numeric heading weight that the store accepts stays as it is', function (): void {
        expect(Theme::fromVariables(['--title-weight' => '450'])->headingWeight)->toBe(450)
            ->and(Theme::fromVariables(['--title-weight' => '1001'])->headingWeight)->toBe(700);
    });

    test('a theme color gets the text color with the higher contrast', function (): void {
        expect(Theme::fromVariables(['--color-primary' => '#767676'])->primaryContent)->toBe('#ffffff')
            ->and(Theme::fromVariables(['--color-primary' => '#f0f0f0'])->primaryContent)->toBe('#101418');
    });
});
