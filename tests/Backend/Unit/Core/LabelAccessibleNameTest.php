<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\MahoBackendTestCase;

/**
 * An aria-label on a <label> replaces its visible text in the accessible name of the field, so a
 * screen reader does not read the visible text. A required field takes aria-required="true" on its input.
 */

uses(MahoBackendTestCase::class);

/**
 * Get the lines of the <label> tags in $template that have an aria-label or an aria-labelledby.
 *
 * @return list<int>
 */
function labelsWithAriaName(string $template): array
{
    $html = (string) preg_replace_callback(
        '/<\?(?:php|=).*?(?:\?>|\z)/s',
        fn(array $match): string => str_repeat("\n", substr_count($match[0], "\n")),
        $template,
    );
    preg_match_all('/<label\b[^>]*\saria-label(?:ledby)?\s*=/i', $html, $matches, PREG_OFFSET_CAPTURE);

    return array_map(
        fn(array $match): int => substr_count($html, "\n", 0, $match[1]) + 1,
        $matches[0],
    );
}

it('keeps the visible text of each label as the name of its field', function (): void {
    $base = Mage::getBaseDir();
    $offenders = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$base/app/design", FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        if ($file->getExtension() !== 'phtml') {
            continue;
        }
        foreach (labelsWithAriaName((string) file_get_contents($file->getPathname())) as $line) {
            $offenders[] = substr($file->getPathname(), strlen($base) + 1) . ":$line";
        }
    }

    expect($offenders)->toBe([], "Remove the aria-label from these labels:\n" . implode("\n", $offenders));
});

it('finds an aria-label on a label, and not on another element', function (): void {
    $template = <<<'PHTML'
        <?php
        $a = 1;
        ?>
        <label for="a" aria-label="<?= $this->__('Required') ?>">A</label>
        <label for="b" class="<?= $this->getClass() ?>"
            aria-labelledby="c">B</label>
        <label for="d" class="required">D</label><input id="d" aria-label="D">
        PHTML;

    expect(labelsWithAriaName($template))->toBe([4, 5]);
});
