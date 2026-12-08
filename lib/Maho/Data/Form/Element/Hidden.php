<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Data\Form\Element;

use Maho\Data\Form\Element\AbstractElement;

/**
 * @phpstan-import-type ElementConfig from AbstractElement
 */
class Hidden extends AbstractElement
{
    /**
     * Hidden constructor.
     * @param ElementConfig $attributes
     */
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->setType('hidden');
        $this->setExtType('hiddenfield');
    }

    /**
     * @return string
     */
    #[\Override]
    public function getDefaultHtml(): ?string
    {
        $html = $this->getData('default_html');
        $html ??= $this->getElementHtml();
        return $html;
    }
}
