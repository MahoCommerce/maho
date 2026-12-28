<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

const STORED_VALUE_PAYLOAD = '"><img src=x onerror=alert(1)>';

describe('admin blocks escape stored values', function (): void {
    it('escapes the value of the hidden input of a required product image', function (): void {
        $element = new Mage_Adminhtml_Block_Catalog_Product_Helper_Form_Image(['html_id' => 'image']);
        $element->setForm(new Maho\Data\Form());
        $element->setEntityAttribute(new Maho\DataObject(['is_required' => true]));
        $element->setValue(STORED_VALUE_PAYLOAD);

        $html = (new ReflectionMethod($element, '_getDeleteCheckbox'))->invoke($element);

        expect($html)->not->toContain('<img')
            ->toContain('value="&quot;&gt;&lt;img src=x onerror=alert(1)&gt;" id="image_hidden"');
    });

    it('escapes the store name of an order from a deleted store', function (): void {
        $order = Mage::getModel('sales/order');
        $order->setStoreId(null)->setStoreName("Main Website\n" . STORED_VALUE_PAYLOAD);
        $block = new Mage_Adminhtml_Block_Sales_Order_View_Info();
        $block->setOrder($order);

        $name = (string) $block->getOrderStoreName();

        expect($name)->not->toContain('<img')
            ->toStartWith("Main Website<br />\n&quot;&gt;&lt;img src=x onerror=alert(1)&gt;");
    });

    it('escapes the label of a customer attribute in the account data of an order', function (): void {
        // The block lists the visible attributes that are neither system nor user-defined, so the test makes firstname one
        $attribute = Mage::getSingleton('eav/config')->getAttribute('customer', 'firstname');
        $label = $attribute->getFrontendLabel();
        $isSystem = $attribute->getIsSystem();
        $attribute->setFrontendLabel(STORED_VALUE_PAYLOAD)->setIsSystem(0);
        try {
            $order = Mage::getModel('sales/order');
            $order->setData('customer_firstname', 'John');
            $block = new Mage_Adminhtml_Block_Sales_Order_View_Info();
            $block->setOrder($order);
            $labels = implode('', array_column($block->getCustomerAccountData(), 'label'));
        } finally {
            $attribute->setFrontendLabel($label)->setIsSystem($isSystem);
        }

        expect($labels)->not->toContain('<img')
            ->toContain('&quot;&gt;&lt;img src=x onerror=alert(1)&gt;');
    });

    it('escapes the label of a deleted store in the store grid column', function (): void {
        $column = new Mage_Adminhtml_Block_Widget_Grid_Column();
        $column->setData('index', 'store_id');
        $renderer = new Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Store();
        $renderer->setColumn($column);

        $html = $renderer->render(new Maho\DataObject(['store_name' => "Main Website\n" . STORED_VALUE_PAYLOAD]));

        expect($html)->not->toContain('<img')
            ->toContain('&nbsp;&nbsp;&nbsp;&quot;&gt;&lt;img src=x onerror=alert(1)&gt;');
    });

    it('escapes the tab title and does not encode an escaped title again', function (): void {
        $tabs = new Mage_Adminhtml_Block_Widget_Tabs();

        expect($tabs->getTabTitle(new Maho\DataObject(['title' => STORED_VALUE_PAYLOAD])))
            ->toBe('&quot;&gt;&lt;img src=x onerror=alert(1)&gt;')
            ->and($tabs->getTabTitle(new Maho\DataObject(['title' => 'Black &amp; White'])))
            ->toBe('Black &amp; White');
    });
});

