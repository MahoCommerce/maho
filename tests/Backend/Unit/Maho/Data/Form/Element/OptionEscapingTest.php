<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\Data\Form\Element\Checkboxes;
use Maho\Data\Form\Element\Multiselect;
use Maho\Data\Form\Element\Radios;
use Maho\Data\Form\Element\Select;
use Maho\Data\Form\Element\Text;

uses(Tests\MahoBackendTestCase::class);

const OPTION_ESCAPING_PAYLOAD = '"><img src=x onerror=alert(1)>';

describe('Maho\DataObject::serialize()', function (): void {
    it('escapes the quotes and the tags of each value', function (): void {
        $object = new Maho\DataObject(['title' => OPTION_ESCAPING_PAYLOAD]);

        expect($object->serialize(['title']))->toBe('title="&quot;&gt;&lt;img src=x onerror=alert(1)&gt;"');
    });

    it('does not encode an escaped value again', function (): void {
        $object = new Maho\DataObject(['title' => 'Black &amp; White', 'onclick' => 'go(&quot;a&quot;)']);

        expect($object->serialize(['title', 'onclick']))->toBe('title="Black &amp; White" onclick="go(&quot;a&quot;)"');
    });

    it('escapes the html attributes of a form element', function (): void {
        $element = new Text(['name' => 'code', 'class' => OPTION_ESCAPING_PAYLOAD, 'title' => OPTION_ESCAPING_PAYLOAD]);
        $element->setForm(new Maho\Data\Form());

        expect($element->getElementHtml())->not->toContain('<img');
    });
});

describe('select and multiselect options', function (): void {
    it('escapes the label of an option group and the style of an option in a select', function (): void {
        $element = new Select([
            'name' => 'store',
            'values' => [
                ['label' => OPTION_ESCAPING_PAYLOAD, 'value' => [
                    ['value' => '1', 'label' => 'One', 'style' => OPTION_ESCAPING_PAYLOAD],
                ]],
            ],
        ]);
        $element->setForm(new Maho\Data\Form());

        expect($element->getElementHtml())->not->toContain('<img')
            ->toContain('<optgroup label="&quot;&gt;&lt;img')
            ->toContain('style="&quot;&gt;&lt;img');
    });

    it('escapes an option group inside an option group in a select', function (): void {
        $element = new Select(['name' => 'store']);
        $element->setForm(new Maho\Data\Form());
        $method = new ReflectionMethod($element, '_optionToHtml');

        $html = $method->invoke($element, ['label' => OPTION_ESCAPING_PAYLOAD, 'value' => []], []);

        expect($html)->toBe('<optgroup label="&quot;&gt;&lt;img src=x onerror=alert(1)&gt;">' . "\n" . '</optgroup>' . "\n");
    });

    it('escapes the label of an option group and the style of an option in a multiselect', function (): void {
        $element = new Multiselect([
            'name' => 'stores',
            'values' => [
                ['label' => OPTION_ESCAPING_PAYLOAD, 'value' => [
                    ['value' => '1', 'label' => 'One', 'style' => OPTION_ESCAPING_PAYLOAD],
                ]],
            ],
        ]);
        $element->setForm(new Maho\Data\Form());

        expect($element->getElementHtml())->not->toContain('<img')
            ->toContain('<optgroup label="&quot;&gt;&lt;img')
            ->toContain('style="&quot;&gt;&lt;img');
    });

    it('does not encode an escaped option group label again', function (): void {
        $element = new Select([
            'name' => 'store',
            'values' => [['label' => 'Black &amp; White', 'value' => [['value' => '1', 'label' => 'One']]]],
        ]);
        $element->setForm(new Maho\Data\Form());

        expect($element->getElementHtml())->toContain('<optgroup label="Black &amp; White">');
    });
});

describe('radios', function (): void {
    it('escapes the value and the label of an array option', function (): void {
        $element = new Radios(['name' => 'mode', 'html_id' => 'mode']);
        $element->setForm(new Maho\Data\Form());
        $element->setValues([['value' => OPTION_ESCAPING_PAYLOAD, 'label' => OPTION_ESCAPING_PAYLOAD]]);

        expect($element->getElementHtml())->not->toContain('<img');
    });

    it('escapes the value and the label of an object option', function (): void {
        $element = new Radios(['name' => 'mode', 'html_id' => 'mode']);
        $element->setForm(new Maho\Data\Form());
        $element->setValue([]);
        $element->setValues([new Maho\DataObject(['value' => OPTION_ESCAPING_PAYLOAD, 'label' => OPTION_ESCAPING_PAYLOAD])]);

        expect($element->getElementHtml())->not->toContain('<img');
    });
});

describe('checkboxes', function (): void {
    it('escapes the value, the label and the attributes of an option', function (): void {
        $element = new Checkboxes(['name' => 'ids[]', 'html_id' => 'ids', 'onclick' => 'pick($value)']);
        $element->setForm(new Maho\Data\Form());
        $element->setValues([['value' => OPTION_ESCAPING_PAYLOAD, 'label' => OPTION_ESCAPING_PAYLOAD]]);

        $html = $element->getElementHtml();

        expect($html)->not->toContain('<img')
            ->toContain('onclick="pick(&quot;&gt;&lt;img')
            ->toContain('value="&quot;&gt;&lt;img')
            ->toContain('&quot;&gt;&lt;img src=x onerror=alert(1)&gt;</label>');
    });
});
