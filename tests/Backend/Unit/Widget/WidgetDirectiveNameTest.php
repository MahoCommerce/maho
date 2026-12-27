<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('does not replace a block of the page layout with the name of a widget directive', function (): void {
    $layout = Mage::app()->getLayout();
    $original = $layout->createBlock('core/text', 'widget.directive.name.test');

    Mage::getSingleton('widget/template_filter')
        ->filter('{{widget type="cms/widget_page_link" anchor_text="x" name="widget.directive.name.test"}}');

    expect($layout->getBlock('widget.directive.name.test'))->toBe($original);
});
