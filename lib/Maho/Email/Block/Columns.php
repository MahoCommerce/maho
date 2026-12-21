<?php

/**
 * A row of columns of the page builder, as table cells that stack on a small screen.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho
 */

declare(strict_types=1);

namespace Maho\Email\Block;

use Dom\Element;
use Maho\Email\BlockRenderer;
use Maho\Email\Renderer;

/**
 * @phpstan-import-type Context from Renderer
 */
final class Columns implements BlockRenderer
{
    /** The relative widths of the columns of each layout of the page builder. */
    public const array LAYOUTS = [
        '2-equal' => [1, 1],
        '3-equal' => [1, 1, 1],
        '4-equal' => [1, 1, 1, 1],
        'sidebar-left' => [1, 2],
        'sidebar-right' => [2, 1],
        'wide-center' => [1, 2, 1],
    ];

    private const int GAP = 16;
    private const int ROW_PADDING = 24;

    #[\Override]
    public function render(Element $element, array $context, Renderer $renderer): string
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
        $theme = $renderer->theme;
        $weights = $this->weightsOf($element, count($cells));
        $total = array_sum($weights);
        $background = $theme->background((string) $element->getAttribute('data-background'));
        $width = $background === null ? $context['width'] : $context['width'] - 2 * self::ROW_PADDING;
        // A cell without its own background reads on the background of the row
        $rowContext = $background === null ? $context : $renderer->contextOn($background, $context);

        $row = '';
        $last = count($cells) - 1;
        foreach ($cells as $index => $cell) {
            $percent = round(100 * $weights[$index] / $total, 2);
            $cellWidth = (int) floor(($width - self::GAP * $last) * $weights[$index] / $total);
            // Each cell takes the same share of the gaps, so that equal columns get equal content widths
            $left = (int) round(self::GAP * $index / count($cells));
            $right = (int) round(self::GAP * ($last - $index) / count($cells));
            $cellBackground = $theme->background((string) $cell->getAttribute('data-background'));
            $content = $cellBackground === null
                ? $renderer->renderBlocks($cell->childNodes, ['width' => $cellWidth] + $rowContext)
                : $renderer->renderPanel($cell->childNodes, $rowContext, $cellBackground, $cellWidth);
            $row .= '<td class="' . Renderer::STACK_CLASS . '" width="' . $percent . '%" valign="top" style="width:' . $percent
                . '%;padding:0 ' . $right . 'px 0 ' . $left . 'px;vertical-align:top">' . $content . '</td>';
        }
        $table = $renderer->layoutTable('<tr>' . $row . '</tr>', 'margin:0 0 8px');
        if ($background === null) {
            return $table;
        }

        [$fill, $ink] = $background;
        $padding = self::ROW_PADDING;
        return $renderer->layoutTable(
            '<tr><td bgcolor="' . $fill . '" style="padding:' . $padding . 'px ' . $padding . 'px 8px;background-color:' . $fill
            . ';border-radius:' . $theme->boxRadius . 'px;color:' . $ink . '">' . $table . '</td></tr>',
            'margin:0 0 16px',
        );
    }

    /**
     * The relative widths of the columns of $element: from its layout, or from the fr values of a custom layout.
     *
     * @return list<float>
     */
    private function weightsOf(Element $element, int $count): array
    {
        $weights = self::LAYOUTS[(string) $element->getAttribute('data-preset')] ?? [];
        if (preg_match('/grid-template-columns:\s*([^;]+)/', (string) $element->getAttribute('style'), $match)) {
            preg_match_all('/([\d.]+)fr/', $match[1], $fractions);
            $weights = $fractions[1];
        }
        $weights = array_values(array_map(floatval(...), $weights));
        if (count($weights) !== $count || min($weights) <= 0) {
            return array_fill(0, $count, 1.0);
        }
        return $weights;
    }
}
