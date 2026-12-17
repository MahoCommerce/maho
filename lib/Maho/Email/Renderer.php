<?php

/**
 * Turns the HTML of the page builder into an email that email clients show: tables for the layout, inline styles from
 * a theme, and a frame around the content with a header and a footer that the page builder also writes.
 *
 * The template directives stay as they are, so the template filter resolves them after the render. A paragraph that
 * holds only directives that print blocks, such as {{layout}}, or that open or close a condition, such as {{depend}},
 * renders without its paragraph. So does any directive that stands outside a paragraph, such as {{var payment_html}}.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho
 */

declare(strict_types=1);

namespace Maho\Email;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

final class Renderer
{
    /** The directives that print blocks of HTML, or that open or close a condition around blocks. */
    public const array BLOCK_DIRECTIVES = ['layout', 'block', 'widget', 'template', 'depend', '/depend', 'if', 'else', '/if', 'inlinecss'];

    /** The relative widths of the columns of each layout of the page builder. */
    public const array COLUMN_LAYOUTS = [
        '2-equal' => [1, 1],
        '3-equal' => [1, 1, 1],
        '4-equal' => [1, 1, 1, 1],
        'sidebar-left' => [1, 2],
        'sidebar-right' => [2, 1],
        'wide-center' => [1, 2, 1],
    ];

    /** The class that stacks the columns on a small screen. */
    public const string STACK_CLASS = 'stack';

