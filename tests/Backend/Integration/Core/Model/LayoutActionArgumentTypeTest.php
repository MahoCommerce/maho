<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function layoutWithLinks(string $actions): Mage_Core_Model_Layout
{
    $layout = Mage::getModel('core/layout');
    $layout->getUpdate()->addUpdate('<block type="page/template_links" name="string.links">' . $actions . '</block>');
    $layout->generateXml()->generateBlocks();
    return $layout;
}

it('gives a layout argument as a string, which addLink() takes as its position', function (): void {
    $layout = layoutWithLinks(
        '<action method="addLink"><label>Last</label><url>/b</url><title>Last</title><prepare/><urlParams/><position>20</position></action>'
        . '<action method="addLink"><label>First</label><url>/a</url><title>First</title><prepare/><urlParams/><position>10</position><li/><a/></action>',
    );

    $links = $layout->getBlock('string.links')->getLinks();
    expect(array_keys($links))->toBe([10, 20])
        ->and($links[10]->getUrl())->toBe('/a')
        ->and($links[10]->getLiParams())->toBe('')
        ->and($links[10]->getAParams())->toBe('');
});

it('reads a node as text, an array of its children, or a list for a repeated name', function (): void {
    $layout = Mage::getModel('core/layout');
    $method = new ReflectionMethod($layout, '_getActionArgumentValue');
    $value = fn(string $xml): mixed => $method->invoke($layout, simplexml_load_string($xml, Mage_Core_Model_Layout_Element::class));

    expect($value('<a>7</a>'))->toBe('7')
        ->and($value('<a/>'))->toBe('')
        ->and($value('<a><b>1</b><c>2</c></a>'))->toBe(['b' => '1', 'c' => '2']);
});
