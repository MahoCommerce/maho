<?php

/**
 * Range slider input element.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Data\Form\Element;

/**
 * @phpstan-import-type ElementConfig from AbstractElement
 */
class Range extends AbstractElement
{
    /**
     * @param ElementConfig $attributes
     */
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->setType('range');
    }

    /**
     * @return list<string>
     */
    #[\Override]
    public function getHtmlAttributes(): array
    {
        return ['type', 'title', 'class', 'style', 'min', 'max', 'step', 'oninput', 'onchange', 'disabled', 'readonly', 'tabindex'];
    }
}
