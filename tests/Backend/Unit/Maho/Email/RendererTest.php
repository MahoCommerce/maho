<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\Email\Block\BentoGrid;
use Maho\Email\Block\Columns;
use Maho\Email\BlockRenderer;
use Maho\Email\Renderer;
use Maho\Email\Theme;

describe(Renderer::class, function (): void {
    beforeEach(function (): void {
        $this->theme = Theme::fromVariables(['--color-primary' => '#0b6d9f', '--color-primary-content' => '#f4faff']);
        $this->blocks = ['maho-columns' => new Columns(), 'maho-bento-grid' => new BentoGrid()];
        $this->renderer = new Renderer($this->theme, [], $this->blocks);
    });

    test('a block of the page builder renders with the renderer of its data-type', function (): void {
        $badge = new class implements BlockRenderer {
            public function render(Dom\Element $element, array $context, Renderer $renderer): string
            {
                return '<div style="color:' . $renderer->theme->primary . '">' . $renderer->renderBlocks($element->childNodes, $context) . '</div>';
            }
        };
        $renderer = new Renderer($this->theme, [], ['pest-badge' => $badge]);

        $html = $renderer->renderContent('<p>Before</p><span data-type="pest-badge"><p>Inside</p></span>');

        expect($html)->toContain('>Before</p><div style="color:#0b6d9f"><p ')
            ->and($html)->toContain('>Inside</p></div>');
    });

    test('a block with no renderer renders its content', function (): void {
        $html = (new Renderer($this->theme))->renderContent(
            '<div data-type="maho-columns"><div data-type="maho-column"><p>A</p></div></div>',
        );

        expect($html)->toContain('>A</p>')->and($html)->not->toContain('class="stack"');
    });

    test('a bento grid renders its cells one under the other', function (): void {
        $html = $this->renderer->renderContent(
            '<div data-type="maho-bento-grid"><div data-background="primary"><p>A</p></div><div><p>B</p></div></div>',
        );

        expect($html)->toContain('bgcolor="#0b6d9f"')
            ->and($html)->toContain('>B</p>')
            ->and($html)->not->toContain('class="stack"');
    });

    test('a paragraph gets the font and the text color of the theme', function (): void {
        $html = $this->renderer->renderContent('<p>Hello</p>');

        expect($html)->toContain('<p style="margin:0 0 16px;font-family:' . $this->theme->fontBody)
            ->and($html)->toContain('color:' . $this->theme->text)
            ->and($html)->toContain('>Hello</p>');
    });

    test('a directive in an attribute stays as the template filter expects it', function (): void {
        $html = $this->renderer->renderContent('<p><a href="{{store url="customer/account/"}}">Account</a></p>');

        expect($html)->toContain('<a href="{{store url="customer/account/"}}"');
    });

    test('a directive in the text stays as it is', function (): void {
        expect($this->renderer->renderContent('<p>Hi {{var customer.name}} &amp; co</p>'))
            ->toContain('>Hi {{var customer.name}} &amp; co</p>');
    });

    test('a paragraph that holds only a block directive renders without its paragraph', function (): void {
        $html = $this->renderer->renderContent('<p>{{layout handle="sales_email_order_items" order=$order}}</p>');

        expect(trim($html))->toBe('{{layout handle="sales_email_order_items" order=$order}}');
    });

    test('a block directive outside a paragraph renders without a paragraph', function (): void {
        $html = $this->renderer->renderContent('<p>Intro</p>{{block type="core/template" template="email/x.phtml"}}');

        expect($html)->toEndWith("{{block type=\"core/template\" template=\"email/x.phtml\"}}\n")
            ->and($html)->not->toContain('<p style="margin:0 0 16px;font-family:' . $this->theme->fontBody . ';font-size:16px;line-height:1.6;color:' . $this->theme->text . ';">{{block');
    });

    test('a condition around blocks keeps the blocks between its directives', function (): void {
        $html = $this->renderer->renderContent('<p>{{depend order.getIsNotVirtual()}}</p><p>Ships soon</p><p>{{/depend}}</p>');

        expect($html)->toMatch('/^\{\{depend order\.getIsNotVirtual\(\)\}\}\n<p [^>]+>Ships soon<\/p>\{\{\/depend\}\}\n$/');
    });

    test('a variable outside a paragraph renders without a paragraph, because the editor shows it as a block', function (): void {
        expect($this->renderer->renderContent('<h4>Payment</h4>{{var payment_html}}'))
            ->toEndWith("</h4>{{var payment_html}}\n");
    });

    test('a variable alone in a paragraph stays in its paragraph', function (): void {
        expect($this->renderer->renderContent('<p>{{var order.increment_id}}</p>'))
            ->toContain('>{{var order.increment_id}}</p>');
    });

    test('a button renders as a table cell with the colors of the theme', function (): void {
        $html = $this->renderer->renderContent('<p style="text-align: center"><a class="btn btn-primary" href="https://example.com/">Shop</a></p>');

        expect($html)->toContain('<td align="center" style="padding:4px 0 20px">')
            ->and($html)->toContain('bgcolor="#0b6d9f"')
            ->and($html)->toContain('color:#f4faff')
            ->and($html)->toContain('border-radius:' . $this->theme->buttonRadius . 'px')
            ->and($html)->toContain('<a href="https://example.com/" style="display:block;padding:12px 24px;');
    });

    test('an outline button has a border and no background', function (): void {
        $html = $this->renderer->renderContent('<p><a class="btn btn-primary btn-outline" href="#">Shop</a></p>');

        expect($html)->toContain('border:1px solid #0b6d9f')
            ->and($html)->not->toContain('bgcolor="#0b6d9f"');
    });

    test('columns render as table cells that stack on a phone', function (): void {
        $html = $this->renderer->renderContent(
            '<div data-type="maho-columns" data-preset="sidebar-left"><div data-type="maho-column"><p>A</p></div>'
            . '<div data-type="maho-column"><p>B</p></div></div>',
        );

        expect($html)->toContain('<td class="stack" width="33.33%" valign="top"')
            ->and($html)->toContain('<td class="stack" width="66.67%" valign="top"');
    });

    test('three equal columns get the same content width', function (): void {
        $html = $this->renderer->renderContent(
            '<div data-type="maho-columns" data-preset="3-equal"><div data-type="maho-column"><p>A</p></div>'
            . '<div data-type="maho-column"><p>B</p></div><div data-type="maho-column"><p>C</p></div></div>',
        );

        expect($html)->toContain('width:33.33%;padding:0 11px 0 0px;')
            ->and($html)->toContain('width:33.33%;padding:0 5px 0 5px;')
            ->and($html)->toContain('width:33.33%;padding:0 0px 0 11px;');
    });

    test('a custom column layout takes its widths from its fr values', function (): void {
        $html = $this->renderer->renderContent(
            '<div data-type="maho-columns" data-preset="custom" style="grid-template-columns: 3fr 1fr">'
            . '<div data-type="maho-column"><p>A</p></div><div data-type="maho-column"><p>B</p></div></div>',
        );

        expect($html)->toContain('width="75%"')->and($html)->toContain('width="25%"');
    });

    test('a block with a background renders in a colored box', function (): void {
        $html = $this->renderer->renderContent(
            '<div data-type="maho-columns" data-preset="2-equal"><div data-type="maho-column" data-background="primary"><p>A</p></div>'
            . '<div data-type="maho-column"><p>B</p></div></div>',
        );

        expect($html)->toContain('bgcolor="#0b6d9f"')
            ->and($html)->toContain('color:#f4faff;">A</p>');
    });

    test('an image is never wider than the space it is in', function (): void {
        $html = $this->renderer->renderContent('<p><img src="{{media url="wysiwyg/a.jpg"}}" alt="A" width="1200"></p>');

        expect($html)->toContain('<img src="{{media url="wysiwyg/a.jpg"}}" alt="A" width="' . (Theme::WIDTH - 64) . '"');
    });

    test('a linked image keeps its link', function (): void {
        $html = $this->renderer->renderContent('<p><a href="https://example.com/"><img src="a.jpg" alt="A"></a></p>');

        expect($html)->toContain('<a href="https://example.com/" style="text-decoration:none"><img src="a.jpg"');
    });

    test('a script and a form are dropped', function (): void {
        $html = $this->renderer->renderContent('<p>Text<script>alert(1)</script></p><form><input name="x"></form><script>alert(2)</script>');

        expect($html)->not->toContain('script')
            ->and($html)->not->toContain('alert')
            ->and($html)->not->toContain('<form')
            ->and($html)->not->toContain('<input');
    });

    test('a list keeps its items and its nested lists', function (): void {
        $html = $this->renderer->renderContent('<ul><li><p>One</p></li><li><p>Two</p><ol><li><p>Inner</p></li></ol></li></ul>');

        expect($html)->toContain('<li style="margin:0 0 8px">One</li>')
            ->and($html)->toContain('Two<br><ol style="margin:8px 0 0;');

        $footer = $this->renderer->render('<p>x</p>', 'en', '', '<ul><li><p>Two</p><ol><li><p>Inner</p></li></ol></li></ul>');
        expect($footer)->toContain('Two<br><ol style="margin:8px 0 0;');
    });

    test('a table keeps its cells and marks its header cells', function (): void {
        $html = $this->renderer->renderContent('<table><tbody><tr><th colspan="2"><p>Head</p></th></tr><tr><td><p>a</p></td><td><p>b</p></td></tr></tbody></table>');

        expect($html)->toContain('<th colspan="2" align="left" bgcolor="' . $this->theme->mutedSurface . '"')
            ->and($html)->toContain('>Head</th>')
            ->and($html)->toContain('>b</td>');
    });

    test('a heading takes the heading font and its alignment', function (): void {
        $html = $this->renderer->renderContent('<h2 style="text-align: center">Title</h2>');

        expect($html)->toContain('<h2 style="margin:0 0 12px;font-family:' . $this->theme->fontHeading . ';font-size:22px;')
            ->and($html)->toContain('text-align:center;">Title</h2>');
    });

    test('the document puts the header above the card and the footer below it', function (): void {
        $html = $this->renderer->render(
            '<p>Body</p>',
            'de-DE',
            '<p style="text-align: center"><img src="{{var logo_url}}" alt="Logo" width="165"></p>',
            '<p>{{depend store_email}}</p><p>{{var store_email}}</p><p>{{/depend}}</p>',
        );

        expect($html)->toStartWith('<!DOCTYPE html>')
            ->and($html)->toContain('<html lang="de-DE"')
            ->and($html)->toContain('@media (max-width:620px){.stack{')
            ->and(strpos($html, 'src="{{var logo_url}}"'))->toBeLessThan(strpos($html, 'class="card"'))
            ->and(strpos($html, '>Body</p>'))->toBeGreaterThan(strpos($html, 'class="card"'))
            ->and(strpos($html, '{{depend store_email}}'))->toBeGreaterThan(strpos($html, '>Body</p>'));
    });

    test('the footer has smaller text in the footer color, and the content keeps its size', function (): void {
        $html = $this->renderer->render('<p>Body</p>', 'en', '', '<p>Store <a href="mailto:a@example.com">a@example.com</a></p><ul><li><p>One</p></li></ul>');

        expect($html)->toContain('font-size:13px;line-height:1.6;color:' . $this->theme->footerText . ';">Store ')
            ->and($html)->toContain('<a href="mailto:a@example.com" style="color:' . $this->theme->footerText)
            ->and($html)->toMatch('/<ul style="margin:0 0 4px;[^"]*font-size:13px;/')
            ->and($html)->toContain('<p style="margin:0 0 16px;font-family:' . $this->theme->fontBody . ';font-size:16px;line-height:1.6;color:' . $this->theme->text . ';">Body</p>');
    });

    test('an empty header or footer leaves its row out', function (): void {
        $html = $this->renderer->render('<p>Body</p>', 'en', ' ', '<p></p>');

        expect(substr_count($html, '<tr>'))->toBe(substr_count($this->renderer->render('<p>Body</p>'), '<tr>'))
            ->and($html)->not->toContain('font-size:13px');
    });

    test('the document loads the font stylesheets of the theme, except in Outlook', function (): void {
        $renderer = new Renderer($this->theme, ['https://fonts.example.com/css?family=A&b=1', 'ftp://fonts.example.com/x.css'], $this->blocks);
        $html = $renderer->render('<p>x</p>');

        expect($html)->toContain('<!--[if !mso]><!--><link rel="stylesheet" href="https://fonts.example.com/css?family=A&amp;b=1"><!--<![endif]-->')
            ->and($html)->not->toContain('ftp:');
    });

    test('the document sets colors with background-color and no outline, which Outlook supports', function (): void {
        $html = $this->renderer->render(
            '<p><img src="https://example.com/a.png" alt="A"></p><p><a class="btn btn-primary" href="#">Shop</a></p>'
            . '<div data-type="maho-columns" data-preset="2-equal" data-background="muted"><div data-type="maho-column"><p>A</p></div>'
            . '<div data-type="maho-column"><p>B</p></div></div><hr><table><tr><th>H</th></tr><tr><td>C</td></tr></table>',
            'en',
            '',
            '<p>Footer</p>',
        );

        expect($html)->toContain('background-color:' . $this->theme->pageBackground)
            ->and($html)->toContain('background-color:' . $this->theme->surface)
            ->and($html)->not->toMatch('/[;"\s]background:/')
            ->and($html)->not->toContain('outline:');
    });

    test('a language that is not a language code is replaced', function (): void {
        expect($this->renderer->render('<p>x</p>', '"><script>'))->toContain('<html lang="en"');
    });

    test('the CSS for the parts that directives print uses the colors of the theme', function (): void {
        expect($this->renderer->getInlineCss())->toContain('table.items > tbody > tr > td{padding:12px 8px;border-bottom:1px solid ' . $this->theme->border);
    });

    test('a cell without a background takes the text color of its colored row', function (): void {
        $html = $this->renderer->renderContent(
            '<div data-type="maho-columns" data-preset="2-equal" data-background="primary">'
            . '<div data-type="maho-column"><p>Left</p></div><div data-type="maho-column"><p>Right</p></div></div>',
        );

        expect($html)->toContain('color:' . $this->theme->primaryContent . ';">Left</p>')
            ->and($html)->not->toContain('color:' . $this->theme->text . ';">Left</p>');
    });

    test('a link whose label is a directive keeps its link', function (): void {
        $html = $this->renderer->renderContent('<a href="{{store url="customer/account/"}}">{{var customer.name}}</a>');

        expect($html)->toContain('<a href="{{store url="customer/account/"}}"')
            ->and($html)->toContain('{{var customer.name}}</a>');
    });

    test('content with many directives renders', function (): void {
        $html = $this->renderer->renderContent('<p>' . str_repeat('{{var a}} ', 2000) . '</p><p>{{depend b}}</p>');

        expect(substr_count($html, '{{var a}}'))->toBe(2000)
            ->and($html)->toContain('{{depend b}}');
    });
});
