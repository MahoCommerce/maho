<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The entity gives an attribute without a model the model of its entity type. An attribute that a
 * script loads by code and saves keeps this model, so the storefront still gets a customer attribute.
 */
beforeEach(function () {
    $this->attribute = Mage::getSingleton('eav/config')->getAttribute('customer_address', 'middlename');
    $resource = Mage::getSingleton('core/resource');
    $this->connection = $resource->getConnection('core_write');
    $this->table = $resource->getTableName('eav/attribute');
    $this->model = $this->connection->fetchOne(
        $this->connection->select()->from($this->table, ['attribute_model'])->where('attribute_id = ?', (int) $this->attribute->getId()),
    );
});

afterEach(function () {
    $this->connection->update($this->table, ['attribute_model' => $this->model ?: null], ['attribute_id = ?' => (int) $this->attribute->getId()]);
    Mage::getSingleton('eav/config')->clear();
    Mage::app()->cleanCache();
});

it('gives an attribute of the customer address the model of the entity type', function () {
    $attribute = Mage::getResourceSingleton('customer/address')->getAttribute('middlename');

    expect($attribute->getAttributeModel())->toBe('customer/attribute');
});

it('keeps a customer attribute for the storefront after a script loads an address attribute by code and saves it', function () {
    Mage::getResourceSingleton('customer/address')->getAttribute('middlename');
    $attribute = Mage::getModel('customer/attribute')->loadByCode('customer_address', 'middlename');
    $attribute->setIsRequired((bool) $attribute->getIsRequired())->save();
    Mage::getSingleton('eav/config')->clear();
    Mage::app()->cleanCache();

    expect(Mage::getSingleton('eav/config')->getAttribute('customer_address', 'middlename'))->toBeInstanceOf(Mage_Customer_Model_Attribute::class);

    $name = Mage::app()->getLayout()->createBlock('customer/widget_name')->setObject(Mage::getModel('customer/address'));
    expect($name->showMiddlename())->toBeBool();
});
