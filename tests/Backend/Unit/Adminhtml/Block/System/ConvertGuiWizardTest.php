<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('keeps the ID of each customer group in the group filter of a profile', function (): void {
    $deleted = Mage::getModel('customer/group')->setCode('Wizard gap ' . uniqid())->setTaxClassId(3)->save();
    $kept = Mage::getModel('customer/group')->setCode('Wizard kept ' . uniqid())->setTaxClassId(3)->save();
    $deleted->delete();
    try {
        $options = (new Mage_Adminhtml_Block_System_Convert_Gui_Edit_Tab_Wizard())->getCustomerGroupFilterOptions();
    } finally {
        $kept->delete();
    }

    expect($options)->toHaveKey('')
        ->and($options)->toHaveKey((int) $kept->getId())
        ->and($options[(int) $kept->getId()])->toBe($kept->getCustomerGroupCode());
});
