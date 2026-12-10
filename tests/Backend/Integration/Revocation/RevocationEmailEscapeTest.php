<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Revocation
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('shows the text of a revocation request as text, not as markup', function (string $templateId): void {
    $html = Mage::getModel('core/email_template')->loadDefault($templateId)->getProcessedTemplate([
        'store' => Mage::app()->getStore(1),
        'customer_name' => '<a href="https://attacker.example/x">Name</a>',
        'customer_email' => 'guest@example.test',
        'order_reference' => '<b>100</b>',
        'reason' => '<img src=x>',
        'request_id' => 1,
    ]);

    expect($html)->not->toContain('<a href="https://attacker.example')
        ->not->toContain('<img src=x>')
        ->toContain(htmlspecialchars('<img src=x>'));
})->with([
    'merchant' => 'revocation_email_merchant_template',
    'received' => 'revocation_email_received_template',
]);
