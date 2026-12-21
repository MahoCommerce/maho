<?php

/**
 * A bento grid of the page builder, with its cells one under the other: email clients have no grid layout.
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

final class BentoGrid implements BlockRenderer
{
    #[\Override]
    public function render(Element $element, array $context, Renderer $renderer): string
    {
        $html = '';
        foreach ($element->children as $cell) {
            $html .= $renderer->renderContainer($cell, $context);
        }
        return $html;
    }
}
