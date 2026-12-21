<?php

/**
 * Reads the CSS variables that a stylesheet sets on the root element.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho
 */

declare(strict_types=1);

namespace Maho\Email;

final class CssVariables
{
    /** The selectors of the root element. A selector with a condition, such as the one of the dark scheme, is not one. */
    private const array ROOT_SELECTORS = [':root', ':where(:root)', 'html'];

    private const string TOKEN_PATTERN = '~/\*.*?\*/|"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|[{};]|[^{};"\'/]+|/~s';

    private const int MAX_REFERENCE_DEPTH = 8;

    /**
     * The variables that $css sets on the root element with no condition. These are the light values of a theme.
     * A rule inside @media, @supports or @container has a condition, so its variables are left out. A rule inside
     * @layer has none. The last declaration of a variable wins.
     *
     * @return array<string, string> the values by variable name, for example '--color-primary' => '#0b6d9f'
     */
    public static function ofRoot(string $css): array
    {
        preg_match_all(self::TOKEN_PATTERN, $css, $matches);

        $variables = [];
        // One entry for each open block: true when its declarations are the declarations of the root element,
        // false when the block only holds rules, null when the parser skips it
        $blocks = [false];
        $text = '';
        foreach ($matches[0] as $token) {
            if (str_starts_with($token, '/*')) {
                continue;
            }
            if ($token !== '{' && $token !== '}' && $token !== ';') {
                $text .= $token;
                continue;
            }
            $current = array_last($blocks);
            if ($token === '{') {
                $blocks[] = self::blockOf(trim($text), $current);
            } else {
                if ($current === true && preg_match('/^\s*(--[\w-]+)\s*:\s*(.+?)\s*$/s', $text, $declaration)) {
                    $variables[$declaration[1]] = $declaration[2];
                }
                if ($token === '}' && count($blocks) > 1) {
                    array_pop($blocks);
                }
            }
            $text = '';
        }
        return $variables;
    }

    /**
     * The variables of $wanted in $variables, and each variable that one of them refers to with var().
     *
     * @param array<string, string> $variables
     * @param list<string> $wanted
     * @return array<string, string>
     */
    public static function withReferences(array $variables, array $wanted): array
    {
        $values = [];
        for ($depth = 0; $wanted !== [] && $depth < self::MAX_REFERENCE_DEPTH; $depth++) {
            $found = array_intersect_key($variables, array_flip($wanted));
            $values += $found;
            preg_match_all('/var\(\s*(--[\w-]+)/', implode(' ', $found), $references);
            $wanted = array_values(array_diff(array_unique($references[1]), array_keys($values)));
        }
        return $values;
    }

    /**
     * The kind of the block that $prelude opens inside a block of the kind $parent.
     */
    private static function blockOf(string $prelude, ?bool $parent): ?bool
    {
        if ($parent !== false) {
            return null;
        }
        if (str_starts_with($prelude, '@')) {
            return preg_match('/^@layer\b/i', $prelude) ? false : null;
        }
        foreach (self::selectorsOf($prelude) as $selector) {
            if (in_array($selector, self::ROOT_SELECTORS, true)) {
                return true;
            }
        }
        return null;
    }

    /**
     * @return list<string> the selectors of a selector list, without spaces
     */
    private static function selectorsOf(string $list): array
    {
        $selectors = [];
        $selector = '';
        $depth = 0;
        foreach (str_split((string) preg_replace('/\s+/', '', $list)) as $char) {
            $depth += match ($char) {
                '(', '[' => 1,
                ')', ']' => -1,
                default => 0,
            };
            if ($char === ',' && $depth === 0) {
                $selectors[] = $selector;
                $selector = '';
                continue;
            }
            $selector .= $char;
        }
        $selectors[] = $selector;
        return $selectors;
    }
}
