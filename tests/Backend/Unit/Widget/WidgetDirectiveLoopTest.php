<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

const WIDGET_LOOP_DIRECTIVE = '{{widget type="cms/widget_page_link" anchor_text="Loop"}}';

/**
 * A widget whose output contains its own directive, as a product list widget does when a listed product
 * holds the widget in its short description.
 */
final class WidgetDirectiveLoopBlock extends Mage_Cms_Block_Widget_Page_Link
{
    public static int $depth = 0;

    #[\Override]
    protected function _toHtml(): string
    {
        if (++self::$depth > 3) {
            return 'too deep';
        }
        try {
            return '[' . Mage::getSingleton('widget/template_filter')->filter(WIDGET_LOOP_DIRECTIVE) . ']';
        } finally {
            self::$depth--;
        }
    }
}

function widgetLoopUseBlock(string $className): void
{
    $config = Mage::getConfig();
    $config->setNode('global/blocks/cms/rewrite/widget_page_link', $className);
    $cache = new ReflectionProperty($config, '_classNameCache');
    $value = $cache->getValue($config);
    unset($value['global/blocks']['cms']['widget_page_link']);
    $cache->setValue($config, $value);
}

describe('Mage_Widget_Model_Template_Filter::widgetDirective()', function (): void {
    it('does not render a widget again inside its own output', function (): void {
        widgetLoopUseBlock(WidgetDirectiveLoopBlock::class);
        try {
            expect(Mage::getSingleton('widget/template_filter')->filter(WIDGET_LOOP_DIRECTIVE))->toBe('[]');
        } finally {
            widgetLoopUseBlock('');
        }
    });

    it('renders the same widget twice when one does not contain the other', function (): void {
        widgetLoopUseBlock(WidgetDirectiveLoopBlock::class);
        try {
            expect(Mage::getSingleton('widget/template_filter')->filter(WIDGET_LOOP_DIRECTIVE . WIDGET_LOOP_DIRECTIVE))
                ->toBe('[][]');
        } finally {
            widgetLoopUseBlock('');
        }
    });
});
