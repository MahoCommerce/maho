<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MahoCLI
 */

declare(strict_types=1);

use MahoCLI\Helper\StoredScriptScanner;

uses(Tests\MahoBackendTestCase::class);

it('finds a script in HTML, whatever the case or the encoding', function (string $html, array $expected): void {
    expect(StoredScriptScanner::findInHtml($html))->toBe($expected);
})->with([
    'script element' => ['<p>a</p><SCRIPT SRC=//evil.example></SCRIPT>', ['<script>']],
    'script in svg' => ['<svg><script>alert(1)</script></svg>', ['<script>']],
    'iframe' => ['<iframe src="https://evil.example"></iframe>', ['<iframe>']],
    'meta refresh' => ['<meta http-equiv="refresh" content="0;url=https://evil.example">', ['<meta>']],
    'event handler' => ['<img src=x onerror=alert(1)>', ['onerror on <img>']],
    'handler after a slash' => ['<img/onerror=alert(1) src=x>', ['onerror on <img>']],
    'handler with no space before it' => ['<a href="x"onclick="y">z</a>', ['onclick on <a>']],
    'handler on svg' => ['<svg onload=alert(1)>', ['onload on <svg>']],
    'javascript url' => ['<a href=" JaVaScRiPt:alert(1)">x</a>', ['javascript: in href on <a>']],
    'javascript url with an entity' => ['<a href="&#106;avascript:alert(1)">x</a>', ['javascript: in href on <a>']],
    'javascript url with a tab' => ['<a href="java&#x09;script:alert(1)">x</a>', ['javascript: in href on <a>']],
    'javascript url with a named colon' => ['<a href="javascript&colon;alert(1)">x</a>', ['javascript: in href on <a>']],
    'javascript url with a literal tab' => ["<a href=\"javascr\tipt:alert(1)\">x</a>", ['javascript: in href on <a>']],
    'javascript url with a literal new line' => ["<a href=\"java\nscript:alert(1)\">x</a>", ['javascript: in href on <a>']],
    'javascript url with a literal carriage return' => ["<a href=\"javas\rcript:alert(1)\">x</a>", ['javascript: in href on <a>']],
    'handler on a body tag in the content' => ['<p>x</p><body onload=alert(1)>', ['onload on <body>']],
    'javascript url in xlink' => ['<svg><a xlink:href="javascript:alert(1)"><text>x</text></a></svg>', ['javascript: in xlink:href on <a>']],
    'javascript url that an svg animation sets' => ['<svg><a><set attributeName="href" to="javascript:alert(1)"/><text>x</text></a></svg>', ['javascript: in to on <set>']],
    'javascript url in the list of an svg animation' => ['<svg><a><animate attributeName="href" values="#a;javascript:alert(1)"/><text>x</text></a></svg>', ['javascript: in values on <animate>']],
    'handler after a closing noscript tag in an attribute' => ['<noscript><p title="</noscript><img src=x onerror=alert(1)>"></noscript>', ['onerror on <img>']],
    'handler inside a template element' => ['<div><template shadowrootmode="open"><img src=x onerror=alert(1)></template></div>', ['onerror on <img>']],
    'handler on a table cell inside a template element' => ['<div><template shadowrootmode="open"><td onmouseover=alert(1)>x</td></template></div>', ['onmouseover on <td>']],
    'handler inside svg templates nested deep' => ['<svg>' . str_repeat('<template>', 2400) . '<a onclick=1>x</a>' . str_repeat('</template>', 2400) . '</svg>', ['onclick on <a>']],
    'handler in templates nested too deep' => [str_repeat('<template>', 6000) . '<img src=x onerror=1>' . str_repeat('</template>', 6000), ['<template> nested more than 10 levels']],
]);

it('finds nothing in content without a script', function (?string $html): void {
    expect(StoredScriptScanner::findInHtml($html))->toBe([]);
})->with([
    'null' => [null],
    'plain text' => ['Click on = here, the script: is text'],
    'ordinary markup' => ['<p class="lead">A <b>description</b>&nbsp;&#39;quoted&#39; <a href="/sale">sale</a></p>'],
    'attribute that only contains "on"' => ['<div data-on-click="x" content="y">ok</div>'],
    'http url' => ['<a href="https://example.com/javascript:guide">guide</a>'],
    'image inside noscript' => ['<noscript><img src="https://px.example/p.gif"></noscript>'],
    'svg animation with plain values' => ['<svg><animateTransform attributeName="transform" values="0;90"/></svg>'],
]);

