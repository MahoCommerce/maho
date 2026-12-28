<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

class OrderTemplateEscapingOrderStub extends Mage_Sales_Model_Order
{
    public const string PAYLOAD = '</script><img src=x onerror=alert(1)>';

    #[\Override]
    public function getStatusLabel(): string
    {
        return self::PAYLOAD;
    }
}

class OrderTemplateEscapingHistoryStub extends Mage_Adminhtml_Block_Sales_Order_View_History
{
    private ?Mage_Sales_Model_Order $order = null;

    #[\Override]
    public function getOrder(): Mage_Sales_Model_Order
    {
        return $this->order ??= (new OrderTemplateEscapingOrderStub())->setData('status', 'pending');
    }

    #[\Override]
    public function getStatuses(): array
    {
        return ['pending' => OrderTemplateEscapingOrderStub::PAYLOAD];
    }

    #[\Override]
    public function canAddComment(): bool
    {
        return true;
    }

    #[\Override]
    public function canSendCommentEmail(): bool
    {
        return false;
    }
}

class OrderTemplateEscapingCreateDataStub extends Mage_Adminhtml_Block_Sales_Order_Create_Data
{
    #[\Override]
    public function getAvailableCurrencies(): array
    {
        return ['USD'];
    }

    #[\Override]
    public function getCurrencySymbol($code): string
    {
        return '$" onmouseover="alert(1)' . OrderTemplateEscapingOrderStub::PAYLOAD;
    }

    #[\Override]
    public function getCurrentCurrencyCode(): string
    {
        return 'USD';
    }

    #[\Override]
    public function getCustomerId(): ?int
    {
        return null;
    }
}

beforeEach(function (): void {
    Mage::getDesign()->setArea('adminhtml')->setPackageName('default')->setTheme('default');
});

it('escapes the status label in the order comment form and in its script', function (): void {
    $html = Mage::app()->getLayout()->createBlock(OrderTemplateEscapingHistoryStub::class)
        ->setTemplate('sales/order/view/history.phtml')
        ->toHtml();

    expect($html)->not->toContain(OrderTemplateEscapingOrderStub::PAYLOAD)
        ->and($html)->toContain('&lt;/script&gt;&lt;img src=x onerror=alert(1)&gt;</option>')
        ->and($html)->toContain("textContent = '<\\/script><img src=x onerror=alert(1)>'");
});

it('escapes the currency symbol in the order currency switcher and in its script', function (): void {
    $html = Mage::app()->getLayout()->createBlock(OrderTemplateEscapingCreateDataStub::class)
        ->setTemplate('sales/order/create/data.phtml')
        ->toHtml();

    expect($html)->not->toContain(OrderTemplateEscapingOrderStub::PAYLOAD)
        ->and($html)->not->toContain('symbol="$" onmouseover')
        ->and($html)->toContain('symbol="$&quot; onmouseover=&quot;alert(1)&lt;/script&gt;')
        ->and($html)->toContain("order.setCurrencySymbol('$\" onmouseover=\"alert(1)<\\/script><img");
});
