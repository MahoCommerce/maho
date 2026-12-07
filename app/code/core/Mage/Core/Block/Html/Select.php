<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

/**
 * @phpstan-type HtmlSelectParams array<string, string|int|float|array<string, string|int|float>>
 * @phpstan-type HtmlSelectGroupOption array{value: int|string, label: string}
 * @phpstan-type HtmlSelectOption array{value: int|string|array<array-key, HtmlSelectGroupOption|string>, label: string, params?: HtmlSelectParams|scalar|null, ...<string, scalar|null>}
 */
class Mage_Core_Block_Html_Select extends Mage_Core_Block_Abstract
{
    /**
     * The options, each one as an array, or as a label keyed by its value
     *
     * @var array<array-key, HtmlSelectOption|string>
     */
    protected array $_options = [];

    /**
     * Get options of the element
     *
     * @return array<array-key, HtmlSelectOption|string>
     */
    public function getOptions(): array
    {
        return $this->_options;
    }

    /**
     * Set options for the HTML select
     *
     * @param array<array-key, HtmlSelectOption|string> $options
     */
    public function setOptions(array $options): static
    {
        $this->_options = $options;
        return $this;
    }

    /**
     * @param HtmlSelectParams $params HTML attributes
     */
    public function addOption(string|int $value, string $label, array $params = []): static
    {
        $this->_options[] = ['value' => $value, 'label' => $label, 'params' => $params];
        return $this;
    }

    /**
     * Set element's HTML ID
     *
     * @return $this
     */
    #[\Override]
    public function setId(mixed $id): static
    {
        $this->setData('id', $id);
        return $this;
    }

    /**
     * Set element's HTML title
     *
     * @param string $title Title
     * @return $this
     */
    public function setTitle(string $title): static
    {
        $this->setData('title', $title);
        return $this;
    }

    /**
     * HTML ID of the element
     */
    #[\Override]
    public function getId(): ?string
    {
        $value = $this->getData('id');
        return $value === null ? null : (string) $value;
    }

    /**
     * CSS class of the element
     *
     * @return string
     */
    public function getClass(): ?string
    {
        return $this->getData('class');
    }

    /**
     * Returns HTML title of the element
     *
     * @return string
     */
    public function getTitle(): ?string
    {
        return $this->getData('title');
    }

    /**
     * Render HTML
     */
    #[\Override]
    protected function _toHtml(): string
    {
        if (!$this->_beforeToHtml()) {
            return '';
        }

        $html = '<select name="' . $this->escapeHtml((string) $this->getName()) . '" id="' . $this->escapeHtml((string) $this->getId())
            . '" class="' . $this->escapeHtml((string) $this->getClass()) . '" title="' . $this->escapeHtml((string) $this->getTitle()) . '" '
            . $this->getExtraParams() . '>';
        $values = $this->getValue();

        if (!is_array($values)) {
            if (!is_null($values)) {
                $values = [$values];
            } else {
                $values = [];
            }
        }

        $isArrayOption = true;
        foreach ($this->getOptions() as $key => $option) {
            if ($isArrayOption && is_array($option)) {
                $value  = $option['value'];
                $label  = (string) $option['label'];
                $params = (empty($option['params'])) ? [] : $option['params'];
            } else {
                $value = (string) $key;
                $label = (string) $option;
                $isArrayOption = false;
                $params = [];
            }

            if (is_array($value)) {
                $html .= '<optgroup label="' . $this->quoteEscape($label) . '">';
                foreach ($value as $keyGroup => $optionGroup) {
                    if (!is_array($optionGroup)) {
                        $optionGroup = [
                            'value' => $keyGroup,
                            'label' => $optionGroup,
                        ];
                    }
                    $html .= $this->_optionToHtml(
                        $optionGroup,
                        in_array($optionGroup['value'], $values),
                    );
                }
                $html .= '</optgroup>';
            } else {
                $html .= $this->_optionToHtml(
                    [
                        'value' => $value,
                        'label' => $label,
                        'params' => $params,
                    ],
                    in_array($value, $values),
                );
            }
        }
        $html .= '</select>';
        return $html;
    }

    /**
     * Return option HTML node
     *
     * @param array{value: int|string, label: string, params?: HtmlSelectParams|scalar|null} $option
     */
    protected function _optionToHtml(array $option, bool $selected = false): string
    {
        $selectedHtml = $selected ? ' selected="selected"' : '';
        if ($this->getIsRenderToJsTemplate() === true) {
            $selectedHtml .= ' #{option_extra_attr_' . self::calcOptionHash($option['value']) . '}';
        }

        $params = '';
        if (!empty($option['params']) && is_array($option['params'])) {
            foreach ($option['params'] as $key => $value) {
                if (is_array($value)) {
                    foreach ($value as $keyMulti => $valueMulti) {
                        $params .= sprintf(' %s="%s" ', $keyMulti, $valueMulti);
                    }
                } else {
                    $params .= sprintf(' %s="%s" ', $key, $value);
                }
            }
        }

        return sprintf(
            '<option value="%s"%s %s>%s</option>',
            $this->escapeHtml($option['value']),
            $selectedHtml,
            $params,
            $this->escapeHtml($option['label']),
        );
    }

    /**
     * Alias for toHtml()
     */
    public function getHtml(): string
    {
        return $this->toHtml();
    }

    /**
     * Calculate CRC32 hash for option value
     *
     * @param string $optionValue Value of the option
     */
    public function calcOptionHash(int|string|null $optionValue): string
    {
        return sprintf('%u', crc32($this->getName() . $this->getId() . $optionValue));
    }

    public function getExtraParams(): ?string
    {
        $value = $this->getData('extra_params');
        return $value === null ? null : (string) $value;
    }

    public function setExtraParams(?string $value): static
    {
        return $this->setData('extra_params', $value);
    }

    public function getName(): ?string
    {
        $value = $this->getData('name');
        return $value === null ? null : (string) $value;
    }

    public function setName(?string $value): static
    {
        return $this->setData('name', $value);
    }

    /**
     * @return array<int|string>|int|string|null
     */
    public function getValue(): array|int|string|null
    {
        return $this->getData('value');
    }

    /**
     * @param array<int|string>|int|string|null $value
     */
    public function setValue(array|int|string|null $value): static
    {
        return $this->setData('value', $value);
    }

    public function getIsRenderToJsTemplate(): ?bool
    {
        $value = $this->getData('is_render_to_js_template');
        return $value === null ? null : (bool) $value;
    }
}
