<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

use Mage_Adminhtml_Block_Widget_Grid_Massaction_Abstract as MassAction;

afterEach(function (): void {
    Mage::unregister('_singleton/admin/session');
});

function customerGridMassactionItems(bool $newsletterAllowed): MassAction
{
    $session = test()->createPartialMock(Mage_Admin_Model_Session::class, ['isAllowed']);
    $session->method('isAllowed')->willReturnCallback(
        static fn(string $resource): bool => $resource !== 'newsletter/subscriber' || $newsletterAllowed,
    );
    Mage::register('_singleton/admin/session', $session);

    $layout = Mage::app()->getLayout();
    $grid = $layout->createBlock('adminhtml/customer_grid');
    $grid->setChild('massaction', $layout->createBlock('adminhtml/widget_grid_massaction'));
    (fn() => $this->_prepareMassaction())->call($grid);

    return $grid->getMassactionBlock();
}

it('hides the newsletter mass actions from a role without the newsletter permission', function (): void {
    $massaction = customerGridMassactionItems(false);

    expect($massaction->getItem(MassAction::NEWSLETTER_SUBSCRIBE))->toBeNull()
        ->and($massaction->getItem(MassAction::NEWSLETTER_UNSUBSCRIBE))->toBeNull()
        ->and($massaction->getItem(MassAction::DELETE))->not->toBeNull();
});

it('shows the newsletter mass actions to a role with the newsletter permission', function (): void {
    $massaction = customerGridMassactionItems(true);

    expect($massaction->getItem(MassAction::NEWSLETTER_SUBSCRIBE))->not->toBeNull()
        ->and($massaction->getItem(MassAction::NEWSLETTER_UNSUBSCRIBE))->not->toBeNull();
});
