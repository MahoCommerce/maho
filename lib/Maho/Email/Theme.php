<?php

/**
 * The colors, fonts and sizes of an email, as values that email clients accept: hex colors, px lengths and font
 * stacks with single quotes.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho
 */

declare(strict_types=1);

namespace Maho\Email;

final readonly class Theme
{
    /** The CSS variables of a storefront theme that an email reads. */
    public const array VARIABLES = [
        '--color-base-100', '--color-base-200', '--color-base-300', '--color-base-content',
        '--color-primary', '--color-primary-content',
        '--color-secondary', '--color-secondary-content',
        '--color-accent', '--color-accent-content',
        '--color-neutral', '--color-neutral-content',
        '--footer-bg', '--footer-ink',
        '--font-body', '--font-display', '--font-title',
        '--title-weight', '--title-tracking',
        '--btn-case', '--btn-tracking',
        '--radius-field', '--radius-box',
    ];

    /** The values of the default storefront theme. */
    public const array DEFAULTS = [
        '--color-base-100' => '#ffffff',
        '--color-base-200' => '#f6f6f5',
        '--color-base-300' => '#e7e6e4',
        '--color-base-content' => '#1c2126',
        '--color-primary' => '#0b6d9f',
        '--color-primary-content' => '#f4faff',
        '--color-secondary' => '#12303f',
        '--color-secondary-content' => '#eef6fb',
        '--color-accent' => '#0d8078',
        '--color-accent-content' => '#effdfa',
        '--color-neutral' => '#23272c',
        '--color-neutral-content' => '#f4f4f5',
        '--font-body' => "-apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif",
        '--title-weight' => '700',
        '--radius-field' => '8px',
        '--radius-box' => '16px',
    ];

    /**
     * The file in the css folder of a skin theme that holds the variables of its compiled styles.css. The theme
     * build writes it.
     */
    public const string VARIABLES_FILE = 'email-theme.json';

    /** The width of the email, in px. */
    public const int WIDTH = 600;

    private const string FALLBACK_FONT = 'Arial';
    private const array GENERIC_FAMILIES = ['serif', 'sans-serif', 'monospace', 'cursive', 'fantasy'];
    /** Keywords that only browsers know. An email client skips the whole stack when it meets one. */
    private const array BROWSER_FAMILIES = ['ui-sans-serif', 'ui-serif', 'ui-monospace', 'ui-rounded', 'system-ui'];
    private const string INK_DARK = '#101418';
    private const string INK_LIGHT = '#ffffff';
    private const int ROOT_FONT_SIZE = 16;
    private const int MAX_DEPTH = 8;

    public function __construct(
        public string $pageBackground,
        public string $surface,
        public string $mutedSurface,
        public string $border,
        public string $text,
        public string $mutedText,
        public string $primary,
        public string $primaryContent,
        public string $secondary,
        public string $secondaryContent,
        public string $accent,
        public string $accentContent,
        public string $neutral,
        public string $neutralContent,
        public string $footerBackground,
        public string $footerText,
        public string $fontBody,
        public string $fontHeading,
        public string $fallbackFont,
        public int $headingWeight,
        public string $headingTracking,
        public string $buttonCase,
        public string $buttonTracking,
        public int $buttonRadius,
        public int $boxRadius,
    ) {}

    /**
     * Build a theme from the CSS variables of a storefront theme. A variable can name another one with var(). A value
     * that is missing or that an email cannot use takes the value of the default storefront theme.
     *
     * @param array<string, string> $variables the values by variable name, for example '--color-primary' => '#0b6d9f'
     */
    public static function fromVariables(array $variables): self
    {
        $given = $variables;
        $variables += self::DEFAULTS;
        $read = static fn(string $name): ?string => self::resolve($name, $variables, 0);
        $color = static fn(string $name): ?string => self::toHex($read($name));
        $defaultColor = static fn(string $name): string => (string) self::toHex(self::DEFAULTS[$name]);

        $surface = $color('--color-base-100') ?? $defaultColor('--color-base-100');
        $mutedSurface = $color('--color-base-200') ?? $defaultColor('--color-base-200');
        $text = $color('--color-base-content') ?? $defaultColor('--color-base-content');
        // A theme that sets a color but not its text color gets a text color that reads on it
        $pair = static function (string $name) use ($color, $defaultColor, $given): array {
            $background = $color($name);
            if ($background === null || !isset($given[$name])) {
                return [$defaultColor($name), $defaultColor($name . '-content')];
            }
            return [$background, isset($given[$name . '-content']) ? $color($name . '-content') ?? self::inkFor($background) : self::inkFor($background)];
        };
        [$primary, $primaryContent] = $pair('--color-primary');
        [$secondary, $secondaryContent] = $pair('--color-secondary');
        [$accent, $accentContent] = $pair('--color-accent');
        [$neutral, $neutralContent] = $pair('--color-neutral');

        $footerBackground = $color('--footer-bg') ?? $mutedSurface;
        $fontBody = self::toFontStack($read('--font-body')) ?? (string) self::toFontStack(self::DEFAULTS['--font-body']);
        $buttonCase = strtolower(trim((string) $read('--btn-case')));

        return new self(
            pageBackground: $mutedSurface,
            surface: $surface,
            mutedSurface: $mutedSurface,
            border: $color('--color-base-300') ?? $defaultColor('--color-base-300'),
            text: $text,
            mutedText: self::mix($text, $surface, 0.62),
            primary: $primary,
            primaryContent: $primaryContent,
            secondary: $secondary,
            secondaryContent: $secondaryContent,
            accent: $accent,
            accentContent: $accentContent,
            neutral: $neutral,
            neutralContent: $neutralContent,
            footerBackground: $footerBackground,
            footerText: $color('--footer-ink') ?? self::mix($text, $footerBackground, 0.7),
            fontBody: $fontBody,
            fontHeading: self::toFontStack($read('--font-title')) ?? self::toFontStack($read('--font-display')) ?? $fontBody,
            fallbackFont: self::fallbackFontOf($fontBody),
            headingWeight: self::toWeight($read('--title-weight')) ?? 700,
            headingTracking: self::toTracking($read('--title-tracking')) ?? 'normal',
            buttonCase: in_array($buttonCase, ['uppercase', 'lowercase', 'capitalize'], true) ? $buttonCase : 'none',
            buttonTracking: self::toTracking($read('--btn-tracking')) ?? 'normal',
            buttonRadius: self::toPixels($read('--radius-field')) ?? 8,
            boxRadius: self::toPixels($read('--radius-box')) ?? 16,
        );
    }

    /**
     * The background and the text color of a named background of the page builder: muted, primary, secondary,
     * accent or neutral. Null for an unknown name.
     *
     * @return array{0: string, 1: string}|null
     */
    public function background(string $name): ?array
    {
        return match ($name) {
            'muted' => [$this->mutedSurface, $this->text],
            'primary' => [$this->primary, $this->primaryContent],
            'secondary' => [$this->secondary, $this->secondaryContent],
            'accent' => [$this->accent, $this->accentContent],
            'neutral' => [$this->neutral, $this->neutralContent],
            default => null,
        };
    }

    /**
     * Mix $color into $base. A weight of 1 gives $color, a weight of 0 gives $base. Both colors are hex.
     */
    public static function mix(string $color, string $base, float $weight): string
    {
        $a = self::channels($color);
        $b = self::channels($base);
        $hex = '#';
        foreach ([0, 1, 2] as $i) {
            $hex .= sprintf('%02x', (int) round($a[$i] * $weight + $b[$i] * (1 - $weight)));
        }
        return $hex;
    }

    /**
     * Convert a CSS color to a lowercase six digit hex color. Read hex, rgb(), oklch() and a color-mix() of two such
     * colors, which the mix approximates in sRGB. Drop the alpha channel. Null for any other value.
     */
    public static function toHex(?string $value): ?string
    {
        $value = strtolower(trim((string) $value));
        $mixPattern = '/^color-mix\(\s*in\s+[a-z-]+\s*,\s*([^,]+?)(?:\s+([\d.]+)%)?\s*,\s*([^,]+?)(?:\s+([\d.]+)%)?\s*\)$/';
        if (preg_match($mixPattern, $value, $match, PREG_UNMATCHED_AS_NULL)) {
            $first = self::toHex($match[1]);
            $second = self::toHex($match[3]);
            if ($first === null || $second === null) {
                return null;
            }
            $secondWeight = match (true) {
                $match[2] !== null && $match[4] !== null && (float) $match[2] + (float) $match[4] > 0
                    => (float) $match[4] / ((float) $match[2] + (float) $match[4]),
                $match[4] !== null => (float) $match[4] / 100,
                $match[2] !== null => 1 - (float) $match[2] / 100,
                default => 0.5,
            };
            return self::mix($second, $first, max(0.0, min(1.0, $secondWeight)));
        }
        if (preg_match('/^#([0-9a-f]{3,4})$/', $value, $match)) {
            $digits = substr($match[1], 0, 3);
            return '#' . $digits[0] . $digits[0] . $digits[1] . $digits[1] . $digits[2] . $digits[2];
        }
        if (preg_match('/^#([0-9a-f]{6})([0-9a-f]{2})?$/', $value, $match)) {
            return '#' . $match[1];
        }
        if (preg_match('/^rgba?\(\s*([\d.]+%?)[\s,]+([\d.]+%?)[\s,]+([\d.]+%?)\s*(?:[,\/]\s*[\d.]+%?\s*)?\)$/', $value, $match)) {
            $channel = static fn(string $v): int => (int) round(str_ends_with($v, '%') ? (float) $v * 2.55 : (float) $v);
            return self::fromChannels([$channel($match[1]), $channel($match[2]), $channel($match[3])]);
        }
        if (preg_match('/^oklch\(\s*([\d.]+%?)\s+([\d.]+%?)\s+([\d.]+)(?:deg)?\s*(?:\/\s*[\d.]+%?\s*)?\)$/', $value, $match)) {
            $lightness = str_ends_with($match[1], '%') ? (float) $match[1] / 100 : (float) $match[1];
            $chroma = str_ends_with($match[2], '%') ? (float) $match[2] * 0.004 : (float) $match[2];
            return self::fromOklch($lightness, $chroma, (float) $match[3]);
        }
        return null;
    }

    /**
     * Convert a CSS length to whole px. Read px, rem and em, with 16px for one rem. Null for any other value.
     */
    public static function toPixels(?string $value): ?int
    {
        if (!preg_match('/^(-?\d*\.?\d+)(px|rem|em)?$/', trim((string) $value), $match)) {
            return null;
        }
        $number = (float) $match[1];
        $pixels = ($match[2] ?? '') === 'px' || ($match[2] ?? '') === '' ? $number : $number * self::ROOT_FONT_SIZE;
        return max(0, (int) round($pixels));
    }

    /**
     * Make a font stack safe for an inline style attribute: single quotes, no keywords that only browsers know, and
     * a generic family at the end. Null when no font remains.
     */
    public static function toFontStack(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || preg_match('/[;{}<>()\\\\]/', $value)) {
            return null;
        }
        $fonts = [];
        foreach (explode(',', $value) as $font) {
            $font = trim($font, " \t\n\"'");
            if ($font === '' || in_array(strtolower($font), self::BROWSER_FAMILIES, true)) {
                continue;
            }
            $isKeyword = in_array(strtolower($font), self::GENERIC_FAMILIES, true) || str_starts_with($font, '-');
            $fonts[] = $isKeyword || preg_match('/^[a-z0-9-]+$/i', $font) ? $font : "'" . str_replace("'", "\\'", $font) . "'";
        }
        if ($fonts === []) {
            return null;
        }
        $last = strtolower(end($fonts));
        if (!in_array($last, self::GENERIC_FAMILIES, true)) {
            $fonts[] = 'sans-serif';
        }
        return implode(', ', $fonts);
    }

    /**
     * The value of $name, with each var() resolved from $variables. A var() with no value takes its fallback.
     *
     * @param array<string, string> $variables
     */
    private static function resolve(string $name, array $variables, int $depth): ?string
    {
        $value = $variables[$name] ?? null;
        if ($value === null || $depth > self::MAX_DEPTH) {
            return null;
        }
        $value = trim($value);
        if (preg_match('/^var\(\s*(--[a-z0-9-]+)\s*(?:,\s*(.+))?\)$/i', $value, $match)) {
            $resolved = self::resolve($match[1], $variables, $depth + 1);
            if ($resolved === null && isset($match[2])) {
                return self::resolve('--fallback', ['--fallback' => $match[2]] + $variables, $depth + 1);
            }
            return $resolved;
        }
        return $value === '' ? null : $value;
    }

    private static function toWeight(?string $value): ?int
    {
        return match (true) {
            $value === 'bold' => 700,
            $value === 'normal' => 400,
            (bool) preg_match('/^\d{1,4}$/', (string) $value) && (int) $value >= 1 && (int) $value <= 1000 => (int) $value,
            default => null,
        };
    }

    private static function toTracking(?string $value): ?string
    {
        $value = trim((string) $value);
        return preg_match('/^(normal|-?\d*\.?\d+(em|px))$/', $value) ? $value : null;
    }

    /** The first font of $stack that every email client has, or Arial. */
    private static function fallbackFontOf(string $stack): string
    {
        $safe = ['arial', 'helvetica', 'georgia', 'times new roman', 'verdana', 'tahoma', 'trebuchet ms', 'courier new'];
        foreach (explode(',', $stack) as $font) {
            $font = trim($font, " '");
            if (in_array(strtolower($font), $safe, true)) {
                return str_contains($font, ' ') ? "'" . $font . "'" : $font;
            }
        }
        return self::FALLBACK_FONT;
    }

    /** The text color with the higher contrast on $background: a dark ink or white. */
    private static function inkFor(string $background): string
    {
        $contrast = static function (string $a, string $b): float {
            [$light, $dark] = [max(self::luminance($a), self::luminance($b)), min(self::luminance($a), self::luminance($b))];
            return ($light + 0.05) / ($dark + 0.05);
        };
        return $contrast($background, self::INK_LIGHT) > $contrast($background, self::INK_DARK) ? self::INK_LIGHT : self::INK_DARK;
    }

    /** The relative luminance of $color, from 0 for black to 1 for white (WCAG 2). */
    private static function luminance(string $color): float
    {
        [$r, $g, $b] = array_map(
            static fn(int $c): float => ($c /= 255) <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4,
            self::channels($color),
        );
        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function channels(string $hex): array
    {
        $hex = (string) self::toHex($hex);
        return [(int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2))];
    }

    /** @param array{0: int, 1: int, 2: int} $channels */
    private static function fromChannels(array $channels): string
    {
        return '#' . implode('', array_map(static fn(int $c): string => sprintf('%02x', max(0, min(255, $c))), $channels));
    }

    private static function fromOklch(float $lightness, float $chroma, float $hue): string
    {
        $a = $chroma * cos(deg2rad($hue));
        $b = $chroma * sin(deg2rad($hue));
        $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;
        $linear = [
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
        ];
        $gamma = static function (float $c): int {
            $encoded = $c <= 0.0031308 ? 12.92 * $c : 1.055 * $c ** (1 / 2.4) - 0.055;
            return (int) round(255 * max(0.0, min(1.0, $encoded)));
        };
        return self::fromChannels([$gamma($linear[0]), $gamma($linear[1]), $gamma($linear[2])]);
    }
}