describe('rows of an array config field', function (): void {
    it('gives each stored row a safe id and skips a row that is not an array', function (): void {
        $unsafeKey = "x');alert(1);//";
        $block = new class extends Mage_Adminhtml_Block_System_Config_Form_Field_Array_Abstract {};
        $block->setElement(new Maho\Data\Form\Element\Text(['value' => [
            $unsafeKey => ['pattern' => 'a'],
            'broken' => 'not a row',
            '_1700000000_123' => ['pattern' => 'b'],
        ]]));

        $rows = $block->getArrayRows();

        expect(array_keys($rows))->toBe(['_' . md5($unsafeKey), '_1700000000_123'])
            ->and($rows['_' . md5($unsafeKey)]->getData('_id'))->toBe('_' . md5($unsafeKey));
    });

    it('stores each row under a safe key', function (): void {
        $unsafeKey = "x');alert(1);//";
        $backend = Mage::getModel('adminhtml/system_config_backend_serialized_array');
        $backend->setValue([
            '__empty' => '',
            $unsafeKey => ['pattern' => 'a'],
            '_1700000000_123' => ['pattern' => 'b'],
        ]);

        (new ReflectionMethod($backend, '_beforeSave'))->invoke($backend);

        expect(array_keys(Mage::helper('core')->jsonDecode($backend->getValue())))
            ->toBe(['_' . md5($unsafeKey), '_1700000000_123']);
    });

    it('keeps two rows whose keys give the same safe key', function (): void {
        $unsafeKey = "x');alert(1);//";
        $backend = Mage::getModel('adminhtml/system_config_backend_serialized_array');
        $backend->setValue([
            $unsafeKey => ['pattern' => 'a'],
            '_' . md5($unsafeKey) => ['pattern' => 'b'],
        ]);

        (new ReflectionMethod($backend, '_beforeSave'))->invoke($backend);
        $rows = Mage::helper('core')->jsonDecode($backend->getValue());

        expect(array_column($rows, 'pattern'))->toBe(['a', 'b'])
            ->and(array_keys($rows))->toBe(['_' . md5($unsafeKey), '_' . md5('_' . md5($unsafeKey))]);
    });
});

describe('the config form checks numeric and Yes/No values on the server', function (): void {
    $validate = function (string $fieldXml, mixed $value): void {
        $model = Mage::getModel('adminhtml/config_data');
        (new ReflectionMethod($model, 'validateFieldValue'))->invoke($model, new Mage_Core_Model_Config_Element($fieldXml), $value);
    };

    it('accepts a valid value', function (string $fieldXml, mixed $value) use ($validate): void {
        $validate($fieldXml, $value);
        expect(true)->toBeTrue();
    })->with([
        'digits' => ['<qty><label>Qty</label><validate>validate-digits</validate></qty>', '12'],
        'empty digits' => ['<qty><label>Qty</label><validate>validate-digits</validate></qty>', ''],
        'negative number' => ['<qty><validate>validate-number</validate></qty>', '-1.5'],
        'number with a comma' => ['<qty><frontend_class>validate-greater-than-zero</frontend_class></qty>', '1,5'],
        'zero' => ['<qty><validate>validate-zero-or-greater</validate></qty>', '0'],
        'yes' => ['<flag><frontend_type>select</frontend_type><source_model>adminhtml/system_config_source_yesno</source_model></flag>', '1'],
        'enable' => ['<flag><frontend_type>select</frontend_type><source_model>adminhtml/system_config_source_enabledisable</source_model></flag>', '0'],
        'text without a class' => ['<note><frontend_type>text</frontend_type></note>', STORED_VALUE_PAYLOAD],
    ]);

    it('refuses a value that the browser check refuses', function (string $fieldXml, mixed $value) use ($validate): void {
        expect(fn() => $validate($fieldXml, $value))->toThrow(Mage_Core_Exception::class);
    })->with([
        'digits' => ['<qty><label>Qty</label><validate>validate-digits</validate></qty>', '1' . STORED_VALUE_PAYLOAD],
        'number' => ['<qty><validate>validate-number</validate></qty>', 'abc'],
        'greater than zero' => ['<qty><validate>validate-greater-than-zero</validate></qty>', '0'],
        'not negative' => ['<qty><validate>validate-not-negative-number</validate></qty>', '-1'],
        'array' => ['<qty><validate>validate-digits</validate></qty>', ['1']],
        'yes no' => ['<flag><frontend_type>select</frontend_type><source_model>adminhtml/system_config_source_yesno</source_model></flag>', STORED_VALUE_PAYLOAD],
    ]);
});
