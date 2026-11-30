<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

class LayoutValidatorTestCompleteBlock extends Mage_Install_Block_Complete {}

class LayoutValidatorTestAdminBlock extends Mage_Adminhtml_Block_Template {}

function withLayoutValidatorTranslation(string $text, string $translation, callable $callback): mixed
{
    $translator = Mage::app()->getTranslator();
    $original = (fn() => $this->_data)->call($translator);
    (fn() => $this->_data = [$text => $translation] + ($original ?? []))->call($translator);

    try {
        return $callback();
    } finally {
        (fn() => $this->_data = $original)->call($translator);
    }
}

describe(Mage_Core_Model_Layout_Validator::class, function () {
    beforeEach(function () {
        $this->validator = Mage::getModel('core/layout_validator');
    });

    it('keeps a valid layout update valid', function (string $xml) {
        expect($this->validator->isValid($xml))->toBeTrue()
            ->and($this->validator->getMessages())->toBe([]);
    })->with([
        'action without helper' => ['<reference name="content"><action method="setText"><text>x</text></action></reference>'],
        'block by alias' => ['<reference name="content"><block type="core/text" name="t"/></reference>'],
        'block by class name' => ['<reference name="content"><block type="Mage_Core_Block_Text" name="t"/></reference>'],
        'method that only contains settemplate' => ['<reference name="content"><action method="unsetTemplateData"><t>x</t></action></reference>'],
        'setDataUsingMethod without template' => ['<reference name="content"><action method="setDataUsingMethod"><k>title</k><v>x</v></action></reference>'],
        'remove' => ['<remove name="right.poll"/>'],
        'renderer with an allowed block' => ['<reference name="product.info.options"><action method="addOptionRenderer"><a>text</a><b>catalog/product_view_options_type_text</b></action></reference>'],
        'storefront area' => ['<reference name="content"><action method="setData"><k>area</k><v>frontend</v></action></reference>'],
        'translated title' => ['<reference name="head"><action method="setTitle" translate="title" module="core"><title>Home</title></action></reference>'],
    ]);

    it('refuses a namespaced element or attribute', function (string $xml) {
        expect($this->validator->isValid($xml))->toBeFalse()
            ->and($this->validator->getMessages())->toBe(['XML data is invalid.']);
    })->with([
        'default namespace on action with a helper argument' => ['<reference name="content"><action xmlns="urn:x" method="setText"><text helper="core/string/truncate"/></action></reference>'],
        'default namespace on reference with a helper argument' => ['<reference xmlns="urn:x" name="content"><action method="setText"><text helper="core/string/truncate"/></action></reference>'],
        'default namespace on reference' => ['<reference xmlns="urn:x" name="content"><action method="setText"><text>x</text></action></reference>'],
        'prefixed action' => ['<reference xmlns:n="urn:x" name="content"><n:action method="setText"><text helper="a/b"/></n:action></reference>'],
        'default namespace on a disallowed block' => ['<block xmlns="urn:x" type="Mage_Rss_Block_Order_New" name="z"/>'],
        'default namespace on block with a template' => ['<block xmlns="urn:x" type="core/template" name="t" template="../x.phtml"/>'],
        'default namespace on a template element' => ['<reference name="content"><action method="setDataUsingMethod"><template xmlns="urn:x">x</template></action></reference>'],
        'default namespace on setTemplate' => ['<reference name="content"><action xmlns="urn:x" method="setTemplate"><t>page/x.phtml</t></action></reference>'],
        'prefixed attribute' => ['<reference xmlns:n="urn:x" name="content" n:foo="bar"/>'],
    ]);

    it('refuses a helper argument', function () {
        expect($this->validator->isValid('<reference name="content"><action method="setText"><text helper="core/string/truncate"/></action></reference>'))->toBeFalse()
            ->and($this->validator->getMessages())->toBe(['Helper attributes should not be used in custom layout updates.']);
    });

    it('refuses a disallowed block in any form that the layout instantiates', function (string $xml) {
        expect($this->validator->isValid($xml))->toBeFalse()
            ->and($this->validator->getMessages())->toBe(['Disallowed block name for frontend.']);
    })->with([
        'class name' => ['<block type="Mage_Rss_Block_Order_New" name="z"/>'],
        'class name in lower case' => ['<block type="mage_rss_block_order_new" name="z"/>'],
        'alias' => ['<block type="rss/order_new" name="z"/>'],
        'alias with a capital letter' => ['<block type="Rss/order_new" name="z"/>'],
        'alias in upper case' => ['<block type="RSS/ORDER_NEW" name="z"/>'],
        'leading backslash' => ['<block type="\\Mage_Rss_Block_Order_New" name="z"/>'],
        'class attribute' => ['<block type="core/text" class="Mage_Rss_Block_Order_New" name="z"/>'],
        'install alias' => ['<block type="install/complete" name="z"/>'],
        'install class in the class attribute' => ['<block type="core/text" class="\\mage_install_block_complete" name="z"/>'],
        'subclass' => ['<block type="LayoutValidatorTestCompleteBlock" name="z"/>'],
        'subclass in the class attribute' => ['<block type="core/text" class="layoutvalidatortestcompleteblock" name="z"/>'],
        'action argument as alias' => ['<reference name="product.info.options"><action method="addOptionRenderer"><a>text</a><b>rss/order_new</b></action></reference>'],
        'action argument as class name' => ['<reference name="content"><action method="addItemRender"><a>simple</a><b>Mage_Rss_Block_Order_New</b></action></reference>'],
        'low stock feed by alias' => ['<reference name="content"><block type="rss/catalog_notifystock" name="z"/></reference>'],
        'low stock feed by class name' => ['<reference name="content"><block type="Mage_Rss_Block_Catalog_NotifyStock" name="z"/></reference>'],
        'pending review feed by alias' => ['<reference name="content"><block type="rss/catalog_review" name="z"/></reference>'],
        'pending review feed by class name' => ['<reference name="content"><block type="core/text" class="mage_rss_block_catalog_review" name="z"/></reference>'],
        'attribute value' => ['<reference name="content"><block type="core/text" name="z" before="rss/order_new"/></reference>'],
    ]);

    it('refuses a disallowed block that an argument names after translation', function () {
        $xml = '<reference name="content"><action method="addItemRender" translate="b" module="core"><a>simple</a><b>Simple Renderer</b></action></reference>';

        expect($this->validator->isValid($xml))->toBeTrue();

        $isValid = withLayoutValidatorTranslation('Simple Renderer', 'rss/order_new', fn() => $this->validator->isValid($xml));

        expect($isValid)->toBeFalse()
            ->and($this->validator->getMessages())->toBe(['Disallowed block name for frontend.']);
    });

    it('refuses a switch of a block to the admin area', function (string $xml) {
        expect($this->validator->isValid($xml))->toBeFalse()
            ->and($this->validator->getMessages())->toBe(['Disallowed block name for frontend.']);
    })->with([
        'setArea' => ['<reference name="content"><action method="setArea"><a>adminhtml</a></action></reference>'],
        'setArea in lower case to another area' => ['<reference name="content"><action method="setarea"><a>install</a></action></reference>'],
        'setArea as Class::method' => ['<reference name="content"><action method="Mage_Core_Block_Template::SETAREA"><a>frontend</a></action></reference>'],
        'setArea with spaces' => ['<reference name="content"><action method=" setArea "><a>frontend</a></action></reference>'],
        'setData' => ['<reference name="content"><action method="setData"><k>area</k><v>adminhtml</v></action></reference>'],
        'setData in upper case' => ['<reference name="content"><action method="setData"><k>area</k><v>ADMINHTML</v></action></reference>'],
        'setData with a relative path' => ['<reference name="content"><action method="setData"><k>area</k><v>./adminhtml/</v></action></reference>'],
        'setData with a parent directory' => ['<reference name="content"><action method="setData"><k>area</k><v>frontend/../adminhtml</v></action></reference>'],
        'setDataUsingMethod' => ['<reference name="content"><action method="setDataUsingMethod"><k>area</k><v> adminhtml </v></action></reference>'],
        'addData' => ['<reference name="content"><action method="addData"><data><area>adminhtml</area></data></action></reference>'],
    ]);

    it('refuses an argument that names the admin area after translation', function () {
        $xml = '<reference name="content"><action method="setData" translate="v" module="core"><k>area</k><v>Store Area</v></action></reference>';

        expect($this->validator->isValid($xml))->toBeTrue();

        $isValid = withLayoutValidatorTranslation('Store Area', 'adminhtml', fn() => $this->validator->isValid($xml));

        expect($isValid)->toBeFalse()
            ->and($this->validator->getMessages())->toBe(['Disallowed block name for frontend.']);
    });

    it('refuses an admin area that a translate path with an unused suffix gives', function () {
        $xml = '<reference name="content"><action method="setData" translate="v.unused" module="core"><k>area</k><v>Store Area</v></action></reference>';

        expect($this->validator->isValid($xml))->toBeTrue()
            ->and(withLayoutValidatorTranslation('Store Area', 'adminhtml', fn() => $this->validator->isValid($xml)))->toBeFalse();
    });

    it('refuses an admin area that a repeated translate path gives on its second translation', function () {
        $xml = '<reference name="content"><action method="setData" translate="v v" module="core"><k>area</k><v>First Area</v></action></reference>';

        $isValid = withLayoutValidatorTranslation(
            'First Area',
            'Second Area',
            fn() => withLayoutValidatorTranslation('Second Area', 'adminhtml', fn() => $this->validator->isValid($xml)),
        );

        expect($isValid)->toBeFalse();
    });

    it('does not apply a stored update that switches a block to the admin area', function () {
        expect($this->validator->getValidLayoutUpdate('<reference name="content"><action method="setData"><k>area</k><v>adminhtml</v></action></reference>'))->toBe('');
    });

    it('refuses an admin block in any form that the layout instantiates', function (string $xml) {
        expect($this->validator->isValid($xml))->toBeFalse()
            ->and($this->validator->getMessages())->toBe(['Disallowed block name for frontend.']);
    })->with([
        'alias' => ['<reference name="content"><block type="adminhtml/sales_order_grid" name="g"/></reference>'],
        'class name' => ['<reference name="content"><block type="Mage_Adminhtml_Block_Sales_Order_Grid" name="g"/></reference>'],
        'class name in lower case' => ['<reference name="content"><block type="mage_adminhtml_block_customer_grid" name="g"/></reference>'],
        'class attribute' => ['<reference name="content"><block type="core/text" class="Mage_Adminhtml_Block_Customer_Grid" name="g"/></reference>'],
        'admin block of another module' => ['<reference name="content"><block type="Mage_Usa_Block_Adminhtml_Dhl_Unitofmeasure" name="g"/></reference>'],
        'subclass of an admin block' => ['<reference name="content"><block type="LayoutValidatorTestAdminBlock" name="g"/></reference>'],
        'action argument' => ['<reference name="content"><action method="addItemRender"><a>simple</a><b>adminhtml/widget_grid_column</b></action></reference>'],
    ]);

    it('refuses setTemplate and setDataUsingMethod with a template in any case', function (string $xml) {
        expect($this->validator->isValid($xml))->toBeFalse()
            ->and($this->validator->getMessages())->toBe(['Invalid template path used in layout update.']);
    })->with([
        'setTemplate' => ['<reference name="content"><action method="setTemplate"><t>page/x.phtml</t></action></reference>'],
        'lower case' => ['<reference name="content"><action method="settemplate"><t>../x.phtml</t></action></reference>'],
        'upper case' => ['<reference name="content"><action method="SETTEMPLATE"><t>../x.phtml</t></action></reference>'],
        'Class::method' => ['<reference name="content"><action method="Mage_Core_Block_Template::setTemplate"><t>../x.phtml</t></action></reference>'],
        'Class::method in lower case' => ['<reference name="content"><action method="mage_core_block_template::settemplate"><t>../x.phtml</t></action></reference>'],
        'setDataUsingMethod in mixed case' => ['<reference name="content"><action method="SetDataUsingMethod"><k>Template</k><v>../x.phtml</v></action></reference>'],
        'setDataUsingMethod as Class::method' => ['<reference name="content"><action method="Mage_Core_Block_Abstract::setdatausingmethod"><k>TEMPLATE</k><v>../x.phtml</v></action></reference>'],
        'template attribute' => ['<reference name="content"><block type="core/template" name="t" template="page/x.phtml"/></reference>'],
        'setDataUsingMethod with an underscore' => ['<reference name="content"><action method="setDataUsingMethod"><k>tem_plate</k><v>../x.phtml</v></action></reference>'],
        'setDataUsingMethod with a space' => ['<reference name="content"><action method="setDataUsingMethod"><k>tem plate</k><v>../x.phtml</v></action></reference>'],
    ]);

    it('refuses the json attribute of an action', function (string $xml) {
        expect($this->validator->isValid($xml))->toBeFalse()
            ->and($this->validator->getMessages())->toBe(['Custom layout updates cannot use the json attribute.']);
    })->with([
        'block type in a json argument' => ['<reference name="product.info.options"><action method="addOptionRenderer" json="b"><a>text</a><b>"rss\/order_new"</b><c>x</c></action></reference>'],
        'template key in a json argument' => ['<reference name="content"><action method="setDataUsingMethod" json="k"><k>"\u0074emplate"</k><v>page/x.phtml</v></action></reference>'],
    ]);

    it('refuses invalid XML', function () {
        expect($this->validator->isValid('<reference name="content">'))->toBeFalse()
            ->and($this->validator->getMessages())->toBe(['XML data is invalid.']);
    });
});
