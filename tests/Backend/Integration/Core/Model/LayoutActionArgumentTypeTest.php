<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function layoutWithAction(string $action): Mage_Core_Model_Layout
{
    $layout = Mage::getModel('core/layout');
    $layout->getUpdate()->addUpdate(
        '<block type="page/template_links" name="typed.links"><action method="' . $action . '</action></block>',
    );
    $layout->generateXml()->generateBlocks();
    return $layout;
}

it('gives an argument with a type attribute the value of that type', function () {
    $layout = layoutWithAction('addLink"><label>Home</label><url>/</url><title>Home</title><prepare/><urlParams/><position type="int">10</position>');

    expect(array_keys($layout->getBlock('typed.links')->getLinks()))->toBe([10]);
});

it('gives an empty argument node as an empty string', function () {
    $layout = layoutWithAction('addLink"><label>Home</label><url>/</url><title>Home</title><prepare/><urlParams/><position type="int">10</position><li/><a/>');

    $link = $layout->getBlock('typed.links')->getLinks()[10];
    expect($link->getUrl())->toBe('/')
        ->and($link->getLiParams())->toBe('')
        ->and($link->getAParams())->toBe('');
});

it('converts the bool, float and null types', function () {
    $layout = Mage::getModel('core/layout');
    $method = new ReflectionMethod($layout, '_getActionArgumentValue');
    $value = fn(string $xml): mixed => $method->invoke($layout, simplexml_load_string($xml, Mage_Core_Model_Layout_Element::class));

    expect($value('<a type="bool">0</a>'))->toBeFalse()
        ->and($value('<a type="bool">yes</a>'))->toBeTrue()
        ->and($value('<a type="bool"/>'))->toBeFalse()
        ->and($value('<a type="float">9.5</a>'))->toBe(9.5)
        ->and($value('<a type="null"/>'))->toBeNull()
        ->and($value('<a>7</a>'))->toBe('7')
        ->and($value('<a><b>1</b><c>2</c></a>'))->toBe(['b' => '1', 'c' => '2']);
});

it('refuses a text that does not match the type', function () {
    layoutWithAction('addLink"><label>Home</label><url>/</url><title>Home</title><prepare/><urlParams/><position type="int">ten</position>');
})->throws(Mage_Core_Exception::class, 'The layout argument "position" is not a valid int: "ten".');
