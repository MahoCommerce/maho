<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

const CONTRAST_SKIN_DIR = __DIR__ . '/../../../../public/skin/frontend/base';
const CONTRAST_TEXT_OPACITY = 70;
const CONTRAST_ICON_OPACITY = 60;

/** Rules below the text opacity: an icon needs 3:1 (WCAG 1.4.11), and a separator is decoration. */
const CONTRAST_ICON_RULES = [
    '.link-wishlist',
    'svg',
    'a, button',
    'a',
];
const CONTRAST_SEPARATOR_RULES = [
    '.path-item::after',
    '.price-separator',
    '.separator',
];

/** @return array<string, array<string, string>> The palettes of every theme, light and dark */
function contrastPalettes(): array
{
    $palettes = [];
    $files = [CONTRAST_SKIN_DIR . '/default/src/_theme.css', ...(glob(CONTRAST_SKIN_DIR . '/*/css/theme.css') ?: [])];
    foreach ($files as $file) {
        preg_match_all('/--color-(base-100|base-200|base-content):\s*(#[0-9a-f]{6})\s*;/i', (string) file_get_contents($file), $matches, PREG_SET_ORDER);
        foreach (array_chunk($matches, 3) as $index => $palette) {
            $palettes[basename(dirname($file, 2)) . ($index === 0 ? ' light' : ' dark')] = array_column($palette, 2, 1);
        }
    }
    return $palettes;
}

/** @param list<float> $rgb */
function contrastLuminance(array $rgb): float
{
    $linear = array_map(fn(float $c): float => $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $rgb);
    return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
}

function contrastRatio(string $ink, string $surface, int $opacity): float
{
    $rgb = fn(string $hex): array => array_map(fn(string $c): float => hexdec($c) / 255, str_split(ltrim($hex, '#'), 2));
    $surface = $rgb($surface);
    $mixed = array_map(fn(float $i, float $s): float => ($i * $opacity + $s * (100 - $opacity)) / 100, $rgb($ink), $surface);
    $luminances = [contrastLuminance($mixed), contrastLuminance($surface)];
    return (max($luminances) + 0.05) / (min($luminances) + 0.05);
}

it('keeps muted text and icons readable in the palette of every theme', function () {
    $palettes = contrastPalettes();
    expect($palettes)->toHaveKeys(['default light', 'default dark', 'beauty light', 'kids light']);

    foreach ($palettes as $theme => $palette) {
        foreach (['base-100', 'base-200'] as $surface) {
            expect(contrastRatio($palette['base-content'], $palette[$surface], CONTRAST_TEXT_OPACITY))
                ->toBeGreaterThanOrEqual(4.5, "Text on $surface in $theme")
                ->and(contrastRatio($palette['base-content'], $palette[$surface], CONTRAST_ICON_OPACITY))
                ->toBeGreaterThanOrEqual(3.0, "Icon on $surface in $theme");
        }
    }
});

it('gives no text of the storefront less than the readable opacity', function () {
    $tooLight = [];
    foreach (glob(CONTRAST_SKIN_DIR . '/default/src/*.css') ?: [] as $file) {
        $selector = '';
        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $number => $line) {
            if (preg_match('/^\s*([^@\s][^{]*?)\s*\{/', $line, $match)) {
                $selector = $match[1];
            }
            if (!preg_match('/(?<![\w:-])text-base-content\/(\d+)/', $line, $match)) {
                continue;
            }
            $minimum = match (true) {
                in_array($selector, CONTRAST_SEPARATOR_RULES, true) => 0,
                in_array($selector, CONTRAST_ICON_RULES, true) => CONTRAST_ICON_OPACITY,
                default => CONTRAST_TEXT_OPACITY,
            };
            if ((int) $match[1] < $minimum) {
                $tooLight[] = basename($file) . ':' . ($number + 1) . " $selector at $match[1]%, minimum $minimum%";
            }
        }
    }
    expect($tooLight)->toBe([]);
});
