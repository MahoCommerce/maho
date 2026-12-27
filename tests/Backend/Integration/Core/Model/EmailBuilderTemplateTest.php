<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

final class PestEmailBuilderBlock implements Maho\Email\BlockRenderer
{
    #[\Override]
    public function render(Dom\Element $element, array $context, Maho\Email\Renderer $renderer): string
    {
        return '<div class="pest-block">' . $renderer->renderBlocks($element->childNodes, $context) . '</div>';
    }
}

describe('A builder email template', function (): void {
    $render = function (string $text, array $variables = []): string {
        $template = Mage::getModel('core/email_template');
        $template->setDesignConfig(['area' => 'frontend', 'store' => (int) Mage::app()->getDefaultStoreView()->getId()]);
        $template->setTemplateType(Mage_Core_Model_Template::TYPE_BUILDER);
        $template->setTemplateText($text);

        return $template->getProcessedTemplate($variables);
    };

    test('renders a whole email in the frame, and resolves the directives after the render', function () use ($render): void {
        $html = $render('<p>Hello {{var name}}</p><p style="text-align: center"><a class="btn btn-primary" href="{{store url="customer/account/"}}">Account</a></p>', ['name' => 'Ada']);

        expect($html)->toStartWith('<!DOCTYPE html>')
            ->and($html)->toContain('Hello Ada</p>')
            ->and($html)->toContain('customer/account/')
            ->and($html)->not->toContain('{{')
            ->and($html)->not->toContain('{{var logo_url}}')
            ->and($html)->toContain('class="card"');
    });

    test('styles the HTML that a directive prints with the colors of the theme', function () use ($render): void {
        $html = $render(
            '<p>{{var items_html}}</p>',
            ['items_html' => '<table class="items"><tbody><tr><td class="align-right">9.99</td></tr></tbody></table>'],
        );
        $border = Mage::getModel('core/design_tokens')->emailTheme((int) Mage::app()->getDefaultStoreView()->getId())->border;

        expect($html)->toMatch('/<td class="align-right" style="[^"]*border-bottom: ?1px solid ' . preg_quote($border, '/') . '[^"]*text-align: ?right/');
    });

    test('keeps the inline styles of the renderer over the CSS of the parts that directives print', function () use ($render): void {
        $html = $render('<p>Body</p>');

        expect($html)->toMatch('/<p style="margin: ?0 0 16px;/');
    });

    test('renders a layout directive whose variable the template does not have, as the admin preview does', function () use ($render): void {
        $html = $render('<p>Before</p><p>{{layout handle="sales_email_order_items" order=$order}}</p><p>After</p>');

        expect($html)->toContain('Before</p>')
            ->and($html)->toContain('After</p>');
    });

    test('puts the default header above the content and the default footer below it', function () use ($render): void {
        $store = Mage::app()->getDefaultStoreView();
        $html = $render('<p>Body</p>');

        expect($html)->toMatch('/<a href="[^"]+" style="[^"]*text-decoration: ?none;?"><img src="[^"{]+" alt="[^"{]*" width="165"/')
            ->and(strpos($html, '<img src='))->toBeLessThan(strpos($html, '>Body</p>'))
            ->and(strrpos($html, '>' . htmlspecialchars((string) $store->getFrontendName()) . '</strong>'))->toBeGreaterThan(strpos($html, '>Body</p>'))
            ->and($html)->toContain('href="mailto:')
            ->and($html)->not->toContain('{{');
    });

    test('takes the width and the height of the logo from the config', function () use ($render): void {
        $store = Mage::app()->getDefaultStoreView();
        $paths = [Mage_Core_Model_Email_Template_Abstract::XML_PATH_DESIGN_EMAIL_LOGO_WIDTH, Mage_Core_Model_Email_Template_Abstract::XML_PATH_DESIGN_EMAIL_LOGO_HEIGHT];
        $defaults = array_map(fn(string $path): array|false|string|null => Mage::getStoreConfig($path, $store), $paths);

        try {
            $store->setConfig($paths[0], '200');
            $store->setConfig($paths[1], '60');
            expect($render('<p>Body</p>'))->toMatch('/<img src="[^"]+" alt="[^"]*" width="200" height="60"/');
        } finally {
            $store->setConfig($paths[0], $defaults[0]);
            $store->setConfig($paths[1], $defaults[1]);
        }
    });

    $withHeaderTemplate = function (string $content, callable $check): void {
        $store = Mage::app()->getDefaultStoreView();
        $path = sprintf(Mage_Core_Model_Email_Template_Abstract::XML_PATH_DESIGN_EMAIL_BUILDER_PART, Mage_Core_Model_Email_Template_Abstract::BUILDER_HEADER);
        $template = Mage::getModel('core/email_template')
            ->setTemplateCode('Pest email header')
            ->setTemplateSubject('Header')
            ->setTemplateType(Mage_Core_Model_Template::TYPE_BUILDER)
            ->setTemplateText($content)
            ->save();
        $default = Mage::getStoreConfig($path, $store);

        try {
            $store->setConfig($path, (string) $template->getId());
            $check($template);
        } finally {
            $store->setConfig($path, $default);
            if ($template->getId()) {
                $template->delete();
            }
        }
    };

    test('uses the email template that the config selects for the header, and the default when the template is gone', function () use ($render, $withHeaderTemplate): void {
        $withHeaderTemplate('<h2>Template Header</h2>', function (Mage_Core_Model_Email_Template $template) use ($render): void {
            $selected = $render('<p>Body</p>');
            $template->delete();
            $deleted = $render('<p>Body</p>');

            expect(strpos($selected, 'Template Header</h2>'))->toBeLessThan(strpos($selected, '>Body</p>'))
                ->and($selected)->not->toContain('<img src=')
                ->and($deleted)->not->toContain('Template Header')
                ->and($deleted)->toContain('<img src=');
        });
    });

    test('leaves the header row out when the email template of the header is empty', function () use ($render, $withHeaderTemplate): void {
        $withHeaderTemplate('<p></p>', function () use ($render): void {
            $html = $render('<p>Body</p>');

            expect($html)->not->toContain('<img src=')
                ->and($html)->toContain('>Body</p>');
        });
    });

    test('shows a template of a frame part in its place, around a sample content', function (string $part, string $before, string $after): void {
        $template = Mage::getModel('core/email_template')
            ->setDesignConfig(['area' => 'frontend', 'store' => (int) Mage::app()->getDefaultStoreView()->getId()])
            ->setTemplateType(Mage_Core_Model_Template::TYPE_BUILDER)
            ->setTemplateText('<p>Draft Part</p>')
            ->setOrigTemplateCode(sprintf(Mage_Core_Model_Email_Template_Abstract::BUILDER_PART_TEMPLATE_CODE, $part));
        $html = $template->getProcessedTemplate(['store' => Mage::app()->getDefaultStoreView()]);

        expect(substr_count($html, 'Draft Part'))->toBe(1)
            ->and(strpos($html, $before))->toBeLessThan(strpos($html, $after));
    })->with([
        'header' => [Mage_Core_Model_Email_Template_Abstract::BUILDER_HEADER, 'Draft Part', 'The content of the email shows here.'],
        'footer' => [Mage_Core_Model_Email_Template_Abstract::BUILDER_FOOTER, 'The content of the email shows here.', 'Draft Part'],
        'newsletter footer' => [Mage_Core_Model_Email_Template_Abstract::BUILDER_NEWSLETTER_FOOTER, 'The content of the email shows here.', 'Draft Part'],
    ]);

    test('refuses to send a template of a frame part as an email', function (?string $origCode, bool $expected): void {
        $template = Mage::getModel('core/email_template')
            ->setTemplateType(Mage_Core_Model_Template::TYPE_BUILDER)
            ->setTemplateSubject('Subject')
            ->setTemplateText('<p>Text</p>')
            ->setOrigTemplateCode($origCode)
            ->setSenderName('Store')
            ->setSenderEmail('store@example.com');

        expect($template->isValidForSend())->toBe($expected);
    })->with([
        'header' => ['design_email_builder_header', false],
        'newsletter footer' => ['design_email_builder_newsletter_footer', false],
        'order email' => ['sales_email_order_template', true],
        'new template' => [null, true],
    ]);

    test('lists a template of a frame part only in the config field of that part', function (): void {
        $template = Mage::getModel('core/email_template')
            ->setTemplateCode('Pest email footer')
            ->setTemplateSubject('Footer')
            ->setTemplateType(Mage_Core_Model_Template::TYPE_BUILDER)
            ->setTemplateText('<p>Footer</p>')
            ->setOrigTemplateCode('design_email_builder_footer')
            ->save();
        Mage::unregister('config_system_email_template');
        $values = fn(string $path): array => array_map(strval(...), array_column(
            Mage::getModel('adminhtml/system_config_source_email_template')->setPath($path)->toOptionArray(),
            'value',
        ));

        try {
            expect($values('design/email/builder_footer'))->toContain((string) $template->getId())
                ->and($values('design/email/builder_header'))->not->toContain((string) $template->getId())
                ->and($values('sales_email/order/template'))->not->toContain((string) $template->getId());
        } finally {
            Mage::unregister('config_system_email_template');
            $template->delete();
        }
    });

    test('takes the type of a default template from the type header of its file', function (): void {
        $template = Mage::getModel('core/email_template')->loadDefault('sales_email_order_template', 'en_US');

        expect($template->isBuilder())->toBeTrue()
            ->and($template->getTemplateText())->not->toContain('<!--@type');
    });

    test('takes the builder type of a default template from the config', function (): void {
        $config = Mage::getConfig();
        $config->setNode('global/template/email/pest_builder_default/label', 'Pest builder', true);
        $config->setNode('global/template/email/pest_builder_default/file', 'account_new.html', true);
        $config->setNode('global/template/email/pest_builder_default/type', 'builder', true);
        $property = new ReflectionProperty(Mage_Core_Model_Email_Template::class, '_defaultTemplates');
        $property->setValue(null, null);

        try {
            $template = Mage::getModel('core/email_template')->loadDefault('pest_builder_default', 'en_US');
            expect($template->isBuilder())->toBeTrue()
                ->and($template->isPlain())->toBeFalse();
        } finally {
            $property->setValue(null, null);
        }
    });

    test('renders a builder template that another template includes without the frame', function () use ($render): void {
        $config = Mage::getConfig();
        $config->setNode('global/template/email/pest_builder_part/label', 'Pest part', true);
        $config->setNode('global/template/email/pest_builder_part/file', 'account_new.html', true);
        $config->setNode('global/template/email/pest_builder_part/type', 'builder', true);
        $property = new ReflectionProperty(Mage_Core_Model_Email_Template::class, '_defaultTemplates');
        $property->setValue(null, null);
        $store = Mage::app()->getDefaultStoreView();
        $store->setConfig('pest/email/part', 'pest_builder_part');

        try {
            $html = $render('<p>Before</p><p>{{template config_path="pest/email/part"}}</p>');
            expect(substr_count($html, '<!DOCTYPE html>'))->toBe(1)
                ->and(substr_count($html, '</body>'))->toBe(1)
                ->and($html)->toContain('>Before</p>')
                ->and($html)->toContain('Thank you for creating an account');
        } finally {
            $store->setConfig('pest/email/part', null);
            $property->setValue(null, null);
        }
    });
});

describe('The blocks of the email builder', function (): void {
    test('give the editor only the column layouts that the renderer can lay out', function (): void {
        $presets = Mage::getSingleton('core/email_builder')->getEditorConfig()['sections']['columns'];

        expect($presets)->not->toBeEmpty();
        foreach ($presets as $preset) {
            expect(Maho\Email\Block\Columns::LAYOUTS)->toHaveKey($preset);
        }
    });

    test('render a block that a module adds to the config', function (): void {
        $config = Mage::getConfig();
        $config->setNode('global/email_builder/blocks/pest/data_type', 'pest-block', true);
        $config->setNode('global/email_builder/blocks/pest/renderer', PestEmailBuilderBlock::class, true);

        try {
            $template = Mage::getModel('core/email_template')
                ->setTemplateType(Mage_Core_Model_Template::TYPE_BUILDER)
                ->setTemplateText('<div data-type="pest-block"><p>Inside</p></div>');
            expect($template->getProcessedTemplate())->toMatch('#<div class="pest-block"><p [^>]*>Inside</p></div>#');
        } finally {
            unset($config->getNode('global/email_builder/blocks')->pest);
        }
    });
});