    private const string DIRECTIVE_PATTERN = '/\{\{.*?\}\}/s';
    private const int CARD_PADDING = 32;
    private const int FOOTER_PADDING = 24;
    private const int COLUMN_GAP = 16;
    private const array HEADING_SIZES = [1 => 28, 2 => 22, 3 => 18, 4 => 16, 5 => 14, 6 => 14];
    private const array BUTTON_COLORS = ['primary', 'secondary', 'accent', 'neutral'];
    /** The vertical padding, the horizontal padding and the font size of each button size, in px. */
    private const array BUTTON_SIZES = ['sm' => [8, 16, 13], '' => [12, 24, 15], 'lg' => [14, 28, 17], 'xl' => [16, 32, 19]];
    private const array DROPPED_TAGS = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'select', 'textarea',
        'button', 'svg', 'video', 'audio', 'canvas', 'noscript', 'template', 'link', 'meta'];
    private const array BLOCK_TAGS = ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'blockquote', 'hr', 'table', 'div',
        'section', 'article', 'header', 'footer', 'aside', 'main', 'nav', 'figure', 'figcaption', 'pre', 'details', 'summary', 'dl'];
    private const array INLINE_TAGS = ['strong' => 'strong', 'b' => 'strong', 'em' => 'em', 'i' => 'em', 'u' => 'u',
        's' => 's', 'strike' => 's', 'del' => 's', 'sub' => 'sub', 'sup' => 'sup', 'small' => 'small'];

    /** The random part of the placeholders of the content that renders. */
    private string $nonce = '';

    /** @var array<string, string> the masked directives, by placeholder */
    private array $directives = [];

    /** The font size of the text that renders, in px. The footer uses a smaller one. */
    private int $fontSize = 16;

    /** The space below a paragraph or a list of the text that renders, in px. */
    private int $blockGap = 16;

    /**
     * @param list<string> $fontStylesheets the URLs of the stylesheets that load the fonts of the theme. Clients that
     *                                      support web fonts, such as Apple Mail, load them. The others use the
     *                                      next font of the stack.
     */
    public function __construct(
        private readonly Theme $theme,
        private readonly array $fontStylesheets = [],
    ) {}

    /**
     * Render $content as a whole email document, in the frame. $header goes above the card and $footer below it. Both
     * are HTML of the page builder too, and an empty one leaves its row out.
     */
    public function render(string $content, string $language = 'en', string $header = '', string $footer = ''): string
    {
        $theme = $this->theme;
        $width = Theme::WIDTH;
        $font = $theme->fontBody;
        $body = $this->renderContent($content);
        $headerRow = $this->headerRow($header);
        $footerRow = $this->footerRow($footer);
        $language = preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})*$/i', $language) ? $language : 'en';
        $stack = self::STACK_CLASS;
        $padding = self::CARD_PADDING;
        $fonts = '';
        foreach ($this->fontStylesheets as $url) {
            if (preg_match('#^https?://[^\s"\'<>]+$#i', $url)) {
                $fonts .= '<link rel="stylesheet" href="' . $this->attribute($url) . '">';
            }
        }
        $fonts = $fonts === '' ? '' : '<!--[if !mso]><!-->' . $fonts . '<!--<![endif]-->';

        return <<<HTML
            <!DOCTYPE html>
            <html lang="{$language}" xmlns="http://www.w3.org/1999/xhtml" xmlns:o="urn:schemas-microsoft-com:office:office">
            <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <meta http-equiv="X-UA-Compatible" content="IE=edge">
            <meta name="x-apple-disable-message-reformatting">
            <meta name="color-scheme" content="light">
            <meta name="supported-color-schemes" content="light">
            <title>{{var store.getFrontendName()}}</title>
            {$fonts}
            <!--[if mso]><noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript><style>table,td,th,p,a,li,h1,h2,h3,h4,h5,h6{font-family:{$theme->fallbackFont},sans-serif!important}</style><![endif]-->
            <style>
            @media (max-width:620px){.{$stack}{display:block!important;width:100%!important;box-sizing:border-box;padding:0 0 16px!important}.card{padding:24px!important}}
            </style>
            </head>
            <body style="margin:0;padding:0;width:100%;background-color:{$theme->pageBackground};-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="{$theme->pageBackground}" style="border-collapse:collapse;background-color:{$theme->pageBackground}">
            <tr><td align="center" style="padding:32px 12px">
            <!--[if mso]><table role="presentation" width="{$width}" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate;max-width:{$width}px;margin:0 auto">
            {$headerRow}
            <tr><td class="card" bgcolor="{$theme->surface}" style="padding:{$padding}px;background-color:{$theme->surface};border-radius:{$theme->boxRadius}px;font-family:{$font};font-size:16px;line-height:1.6;color:{$theme->text}">
            {$body}
            </td></tr>
            {$footerRow}
            </table>
            <!--[if mso]></td></tr></table><![endif]-->
            </td></tr>
            </table>
            </body>
            </html>
            HTML;
    }

    private function headerRow(string $header): string
    {
        $context = ['width' => Theme::WIDTH] + $this->rootContext();
        $html = trim($this->renderSection($header, $context));
        return $html === '' ? '' : '<tr><td style="padding:0 0 8px">' . $html . '</td></tr>';
    }

    /**
     * The footer, in the smaller text and the colors of the footer of the theme. It gets the background of the footer
     * only when that differs from the background of the page.
     */
    private function footerRow(string $footer): string
    {
        $theme = $this->theme;
        $hasBackground = $theme->footerBackground !== $theme->pageBackground;
        $padding = $hasBackground ? self::FOOTER_PADDING : 0;
        $context = [
            'color' => $theme->footerText,
            'link' => $theme->footerText,
            'muted' => $theme->footerText,
            'width' => Theme::WIDTH - 2 * $padding,
        ];

        [$fontSize, $blockGap] = [$this->fontSize, $this->blockGap];
        [$this->fontSize, $this->blockGap] = [13, 4];
        try {
            $html = trim($this->renderSection($footer, $context));
        } finally {
            [$this->fontSize, $this->blockGap] = [$fontSize, $blockGap];
        }
        if ($html === '') {
            return '';
        }

        $style = $hasBackground
            ? "padding:{$padding}px;background-color:{$theme->footerBackground};border-radius:{$theme->boxRadius}px"
            : 'padding:24px 16px 0';
        return '<tr><td style="' . $style . ';font-family:' . $theme->fontBody . ';font-size:13px;line-height:1.6;color:'
            . $theme->footerText . '">' . $html . '</td></tr>';
    }

    /**
     * Render $content as the blocks that go inside the card of the frame.
     */
    public function renderContent(string $content): string
    {
        return $this->renderSection($content, $this->rootContext());
    }

    /**
     * @param array{color: string, link: string, muted: string, width: int} $context
     */
    private function renderSection(string $content, array $context): string
    {
        $this->directives = [];
        $this->nonce = $nonce = bin2hex(random_bytes(4));
        $masked = (string) preg_replace_callback(self::DIRECTIVE_PATTERN, function (array $match) use ($nonce): string {
            $placeholder = 'mahodirective' . $nonce . count($this->directives) . 'x';
            $this->directives[$placeholder] = $match[0];
            return $placeholder;
        }, $content);

        $document = HTMLDocument::createFromString(
            '<!DOCTYPE html><html><body>' . $masked . '</body></html>',
            LIBXML_NOERROR,
            'UTF-8',
        );
        $html = $document->body === null ? '' : $this->blocks($document->body->childNodes, $context);

        return strtr($html, $this->directives);
    }

    /**
     * The CSS for the HTML that directives print, such as the table of the items of an order. The template inlines it
     * after the directives run.
     */
    public function getInlineCss(): string
    {
        $t = $this->theme;
        return <<<CSS
            a{color:{$t->primary}}
            table.items{width:100%;border-collapse:collapse;margin:0 0 16px}
            table.items > thead > tr > th{padding:8px;border-bottom:2px solid {$t->border};font-family:{$t->fontBody};font-size:12px;font-weight:600;line-height:1.4;text-transform:uppercase;letter-spacing:0.04em;color:{$t->mutedText};text-align:left}
            table.items > tbody > tr > td{padding:12px 8px;border-bottom:1px solid {$t->border};font-family:{$t->fontBody};font-size:14px;line-height:1.5;color:{$t->text};vertical-align:top}
            table.items > tfoot > tr > td{padding:8px 0 0}
            table.items .align-center{text-align:center}
            table.items .align-right{text-align:right}
            table.items .product-name{margin:0 0 4px;font-size:14px;font-weight:600;color:{$t->text}}
            table.items .sku{margin:0;font-size:13px;color:{$t->mutedText}}
            table.items dl{margin:4px 0 0}
            table.items dt{font-size:13px;color:{$t->text}}
            table.items dd{font-size:13px;color:{$t->mutedText}}
            table.table-totals{width:100%;border-collapse:collapse;margin:0 0 16px}
            table.table-totals table{width:100%;border-collapse:collapse}
            table.table-totals td{font-family:{$t->fontBody};font-size:14px;line-height:1.5;color:{$t->text}}
            td.padding-totals{padding:8px 0}
            CSS;
    }

    /**
     * @return array{color: string, link: string, muted: string, width: int}
     */
    private function rootContext(): array
    {
        return [
            'color' => $this->theme->text,
            'link' => $this->theme->primary,
            'muted' => $this->theme->mutedText,
            'width' => Theme::WIDTH - 2 * self::CARD_PADDING,
        ];
    }

    /**
     * Render $nodes as blocks. Inline nodes between blocks form a paragraph.
     *
     * @param iterable<Node> $nodes
     * @param array{color: string, link: string, muted: string, width: int} $context
     */
    private function blocks(iterable $nodes, array $context): string
    {
        $html = '';
        $inline = [];
        foreach ($nodes as $node) {
            if ($node instanceof Element && $this->isBlock($node)) {
                $html .= $this->paragraphOf($inline, $context, '', true);
                $inline = [];
                $html .= $this->block($node, $context);
            } elseif ($node instanceof Element || $node instanceof Text) {
                $inline[] = $node;
            }
        }
        return $html . $this->paragraphOf($inline, $context, '', true);
    }

    /**
     * @param array{color: string, link: string, muted: string, width: int} $context
     */
    private function block(Element $element, array $context): string
    {
        $tag = $element->localName;
        $type = (string) $element->getAttribute('data-type');

        return match (true) {
            $type === 'maho-columns' => $this->columns($element, $context),
            $type === 'maho-bento-grid' => $this->stackedCells($element, $context),
            $tag === 'p' => $this->paragraph($element, $context),
            (bool) preg_match('/^h[1-6]$/', $tag) => $this->heading($element, $context),
            $tag === 'ul', $tag === 'ol' => $this->listBlock($element, $context),
            $tag === 'blockquote' => $this->quote($element, $context),
            $tag === 'hr' => $this->divider(),
            $tag === 'table' => $this->table($element, $context),
            $tag === 'pre' => $this->preformatted($element, $context),
            $tag === 'img' => $this->imageBlock($element, $context, $this->alignOf($element)),
            $tag === 'a' && $this->isButton($element) => $this->buttonRow([$element], $this->alignOf($element)),
            $tag === 'summary' => $this->paragraphOf(iterator_to_array($element->childNodes), $context, 'font-weight:600;'),
            default => $this->container($element, $context),
        };
    }

    /**
     * @param array{color: string, link: string, muted: string, width: int} $context
     */
    private function container(Element $element, array $context): string
    {
        $background = $this->theme->background((string) $element->getAttribute('data-background'));
        if ($background === null) {
            return $this->blocks($element->childNodes, $context);
        }
        return $this->panel($element->childNodes, $context, $background, $context['width']);
    }

    /**
     * Render $nodes in a box with a background color.
     *
     * @param iterable<Node> $nodes
     * @param array{color: string, link: string, muted: string, width: int} $context
     * @param array{0: string, 1: string} $background
     */
    private function panel(iterable $nodes, array $context, array $background, int $width): string
    {
        [$fill, $ink] = $background;
        $padding = 24;
        $inner = ['width' => $width - 2 * $padding] + $this->onBackground($background, $context);
        $radius = $this->theme->boxRadius;
        return $this->presentationTable(
            '<tr><td bgcolor="' . $fill . '" style="padding:' . $padding . 'px ' . $padding . 'px 8px;background-color:' . $fill
            . ';border-radius:' . $radius . 'px;color:' . $ink . '">' . $this->blocks($nodes, $inner) . '</td></tr>',
            'margin:0 0 16px',
        );
    }

    /**
     * $context with the text, link and muted colors that read on $background.
     *
     * @param array{0: string, 1: string} $background
     * @param array{color: string, link: string, muted: string, width: int} $context
     * @return array{color: string, link: string, muted: string, width: int}
     */
    private function onBackground(array $background, array $context): array
    {
        [$fill, $ink] = $background;
        return ['color' => $ink, 'link' => $ink, 'muted' => Theme::mix($ink, $fill, 0.75)] + $context;
    }

    /**
     * @param array{color: string, link: string, muted: string, width: int} $context
     */
    private function columns(Element $element, array $context): string
    {
        $cells = [];
        foreach ($element->children as $child) {
            if ($child->getAttribute('data-type') === 'maho-column') {
                $cells[] = $child;
            }
        }
        if ($cells === []) {
            return '';
        }
        $weights = $this->columnWeights($element, count($cells));
        $total = array_sum($weights);
        $background = $this->theme->background((string) $element->getAttribute('data-background'));
        $width = $background === null ? $context['width'] : $context['width'] - 48;
        // A cell without its own background reads on the background of the row
        $rowContext = $background === null ? $context : $this->onBackground($background, $context);

        $row = '';
        $last = count($cells) - 1;
        foreach ($cells as $index => $cell) {
            $percent = round(100 * $weights[$index] / $total, 2);
            $cellWidth = (int) floor(($width - self::COLUMN_GAP * $last) * $weights[$index] / $total);
            // Each cell takes the same share of the gaps, so that equal columns get equal content widths
            $left = (int) round(self::COLUMN_GAP * $index / count($cells));
            $right = (int) round(self::COLUMN_GAP * ($last - $index) / count($cells));
            $cellBackground = $this->theme->background((string) $cell->getAttribute('data-background'));
            $content = $cellBackground === null
                ? $this->blocks($cell->childNodes, ['width' => $cellWidth] + $rowContext)
                : $this->panel($cell->childNodes, $rowContext, $cellBackground, $cellWidth);
            $row .= '<td class="' . self::STACK_CLASS . '" width="' . $percent . '%" valign="top" style="width:' . $percent
                . '%;padding:0 ' . $right . 'px 0 ' . $left . 'px;vertical-align:top">' . $content . '</td>';
        }
        $table = $this->presentationTable('<tr>' . $row . '</tr>', 'margin:0 0 8px');
        return $background === null ? $table : $this->wrapPanel($table, $background);
    }

    /**
     * @param array{0: string, 1: string} $background
     */
    private function wrapPanel(string $html, array $background): string
    {
        [$fill, $ink] = $background;
        return $this->presentationTable(
            '<tr><td bgcolor="' . $fill . '" style="padding:24px 24px 8px;background-color:' . $fill . ';border-radius:'
            . $this->theme->boxRadius . 'px;color:' . $ink . '">' . $html . '</td></tr>',
            'margin:0 0 16px',
        );
    }

    /**
     * The relative widths of the columns of $element: from its layout, or from the fr values of a custom layout.
     *
     * @return list<float>
     */
    private function columnWeights(Element $element, int $count): array
    {
        $weights = self::COLUMN_LAYOUTS[(string) $element->getAttribute('data-preset')] ?? [];
        if (preg_match('/grid-template-columns:\s*([^;]+)/', (string) $element->getAttribute('style'), $match)) {
            preg_match_all('/([\d.]+)fr/', $match[1], $fractions);
            $weights = array_map(floatval(...), $fractions[1]);
        }
        $weights = array_values(array_map(floatval(...), $weights));
        if (count($weights) !== $count || min($weights) <= 0) {
            return array_fill(0, $count, 1.0);
        }
        return $weights;
    }

    /**
     * Render the cells of a bento grid one under the other.
     *
     * @param array{color: string, link: string, muted: string, width: int} $context
     */
    private function stackedCells(Element $element, array $context): string
    {
        $html = '';
        foreach ($element->children as $cell) {
            $html .= $this->container($cell, $context);
        }
        return $html;
    }

    /**
     * @param array{color: string, link: string, muted: string, width: int} $context
     */
    private function paragraph(Element $element, array $context): string
    {
        $nodes = iterator_to_array($element->childNodes);
        $buttons = $this->buttonsOnly($nodes);
        if ($buttons !== null) {
            return $buttons === [] ? '' : $this->buttonRow($buttons, $this->alignOf($element));
        }
        $images = $this->imagesOnly($nodes);
        if ($images !== null) {
            $html = '';
            foreach ($images as $image) {
                $html .= $this->imageBlock($image, $context, $this->alignOf($element));
            }
            return $html;
        }
        return $this->paragraphOf($nodes, $context, $this->textAlign($element));
    }

    /**
     * @param list<Node> $nodes
     * @param array{color: string, link: string, muted: string, width: int} $context
     */
    private function paragraphOf(array $nodes, array $context, string $style, bool $isBare = false): string
    {
        $directives = $this->blockDirectivesOf($nodes, $isBare);
        if ($directives !== null) {
            return implode("\n", $directives) . "\n";
        }
        $content = trim($this->inline($nodes, $context));
        if ($content === '') {
            return '';
        }
        return '<p style="margin:0 0 ' . $this->blockGap . 'px;font-family:' . $this->theme->fontBody . ';font-size:' . $this->fontSize . 'px;line-height:1.6;color:'
            . $context['color'] . ';' . $style . '">' . $content . '</p>';
    }

    /**
     * @param array{color: string, link: string, muted: string, width: int} $context
     */
    private function heading(Element $element, array $context): string
    {
        $level = (int) substr($element->localName, 1);
        $size = self::HEADING_SIZES[$level];
        $content = trim($this->inline(iterator_to_array($element->childNodes), $context));
        if ($content === '') {
            return '';
        }
        $t = $this->theme;
        return '<h' . $level . ' style="margin:0 0 12px;font-family:' . $t->fontHeading . ';font-size:' . $size
            . 'px;line-height:1.25;font-weight:' . $t->headingWeight . ';letter-spacing:' . $t->headingTracking . ';color:'
            . $context['color'] . ';' . $this->textAlign($element) . '">' . $content . '</h' . $level . '>';
    }

    /**
     * @param array{color: string, link: string, muted: string, width: int} $context
     */
    private function listBlock(Element $element, array $context): string
    {
        $tag = $element->localName;
        $items = '';
        foreach ($element->children as $item) {
            if ($item->localName !== 'li') {
                continue;
            }
            $items .= '<li style="margin:0 0 8px">' . $this->listItem($item, $context) . '</li>';
        }
        if ($items === '') {
            return '';
        }
        return '<' . $tag . ' style="margin:0 0 ' . $this->blockGap . 'px;padding:0 0 0 24px;font-family:' . $this->theme->fontBody
            . ';font-size:' . $this->fontSize . 'px;line-height:1.6;color:' . $context['color'] . '">' . $items . '</' . $tag . '>';
    }

    /**
     * The content of a list item: its paragraphs as lines, and its nested lists.
     *
     * @param array{color: string, link: string, muted: string, width: int} $context
     */
    private function listItem(Element $item, array $context): string
    {
        $parts = [];
        $inline = [];
        foreach ($item->childNodes as $node) {
            if ($node instanceof Element && in_array($node->localName, ['ul', 'ol'], true)) {
                $parts[] = trim($this->inline($inline, $context));
                $inline = [];
                $parts[] = str_replace('margin:0 0 16px;', 'margin:8px 0 0;', $this->listBlock($node, $context));
            } elseif ($node instanceof Element && $node->localName === 'p') {
                if ($inline !== []) {
                    $parts[] = trim($this->inline($inline, $context));
                    $inline = [];
                }
                $parts[] = trim($this->inline(iterator_to_array($node->childNodes), $context));
            } else {
                $inline[] = $node;
            }
        }
        $parts[] = trim($this->inline($inline, $context));
        return implode('<br>', array_filter($parts, static fn(string $part): bool => $part !== ''));
    }

    /**
     * @param array{color: string, link: string, muted: string, width: int} $context
     */
    private function quote(Element $element, array $context): string
    {
        $inner = ['color' => $context['muted'], 'width' => $context['width'] - 20] + $context;
        return '<blockquote style="margin:0 0 16px;padding:0 0 0 16px;border-left:4px solid ' . $this->theme->border
            . ';color:' . $context['muted'] . '">' . $this->blocks($element->childNodes, $inner) . '</blockquote>';
    }

    private function divider(): string
    {
        return $this->presentationTable(
            '<tr><td style="padding:8px 0 24px"><div style="height:1px;line-height:1px;font-size:1px;background-color:'
            . $this->theme->border . '">&nbsp;</div></td></tr>',
        );
    }

    /**
     * @param array{color: string, link: string, muted: string, width: int} $context
     */
    private function table(Element $element, array $context): string
    {
        $t = $this->theme;
        $rows = '';
        foreach ($element->getElementsByTagName('tr') as $row) {
            $cells = '';
            foreach ($row->children as $cell) {
                $isHeader = $cell->localName === 'th';
                if (!$isHeader && $cell->localName !== 'td') {
                    continue;
                }
                $span = '';
                foreach (['colspan', 'rowspan'] as $attribute) {
                    $value = (int) $cell->getAttribute($attribute);
                    $span .= $value > 1 ? ' ' . $attribute . '="' . $value . '"' : '';
                }
                $style = 'padding:8px 12px;border:1px solid ' . $t->border . ';font-family:' . $t->fontBody
                    . ';font-size:14px;line-height:1.5;color:' . $context['color'] . ';text-align:left;vertical-align:top;'
                    . ($isHeader ? 'background-color:' . $t->mutedSurface . ';font-weight:600;' : '');
                $content = $this->listItem($cell, $context);
                $tag = $isHeader ? 'th' : 'td';
                $cells .= '<' . $tag . $span . ' align="left"' . ($isHeader ? ' bgcolor="' . $t->mutedSurface . '"' : '')
                    . ' style="' . $style . '">' . ($content === '' ? '&nbsp;' : $content) . '</' . $tag . '>';
            }
            $rows .= $cells === '' ? '' : '<tr>' . $cells . '</tr>';
        }
        if ($rows === '') {
            return '';
        }
        return '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;margin:0 0 16px">'
            . $rows . '</table>';
    }

    /**
     * @param array{color: string, link: string, muted: string, width: int} $context
     */
    private function preformatted(Element $element, array $context): string
    {
        return '<pre style="margin:0 0 16px;padding:12px 16px;background-color:' . $this->theme->mutedSurface . ';border-radius:'
            . min(8, $this->theme->boxRadius) . 'px;font-family:Menlo,Consolas,\'Courier New\',monospace;font-size:13px;line-height:1.5;color:'
            . $context['color'] . ';white-space:pre-wrap;word-break:break-word">'
            . $this->escape($element->textContent ?? '') . '</pre>';
    }

    /**
     * @param array{color: string, link: string, muted: string, width: int} $context
     */
    private function imageBlock(Element $image, array $context, string $align): string
    {
        $link = $image->parentElement?->localName === 'a' ? $image->parentElement : null;
        $html = $this->image($image, $context['width'], 'display:block;');
        if ($link !== null) {
            $html = '<a href="' . $this->attribute($link->getAttribute('href')) . '" style="text-decoration:none">' . $html . '</a>';
        }
        return $this->presentationTable(
            '<tr><td align="' . $align . '" style="padding:0 0 16px">' . $html . '</td></tr>',
        );
    }

    private function image(Element $image, int $maxWidth, string $display): string
    {
        $width = (int) $image->getAttribute('width');
        if (preg_match('/(?:^|;)\s*width:\s*(\d+)px/', (string) $image->getAttribute('style'), $match)) {
            $width = (int) $match[1];
        }
        $width = $width > 0 ? min($width, $maxWidth) : 0;
        $html = '<img src="' . $this->attribute($image->getAttribute('src')) . '" alt="' . $this->attribute($image->getAttribute('alt')) . '"';
        if ($width > 0) {
            $html .= ' width="' . $width . '"';
        }
        return $html . ' style="' . $display . 'border:0;text-decoration:none;height:auto;max-width:100%;'
            . ($width > 0 ? 'width:' . $width . 'px;' : '') . '">';
    }

    /**
     * @param list<Element> $buttons
     */
    private function buttonRow(array $buttons, string $align): string
    {
        $cells = '';
        foreach ($buttons as $index => $button) {
            $cells .= '<td style="padding:0 ' . ($index === count($buttons) - 1 ? 0 : 12) . 'px 0 0">' . $this->button($button) . '</td>';
        }
        $isBlock = count($buttons) === 1 && $buttons[0]->classList->contains('btn-block');
        $row = '<table role="presentation" cellpadding="0" cellspacing="0" border="0"' . ($isBlock ? ' width="100%"' : '')
            . ' style="border-collapse:separate' . ($isBlock ? ';width:100%' : '') . '"><tr>' . $cells . '</tr></table>';
        return $this->presentationTable('<tr><td align="' . $align . '" style="padding:4px 0 20px">' . $row . '</td></tr>');
    }

    /**
     * A button as a table cell with a link in it, so that each email client shows its background and its padding.
     */
    private function button(Element $link): string
    {
        $t = $this->theme;
        $classes = $link->classList;
        $color = 'default';
        foreach (self::BUTTON_COLORS as $name) {
            $color = $classes->contains('btn-' . $name) ? $name : $color;
        }
        $size = '';
        foreach (array_keys(self::BUTTON_SIZES) as $name) {
            $size = $name !== '' && $classes->contains('btn-' . $name) ? $name : $size;
        }
        [$fill, $ink] = $t->background($color) ?? [$t->mutedSurface, $t->text];
        [$background, $text, $border] = match (true) {
            $classes->contains('btn-outline') => ['', $color === 'default' ? $t->text : $fill, $color === 'default' ? $t->border : $fill],
            $classes->contains('btn-soft') => [Theme::mix($fill, $t->surface, 0.14), $color === 'default' ? $t->text : $fill, Theme::mix($fill, $t->surface, 0.14)],
            $classes->contains('btn-ghost'), $classes->contains('btn-link') => ['', $color === 'default' ? $t->primary : $fill, ''],
            default => [$fill, $ink, $fill],
        };
        [$paddingY, $paddingX, $fontSize] = self::BUTTON_SIZES[$size];
        $radius = $t->buttonRadius;
        $cell = 'border-radius:' . $radius . 'px;' . ($background === '' ? '' : 'background-color:' . $background . ';')
            . ($border === '' ? '' : 'border:1px solid ' . $border . ';');
        $target = $link->getAttribute('target') === '_blank' ? ' target="_blank"' : '';
        $label = trim($this->inline(iterator_to_array($link->childNodes), ['color' => $text, 'link' => $text, 'muted' => $text, 'width' => 0]));

        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:separate">'
            . '<tr><td align="center"' . ($background === '' ? '' : ' bgcolor="' . $background . '"') . ' style="' . $cell . '">'
            . '<a href="' . $this->attribute($link->getAttribute('href')) . '"' . $target . ' style="display:block;padding:'
            . $paddingY . 'px ' . $paddingX . 'px;font-family:' . $t->fontBody . ';font-size:' . $fontSize
            . 'px;font-weight:600;line-height:1.2;color:' . $text . ';text-decoration:' . ($classes->contains('btn-link') ? 'underline' : 'none')
            . ';text-transform:' . $t->buttonCase . ';letter-spacing:' . $t->buttonTracking . ';border-radius:' . $radius . 'px">'
            . $label . '</a></td></tr></table>';
    }

    /**
     * Render $nodes as the inline content of a block.
     *
     * @param iterable<Node> $nodes
     * @param array{color: string, link: string, muted: string, width: int} $context
     */
    private function inline(iterable $nodes, array $context): string
    {
        $html = '';
        foreach ($nodes as $node) {
            if ($node instanceof Text) {
                $html .= $this->escape((string) preg_replace('/\s+/', ' ', $node->data));
                continue;
            }
            if (!$node instanceof Element || in_array($node->localName, self::DROPPED_TAGS, true)) {
                continue;
            }
            $tag = $node->localName;
            $children = iterator_to_array($node->childNodes);
            $html .= match (true) {
                $tag === 'br' => '<br>',
                $tag === 'img' => $this->image($node, $context['width'], 'display:inline-block;vertical-align:middle;'),
                $tag === 'a' && $this->isButton($node) => '<a href="' . $this->attribute($node->getAttribute('href'))
                    . '" style="color:' . $context['link'] . ';font-weight:600;text-decoration:underline">' . trim($this->inline($children, $context)) . '</a>',
                $tag === 'a' => '<a href="' . $this->attribute($node->getAttribute('href')) . '"'
                    . ($node->getAttribute('target') === '_blank' ? ' target="_blank"' : '')
                    . ' style="color:' . $context['link'] . ';text-decoration:underline">' . $this->inline($children, $context) . '</a>',
                $tag === 'code' => '<code style="padding:1px 4px;background-color:' . $this->theme->mutedSurface
                    . ';border-radius:4px;font-family:Menlo,Consolas,\'Courier New\',monospace;font-size:0.9em">' . $this->inline($children, $context) . '</code>',
                isset(self::INLINE_TAGS[$tag]) => '<' . self::INLINE_TAGS[$tag] . '>' . $this->inline($children, $context) . '</' . self::INLINE_TAGS[$tag] . '>',
                default => $this->inline($children, $context),
            };
        }
        return $html;
    }

    private function isBlock(Element $element): bool
    {
        return in_array($element->localName, self::BLOCK_TAGS, true)
            || ($element->localName === 'a' && $this->isButton($element))
            || $element->localName === 'img';
    }

    private function isButton(Element $element): bool
    {
        return $element->localName === 'a' && $element->classList->contains('btn');
    }

    /**
     * The placeholders of $nodes when they hold only placeholders of block directives and spaces, or null. Outside a
     * paragraph, any directive counts: the editor saves a directive that it shows as a block there.
     *
     * @param list<Node> $nodes
     * @return list<string>|null
     */
    private function blockDirectivesOf(array $nodes, bool $isBare): ?array
    {
        $text = '';
        foreach ($nodes as $node) {
            // A link or an image around a directive is content, such as a link whose label is a variable
            if ($node instanceof Element && $this->holdsLinkOrImage($node)) {
                return null;
            }
            $text .= $node->textContent ?? '';
        }
        $placeholders = $this->placeholdersIn($text);
        if ($placeholders === [] || trim(str_replace($placeholders, '', $text)) !== '') {
            return null;
        }
        if ($isBare) {
            return $placeholders;
        }
        foreach ($placeholders as $placeholder) {
            $name = preg_match('/^\{\{\s*(\/?[a-z]+)/i', $this->directives[$placeholder], $match) ? strtolower($match[1]) : '';
            if (!in_array($name, self::BLOCK_DIRECTIVES, true)) {
                return null;
            }
        }
        return $placeholders;
    }

    private function holdsLinkOrImage(Element $element): bool
    {
        return in_array($element->localName, ['a', 'img'], true)
            || $element->getElementsByTagName('a')->length > 0
            || $element->getElementsByTagName('img')->length > 0;
    }

    /**
     * @return list<string> the placeholders in $text, in their order
     */
    private function placeholdersIn(string $text): array
    {
        if ($this->directives === [] || !preg_match_all('/mahodirective' . $this->nonce . '\d+x/', $text, $matches)) {
            return [];
        }
        return array_values(array_filter($matches[0], fn(string $placeholder): bool => isset($this->directives[$placeholder])));
    }

    /**
     * The buttons of a paragraph that holds only buttons and spaces, or null when it holds anything else.
     *
     * @param list<Node> $nodes
     * @return list<Element>|null
     */
    private function buttonsOnly(array $nodes): ?array
    {
        $buttons = [];
        foreach ($nodes as $node) {
            if ($node instanceof Element && $this->isButton($node)) {
                $buttons[] = $node;
            } elseif (!$node instanceof Text || trim($node->data) !== '') {
                return null;
            }
        }
        return $buttons === [] ? null : $buttons;
    }

    /**
     * The images of a paragraph that holds only images, linked or not, and spaces, or null when it holds anything else.
     *
     * @param list<Node> $nodes
     * @return list<Element>|null
     */
    private function imagesOnly(array $nodes): ?array
    {
        $images = [];
        foreach ($nodes as $node) {
            $image = $node instanceof Element && $node->localName === 'a' && $node->children->length === 1
                && trim($node->textContent ?? '') === '' ? $node->firstElementChild : $node;
            if ($image instanceof Element && $image->localName === 'img') {
                $images[] = $image;
            } elseif (!$node instanceof Text || trim($node->data) !== '') {
                return null;
            }
        }
        return $images === [] ? null : $images;
    }

    private function alignOf(Element $element): string
    {
        $align = preg_match('/text-align:\s*(center|right)/', (string) $element->getAttribute('style'), $match) ? $match[1] : 'left';
        if ($align === 'left' && $element->localName !== 'p' && $element->parentElement?->localName === 'p') {
            return $this->alignOf($element->parentElement);
        }
        return $align;
    }

    private function textAlign(Element $element): string
    {
        return preg_match('/text-align:\s*(left|center|right|justify)/', (string) $element->getAttribute('style'), $match)
            ? 'text-align:' . $match[1] . ';'
            : '';
    }

    private function presentationTable(string $rows, string $style = ''): string
    {
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;width:100%'
            . ($style === '' ? '' : ';' . $style) . '">' . $rows . '</table>';
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    private function attribute(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_COMPAT | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
