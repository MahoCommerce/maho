<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Read $source as one JavaScript string literal, as a browser does outside strict mode.
 * Return null when $source is not exactly one complete literal, or when it holds a raw line terminator.
 */
function jsQuoteEscapeParseLiteral(string $source, string $quote): ?string
{
    $isUnicodeTerminator = static fn(int $offset): bool => in_array(substr($source, $offset, 3), ["\u{2028}", "\u{2029}"], true);
    $end = strlen($source) - 1;
    if ($end < 1 || $source[0] !== $quote) {
        return null;
    }

    $value = '';
    $i = 1;
    while ($i <= $end) {
        $char = $source[$i];
        if ($char === $quote) {
            return $i === $end ? $value : null;
        }
        if ($char === "\n" || $char === "\r" || $isUnicodeTerminator($i)) {
            return null;
        }
        if ($char !== '\\') {
            $value .= $char;
            $i++;
            continue;
        }
        if ($i === $end) {
            return null;
        }

        $char = $source[++$i];
        $i++;
        $simple = ['b' => "\x08", 'f' => "\f", 'n' => "\n", 'r' => "\r", 't' => "\t", 'v' => "\v"];
        if (isset($simple[$char])) {
            $value .= $simple[$char];
        } elseif ($char === "\r") {
            if (($source[$i] ?? '') === "\n") {
                $i++;
            }
        } elseif ($char === "\n") {
            continue;
        } elseif ($isUnicodeTerminator($i - 1)) {
            $i += 2;
        } elseif ($char === 'x') {
            if (preg_match('/\G[0-9a-fA-F]{2}/', $source, $match, 0, $i) !== 1) {
                return null;
            }
            $value .= mb_chr((int) hexdec($match[0]), 'UTF-8');
            $i += 2;
        } elseif ($char === 'u') {
            if (preg_match('/\G(?:[0-9a-fA-F]{4}|\{([0-9a-fA-F]{1,6})\})/', $source, $match, 0, $i) !== 1) {
                return null;
            }
            $value .= mb_chr((int) hexdec($match[1] ?? $match[0]), 'UTF-8');
            $i += strlen($match[0]);
        } elseif ($char >= '0' && $char <= '7') {
            $maxDigits = $char <= '3' ? 2 : 1;
            $digits = preg_match('/\G[0-7]{1,' . $maxDigits . '}/', $source, $match, 0, $i) === 1 ? $match[0] : '';
            $value .= mb_chr((int) octdec($char . $digits), 'UTF-8');
            $i += strlen($digits);
        } else {
            $value .= $char;
        }
    }

    return null;
}

it('escapes a value for a javascript string', function (string $data, string $quote, string $expected): void {
    expect(Mage::helper('core')->jsQuoteEscape($data, $quote))->toBe($expected);
})->with([
    'plain text' => ['Hello world', "'", 'Hello world'],
    'single quote' => ["it's", "'", "it\\'s"],
    'double quote in a single quoted string' => ['say "hi"', "'", 'say "hi"'],
    'double quote' => ['say "hi"', '"', 'say \\"hi\\"'],
    'single quote in a double quoted string' => ["it's", '"', "it's"],
    'backslash' => ['C:\\Temp', "'", 'C:\\\\Temp'],
    'trailing backslash' => ['abc\\', "'", 'abc\\\\'],
    'backslash before the quote' => ["\\'-alert(1)//", "'", "\\\\\\'-alert(1)//"],
    'backslash before the double quote' => ['\\"-alert(1)//', '"', '\\\\\\"-alert(1)//'],
    'hex escape' => ['\\x3cimg src=x onerror=alert(1)\\x3e', "'", '\\\\x3cimg src=x onerror=alert(1)\\\\x3e'],
    'translation line break sequences' => ['Warning!\\r\\nAre you sure?\\tend', "'", 'Warning!\\r\\nAre you sure?\\tend'],
    'raw line terminators' => ["a\nb\rc\u{2028}d\u{2029}e", "'", 'a\\nb\\rc\\u2028d\\u2029e'],
    'backslash before a raw line feed' => ["a\\\nb", "'", 'a\\\\\\nb'],
    'closing script tag' => ['</script><script>alert(1)</script>', "'", '<\\/script><script>alert(1)<\\/script>'],
    'html comment opener' => ['<!--<script>', "'", '\\u003C!--<script>'],
    'markup without a closing tag' => ['<b>bold', "'", '<b>bold'],
    'invalid utf-8' => ["\xE2\x80", "'", "\xE2\x80"],
]);

it('forwards the block call to the helper', function (): void {
    $block = Mage::app()->getLayout()->createBlock('core/template');

    expect($block->jsQuoteEscape("\\'-alert(1)//"))->toBe("\\\\\\'-alert(1)//")
        ->and($block->jsQuoteEscape('say "hi"', '"'))->toBe('say \\"hi\\"');
});

it('returns exactly one javascript string that cannot end the script element', function (): void {
    $alphabet = ['\\', "'", '"', 'n', 'r', 't', 'x', 'u', '0', '<', '/', '!', '-', 'a', "\n", "\r", "\u{2028}", "\u{2029}", "\xE2"];
    $inputs = [''];
    $previous = [''];
    for ($length = 1; $length <= 3; $length++) {
        $next = [];
        foreach ($previous as $prefix) {
            foreach ($alphabet as $char) {
                $next[] = $prefix . $char;
            }
        }
        array_push($inputs, ...$next);
        $previous = $next;
    }
    mt_srand(20261130);
    for ($case = 0; $case < 2000; $case++) {
        $input = '';
        for ($length = mt_rand(4, 24); $length > 0; $length--) {
            $input .= $alphabet[mt_rand(0, count($alphabet) - 1)];
        }
        $inputs[] = $input;
    }
    mt_srand();

    $failures = [];
    foreach (['"', "'"] as $quote) {
        foreach ($inputs as $input) {
            $output = Mage::helper('core')->jsQuoteEscape($input, $quote);
            $value = jsQuoteEscapeParseLiteral($quote . $output . $quote, $quote);
            $expected = strtr($input, ['\\n' => "\n", '\\r' => "\r", '\\t' => "\t"]);
            if ($value !== $expected || str_contains($output, '</') || str_contains($output, '<!--')) {
                $failures[] = addcslashes($input, "\0..\37\\\"\177..\377") . ' with ' . $quote;
            }
        }
    }

    expect(array_slice($failures, 0, 10))->toBe([]);
});
