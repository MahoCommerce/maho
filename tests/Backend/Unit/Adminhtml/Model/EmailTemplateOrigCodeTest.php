<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The "used as default for" lookup put the original template code into an XPath query, and the save stored any code.
 */
describe('the original code of an email template', function () {
    it('finds the config fields that use a default template', function (string $code, array $expected): void {
        $template = Mage::getModel('adminhtml/email_template')->setOrigTemplateCode($code);

        expect($template->getSystemConfigPathsWhereUsedAsDefault())->toBe($expected);
    })->with([
        'order template' => ['sales_email_order_template', [['path' => 'sales_email/order/template']]],
        'no code' => ['', []],
        'always true predicate' => ['x" or "1"="1', []],
        'union with another path' => ['x"] | /config/global/* | /config/default/*/*[*="x', []],
    ]);

    it('stores only the code of a default template', function (string $code, ?string $expected): void {
        $resource = $this->createMock(Mage_Core_Model_Resource_Email_Template::class);
        $resource->method('checkCodeUsage')->willReturn(false);
        $template = $this->createPartialMock(Mage_Adminhtml_Model_Email_Template::class, ['_getResource']);
        $template->method('_getResource')->willReturn($resource);
        $template->setTemplateCode('Pest template')->setOrigTemplateCode($code);

        new ReflectionMethod($template, '_beforeSave')->invoke($template);

        expect($template->getOrigTemplateCode())->toBe($expected);
    })->with([
        'default template' => ['sales_email_order_template', 'sales_email_order_template'],
        'empty' => ['', null],
        'unknown code' => ['not_a_default_template', null],
        'XPath predicate' => ['x" or "1"="1', null],
    ]);
});
