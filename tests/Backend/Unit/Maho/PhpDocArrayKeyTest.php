<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

/**
 * phpDocumentor builds the PHP API reference and refuses an array key that is a template type or a class
 * constant. PHPStan accepts both, so only this test finds them before the nightly build. The reference does
 * not list private members, so their docblocks can use any key.
 *
 * Delete this test when the build uses a phpDocumentor release with phpdocumentor/type-resolver 2 or later,
 * which accepts any key. phpDocumentor 3.10.0 has version 1.12.0.
 */

const PHPDOC_ARRAY_KEYS = ['int', 'string', 'int|string', 'string|int', 'array-key', 'class-string'];

/**
 * @return list<string> the array keys in the docblocks of $code that phpDocumentor refuses, as "line: key"
 */
function refusedPhpDocArrayKeys(string $code): array
{
    $refused = [];
    $docblock = null;
    foreach (PhpToken::tokenize($code) as $token) {
        if ($token->is(T_DOC_COMMENT)) {
            $docblock = $token;
            continue;
        }
        if ($docblock === null || $token->is([T_WHITESPACE, T_FINAL, T_STATIC, T_READONLY])) {
            continue;
        }
        if (!$token->is(T_PRIVATE)) {
            preg_match_all('/\barray<([^,<>{}()]+),/', $docblock->text, $matches);
            foreach (array_diff($matches[1], PHPDOC_ARRAY_KEYS) as $key) {
                $refused[] = "$docblock->line: $key";
            }
        }
        $docblock = null;
    }
    return $refused;
}

it('uses only array keys that phpDocumentor accepts', function () {
    $root = dirname(__DIR__, 4);
    $offenders = [];
    foreach (['app/code/core', 'lib'] as $folder) {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator("$root/$folder", FilesystemIterator::SKIP_DOTS),
        );
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            foreach (refusedPhpDocArrayKeys((string) file_get_contents($file->getPathname())) as $key) {
                $offenders[] = substr($file->getPathname(), strlen($root) + 1) . ":$key";
            }
        }
    }

    expect($offenders)->toBe([], "Use int|string as the array key:\n" . implode("\n", $offenders));
});
