<?php

/**
 * Renders one block of the page builder, such as a row of columns, as HTML that email clients show.
 *
 * The config lists the block renderers under global/email_builder/blocks, by the data-type of the element that the
 * page builder writes for the block. One instance renders every block of its type, so a block renderer keeps no state.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho
 */

declare(strict_types=1);

namespace Maho\Email;

use Dom\Element;

/**
 * @phpstan-import-type Context from Renderer
 */
interface BlockRenderer
{
    /**
     * Render $element. $renderer renders the content of the block, and gives the theme of the email.
     *
     * @param Context $context the colors and the width of the place where the block renders
     */
    public function render(Element $element, array $context, Renderer $renderer): string;
}
