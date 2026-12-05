<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('keeps a nested default column setting as an array and casts the leaf settings', function (): void {
    $config = Mage::getConfig();
    $config->setNode('grid/column/default/type/pest_status/options/1', 'Enabled');
    $config->setNode('grid/column/default/type/pest_status/options/2', 'Disabled');
    $config->setNode('grid/column/default/type/pest_status/sortable', 'false');
    $config->setNode('grid/column/default/type/pest_status/align', 'center');

    $settings = (new Mage_Adminhtml_Block_Widget_Grid())->getConfigDefaultColumnSettings();

    expect($settings['type']['pest_status'])->toBe([
        'options' => ['1' => 'Enabled', '2' => 'Disabled'],
        'sortable' => false,
        'align' => 'center',
    ]);
});
