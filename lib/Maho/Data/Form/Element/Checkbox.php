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
class Checkbox extends AbstractElement
{
    /**
     * Checkbox constructor.
     * @param ElementConfig $attributes
     */
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->setType('checkbox');
        $this->setExtType('checkbox');
    }

    /**
     * @return list<string>
     */
    #[\Override]
    public function getHtmlAttributes(): array
    {
        return ['type', 'title', 'class', 'style', 'checked', 'onclick', 'onchange', 'disabled', 'tabindex'];
    }

    #[\Override]
    public function getElementHtml(): string
    {
        if ($this->getChecked()) {
            $this->setData('checked', true);
        } else {
            $this->unsetData('checked');
        }
        return parent::getElementHtml();
    }

    /**
     * Set check status of checkbox
     */
    public function setIsChecked(bool $value = false): static
    {
        $this->setData('checked', $value);
        return $this;
    }

    /**
     * Return check status of checkbox
     *
     * @return bool
     */
    public function getIsChecked(): ?bool
    {
        $value = $this->getData('checked');
        return $value === null ? null : (bool) $value;
    }

    public function getChecked(): ?bool
    {
        $value = $this->getData('checked');
        return $value === null ? null : (bool) $value;
    }
}
