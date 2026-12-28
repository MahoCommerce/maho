<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('{{layout}} renders only declared layout handles', function (): void {
    beforeEach(function (): void {
        $this->filter = Mage::getModel('core/email_template_filter');
    });

    it('accepts the handles of the core email templates', function (string $handle): void {
        expect($this->filter->isLayoutHandleAllowed($handle))->toBeTrue();
    })->with([
        'sales_email_order_items',
        'sales_email_order_invoice_items',
        'sales_email_order_shipment_items',
        'sales_email_order_creditmemo_items',
    ]);

    it('refuses a handle that no module declares', function (string $handle): void {
        expect($this->filter->isLayoutHandleAllowed($handle))->toBeFalse();
    })->with(['', 'default', 'adminhtml_dashboard_index', 'SALES_EMAIL_ORDER_ITEMS', 'sales_email_order']);

    it('accepts a handle that a module declares in its config', function (): void {
        Mage::getConfig()->setNode(Mage_Core_Model_Email_Template_Filter::XML_PATH_EMAIL_LAYOUT_HANDLES . '/mymodule_email_items', '');

        expect($this->filter->isLayoutHandleAllowed('mymodule_email_items'))->toBeTrue();
    });

    it('renders nothing for a handle that no module declares', function (): void {
        expect($this->filter->layoutDirective(['{{layout handle="default"}}', 'layout', ' handle="default"']))->toBe('')
            ->and($this->filter->layoutDirective(['{{layout area="adminhtml" handle="adminhtml_dashboard_index"}}', 'layout', ' area="adminhtml" handle="adminhtml_dashboard_index"']))->toBe('')
            ->and($this->filter->layoutDirective(['{{layout}}', 'layout', '']))->toBe('');
    });

    it('does not let a parameter change the template of a block', function (string $key): void {
        $this->filter->setVariables(['order' => Mage::getModel('sales/order')]);
        $render = fn(string $extra): string => $this->filter->filter(
            '{{layout area="frontend" handle="sales_email_order_items" order=$order' . $extra . '}}',
        );
        // The old code gives the blocks a template that does not exist, so they render nothing
        expect($render(' ' . $key . '="layout-test/none.phtml"'))->toBe($render(''));
    })->with(['template', 'TEMPLATE', 'tem_plate']);
});
