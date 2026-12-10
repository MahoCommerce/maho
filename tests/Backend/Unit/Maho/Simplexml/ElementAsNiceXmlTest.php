<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('keeps an attribute value with quotes and markup as one value when the XML is read again', function () {
    $value = '"/><block type=\'core/text\' name="r2"/><x y=\'a & b\'';
    $xml = new Maho\Simplexml\Element('<root><block name="r"/></root>');
    $xml->block->addAttribute('foo', $value);

    $read = new Maho\Simplexml\Element('<root>' . $xml->innerXml() . '</root>');

    expect($read->block)->toHaveCount(1)
        ->and((string) $read->block['foo'])->toBe($value);
});
