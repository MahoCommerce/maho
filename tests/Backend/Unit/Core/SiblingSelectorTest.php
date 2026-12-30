<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

const SIBLING_SELECTOR_SKIN_DIR = __DIR__ . '/../../../../public/skin';

/**
 * ".a ~ *" and ".a + *::before" name no element after the combinator. When a script moves an element, the browser
 * then computes the styles of all the elements that follow it, even on a page with no ".a" (issue #2371).
 * "> * + *" names no element before the combinator either, and it has no such cost.
 *
 * @return list<string>
 */
function slowSiblingSelectors(string $css): array
{
    $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);
    preg_match_all('/[^{};]+(?=\{)/', $css, $selectors);
    return array_values(array_map(trim(...), preg_grep(
        '/[\w\])]\s*[~+]\s*(\*|::|:(before|after|not)\b)/',
        $selectors[0],
    ) ?: []));
}

it('names the element after each sibling combinator in the compiled stylesheets', function (string $skin): void {
    $files = glob(SIBLING_SELECTOR_SKIN_DIR . "/{$skin}/css/*.css") ?: [];
    expect($files)->not->toBeEmpty();

    $slow = [];
    foreach ($files as $file) {
        foreach (slowSiblingSelectors((string) file_get_contents($file)) as $selector) {
            $slow[] = basename($file) . ': ' . $selector;
        }
    }
    expect($slow)->toBe([]);
})->with(['frontend/base/default', 'adminhtml/default/default']);