it('finds a script in the text of a layout update', function (): void {
    $cdata = '<reference name="footer"><block type="core/text" name="x"><action method="setText">'
        . '<text><![CDATA[<script src="//evil.example"></script>]]></text></action></block></reference>';
    $escaped = '<reference name="footer"><action method="setText"><text>&lt;img src=x onerror=alert(1)&gt;</text></action></reference>';

    $split = '<reference name="footer">
        <block type="core/text" name="x">
            <action method="setText"><text>&lt;img src=x on</text></action>
            <action method="addText"><text>error=alert(1)&gt;</text></action>
        </block>
    </reference>';
    $splitWithSpace = '<reference name="footer">
        <block type="core/text" name="x">
            <action method="setText"><text>&lt;img src=x</text></action>
            <action method="addText"><text> </text></action>
            <action method="addText"><text>on</text></action>
            <action method="addText"><text>error=alert(1)&gt;</text></action>
        </block>
    </reference>';
    $splitByPrefixedElement = '<reference name="content"><block type="core/text" name="x"><action method="addText">'
        . '<text>&lt;img src=x on<x:a xmlns:x="urn:x"/>error=alert(1)&gt;</text></action></block></reference>';
    $splitByPrefixedText = str_replace('<x:a xmlns:x="urn:x"/>', '<x:a xmlns:x="urn:x">&gt;</x:a>', $splitByPrefixedElement);
    $leafInPrefixedElement = str_replace('on<x:a xmlns:x="urn:x"/>error', 'o<x:a xmlns:x="urn:x"><b> </b></x:a>nerror', $splitByPrefixedElement);
    $undeclaredPrefix = str_replace('<x:a xmlns:x="urn:x"/>', '<x:a/>', $splitByPrefixedElement);
    $inertAfterIndentation = '<reference name="footer"><block type="core/text" name="x">
        <action method="setText"><text>&lt;img src=x</text></action>
        <action method="addText"><text>on</text></action><action method="addText"><text>error=alert(1)&gt;</text></action>
    </block></reference>';

    expect(StoredScriptScanner::findInLayoutXml($cdata))->toBe(['<script>'])
        ->and(StoredScriptScanner::findInLayoutXml($escaped))->toBe(['onerror on <img>'])
        ->and(StoredScriptScanner::findInLayoutXml($split))->toBe(['onerror on <img>'])
        ->and(StoredScriptScanner::findInLayoutXml($splitWithSpace))->toBe(['onerror on <img>'])
        ->and(StoredScriptScanner::findInLayoutXml($splitByPrefixedElement))->toBe(['onerror on <img>'])
        ->and(StoredScriptScanner::findInLayoutXml($splitByPrefixedText))->toBe(['onerror on <img>'])
        ->and(StoredScriptScanner::findInLayoutXml($leafInPrefixedElement))->toBe(['onerror on <img>'])
        ->and(StoredScriptScanner::findInLayoutXml($undeclaredPrefix))->toBe([])
        ->and(StoredScriptScanner::findInLayoutXml($inertAfterIndentation))->toBe([])
        ->and(StoredScriptScanner::findInLayoutXml('<reference name="head"><action method="addJs"><script>x.js</script></action></reference>'))->toBe([]);
});

it('finds a script in each string of a JSON value', function (): void {
    expect(StoredScriptScanner::findInJson('{"block_id":"3","nested":{"text":"<img src=x onerror=alert(1)>"}}'))->toBe(['onerror on <img>'])
        ->and(StoredScriptScanner::findInJson('{"block_id":"3","title":"<b>Sale</b>"}'))->toBe([])
        ->and(StoredScriptScanner::findInJson('not json <script>x</script>'))->toBe(['<script>']);
});

it('reads the values of an attribute from its backend_table, or from the default value table of its entity', function (): void {
    $getValueTable = fn(string $backendTable): string => new ReflectionMethod(StoredScriptScanner::class, 'getValueTable')
        ->invoke(null, ['backend_table' => $backendTable, 'entity_table' => 'catalog/product', 'backend_type' => 'text']);

    expect($getValueTable('custom_product_text'))->toBe('custom_product_text')
        ->and($getValueTable(''))->toBe(Mage::getSingleton('core/resource')->getTableName('catalog/product') . '_text');
});
