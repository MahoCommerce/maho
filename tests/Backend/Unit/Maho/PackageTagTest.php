<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\MahoBackendTestCase;

/**
 * Tripwire for the @package tag. phpDocumentor reads all text after the tag, up to the next tag, as the
 * name of the package. A description that follows @package becomes a package of its own in the API
 * reference, such as "AdminhtmlAnentryoftheadminmenuwiththesekeys".
 */

uses(MahoBackendTestCase::class);

/**
 * Get the lines of the @package tags in $code whose value is not one name.
 *
 * @return list<int>
 */
function invalidPackageTags(string $code): array
{
    $invalid = [];

    foreach (token_get_all($code) as $token) {
        if (!is_array($token) || $token[0] !== T_DOC_COMMENT) {
            continue;
        }
        $lines = explode("\n", $token[1]);
        foreach ($lines as $index => $line) {
            if (!preg_match('#^\s*(?:/\*\*|\*)?\s*@package\b(.*?)(?:\*/)?\s*$#', $line, $match)) {
                continue;
            }
            $value = trim($match[1]);
            foreach (array_slice($lines, $index + 1) as $next) {
                $next = trim(preg_replace('#^\s*\*/?|\*/\s*$#', '', $next));
                if (str_starts_with($next, '@')) {
                    break;
                }
                $value .= $next === '' ? '' : " $next";
            }
            if (!preg_match('/^\w+$/', $value)) {
                $invalid[] = $token[2] + $index;
            }
        }
    }

    return $invalid;
}

it('gives one name and no other text to each @package tag', function (): void {
    $base = Mage::getBaseDir();
    $offenders = [];

    foreach (['app/code/core', 'lib'] as $dir) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$base/$dir", FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            foreach (invalidPackageTags((string) file_get_contents($file->getPathname())) as $line) {
                $offenders[] = substr($file->getPathname(), strlen($base) + 1) . ":$line";
            }
        }
    }

    expect($offenders)->toBe([], "Put the @package tag last in the docblock, or put the text after it above the tag:\n" . implode("\n", $offenders));
});

it('finds text after a @package tag, also after a blank line, and not a tag after it', function (): void {
    $code = <<<'PHP'
        <?php
        /**
         * @package Mage_Good
         */
        class A {}
        /**
         * @package Mage_Good
         * @phpstan-type Row array{id: int}
         */
        class B {}
        /**
         * @package Mage_Bad
         * A row of the table, with these keys.
         */
        class C {}
        /**
         * @package Mage_Bad
         *
         * A row of the table, with these keys.
         * @phpstan-type Row array{id: int}
         */
        class D {}
        /** @package Mage_Bad extra */
        class E {}
        $template = '/** @package {{PACKAGE}} */';
        PHP;

    expect(invalidPackageTags($code))->toBe([12, 17, 23]);
});
