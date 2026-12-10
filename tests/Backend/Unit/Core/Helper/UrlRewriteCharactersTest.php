<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

$refused = [
    'space' => 'red shoes.html',
    'tab' => "red\tshoes.html",
    'new line' => "red\nshoes.html",
    'null byte' => "red\0shoes.html",
    'delete' => "red\x7Fshoes.html",
    'double quote' => 'red"onmouseover="alert(1).html',
    'apostrophe' => "red');alert(1);('.html",
    'angle brackets' => 'red<script>.html',
    'backslash' => 'red\\shoes.html',
    'backtick' => 'red`shoes.html',
    'decimal reference' => 'red&#39;);alert(1);//.html',
    'reference without semicolon' => 'red&#39.html',
    'hex reference' => 'red&#x27;shoes.html',
    'named reference' => 'red&apos;shoes.html',
];

it('refuses a request path with an unsafe character', function (string $path): void {
    expect(fn() => Mage::helper('core/url_rewrite')->validateRequestPath($path))
        ->toThrow(Mage_Core_Exception::class, 'Request path cannot contain');
})->with($refused);

it('refuses a url rewrite suffix with an unsafe character', function (string $suffix): void {
    expect(fn() => Mage::helper('core/url_rewrite')->validateSuffix($suffix))
        ->toThrow(Mage_Core_Exception::class, 'Url rewrite suffix cannot contain');
})->with(['.html"', ".html'", '.ht&#109;l', '.html<']);

it('accepts a request path with a bare ampersand or other URL characters', function (string $path): void {
    expect(Mage::helper('core/url_rewrite')->validateRequestPath($path))->toBeTrue();
})->with([
    'shoes&boots.html',
    'page.php?a=1&b=2',
    'women/red-shoes.html',
    'sale-50%25.html',
    'c++/books.html',
]);

it('accepts an empty suffix and a usual suffix', function (?string $suffix): void {
    expect(Mage::helper('core/url_rewrite')->validateSuffix($suffix))->toBeTrue();
})->with([null, '', '.html', '/']);
