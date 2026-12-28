<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('keeps an attribute value with a quote and markup as one value when the XML is read again', function (): void {
    $value = '"/><block type=\'core/text\' name=\'r2\'/>x';
    $xml = new Maho\Simplexml\Element('<root><block name="r"/></root>');
    $xml->block->addAttribute('foo', $value);

    $read = new Maho\Simplexml\Element('<root>' . $xml->innerXml() . '</root>');

    expect($read->block)->toHaveCount(1)
        ->and((string) $read->block['foo'])->toBe($value);
});

it('keeps the value of an attribute that extendChild() and appendChild() copy', function (string $method): void {
    $value = 'A & B "q" <c>';
    $source = new Maho\Simplexml\Element('<block/>');
    $source->addAttribute('foo', $value);
    $target = new Maho\Simplexml\Element('<root/>');
    $target->{$method}($source);

    $read = new Maho\Simplexml\Element($target->asNiceXml());

    expect((string) $target->block['foo'])->toBe($value)
        ->and((string) $read->block['foo'])->toBe($value);
})->with(['extendChild', 'appendChild']);
