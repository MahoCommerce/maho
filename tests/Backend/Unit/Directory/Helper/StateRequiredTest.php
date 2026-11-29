<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Directory
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('State is required for', function () {
    it('lets the admin clear every country', function () {
        // Without can_be_empty, a multiselect with no selected option posts nothing and the save keeps the old list
        $field = Mage::getSingleton('adminhtml/config')->getSection('general')->groups->region->fields->state_required;

        expect((string) $field->can_be_empty)->toBe('1');
    });

    it('requires a state for no country when the list is empty', function () {
        Mage::app()->getStore()->setConfig(Mage_Directory_Helper_Data::XML_PATH_STATES_REQUIRED, '');

        expect(Mage::helper('directory')->isRegionRequired('US'))->toBeFalse();
    });

    it('requires a state for each country in the list', function () {
        Mage::app()->getStore()->setConfig(Mage_Directory_Helper_Data::XML_PATH_STATES_REQUIRED, 'CA,US');

        expect(Mage::helper('directory')->isRegionRequired('US'))->toBeTrue()
            ->and(Mage::helper('directory')->isRegionRequired('IT'))->toBeFalse();
    });
});
