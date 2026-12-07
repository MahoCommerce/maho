<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Data\Form\Element;

use Maho\Data\Form;
use Maho\Data\Form\AbstractForm;
use Maho\Data\Form\Element\Renderer\RendererInterface;

/**
 * @phpstan-type ElementConfig array{
 *     name?: string,
 *     label?: string,
 *     title?: string,
 *     required?: bool,
 *     disabled?: bool,
 *     readonly?: bool,
 *     class?: string,
 *     style?: string,
 *     note?: string,
 *     comment?: string,
 *     tooltip?: string,
 *     value?: mixed,
 *     values?: array<array-key, int|float|string|array<string, mixed>|\Maho\DataObject>|null,
 *     options?: array<array-key, int|float|string|array<string, mixed>|\Maho\DataObject>|string|null,
 *     legend?: string,
 *     text?: string,
 *     id?: string,
 *     after_element_html?: string,
 *     before_element_html?: string,
 *     onclick?: string,
 *     onchange?: string,
 *     tabindex?: int|string,
 *     autocomplete?: string,
 *     maxlength?: int,
 *     size?: int,
 *     rows?: int,
 *     cols?: int,
 *     wrap?: string,
 *     no_span?: bool,
 *     no_container?: bool,
 *     container_id?: string,
 *     fieldset_html_class?: string,
 *     table_class?: string,
 *     value_class?: string,
 *     html_content?: string,
 *     format?: string,
 *     input_format?: string,
 *     time?: bool,
 *     locale?: string,
 *     image?: string,
 *     checked?: bool,
 *     bold?: bool,
 *     separator?: string,
 *     line_count?: int,
 *     select_all?: string,
 *     deselect_all?: string,
 *     can_be_empty?: bool,
 *     config?: \Maho\DataObject|null,
 *     wysiwyg?: bool,
 *     force_load?: bool,
 *     theme?: string,
 *     config_path?: string,
 *     placeholder?: string,
 *     base_url?: string,
 *     image_entity?: string,
 *     value_name?: string,
 *     scope?: string|bool,
 *     scope_id?: int|string,
 *     scope_label?: string,
 *     inherit?: bool|int|string,
 *     can_use_default_value?: bool,
 *     can_use_website_value?: bool,
 *     can_use_system_value?: bool,
 *     field_config?: \Maho\Simplexml\Element,
 *     action?: string,
 *     method?: string,
 *     enctype?: string,
 *     ...<string, mixed>
 * }
 *
 * @method Form getForm()
 * @method mixed getValue(string|int|null $index = null)
 * @method $this unsCanUseDefaultValue()
 * @method $this unsCanUseWebsiteValue()
 * @method $this unsScope()
 */
abstract class AbstractElement extends AbstractForm
{
    protected string|int|null $_id = null;
    protected ?string $_type = null;
    protected ?AbstractForm $_form = null;
    #[\Override]
    protected ?Collection $_elements = null;

    protected ?RendererInterface $_renderer = null;

    /**
     * AbstractElement constructor.
     * @param ElementConfig $attributes
     */
    public function __construct($attributes = [])
    {
        parent::__construct($attributes);
        $this->_renderer = Form::getElementRenderer();
    }

    /**
     * Add form element
     *
     * @param string|false|null $after
     * @return  $this
     */
    #[\Override]
    public function addElement(AbstractElement $element, $after = false): static
    {
        if ($this->getForm()) {
            $this->getForm()->checkElementId((string) $element->getId());
            $this->getForm()->addElementToCollection($element);
        }

        parent::addElement($element, $after);
        return $this;
    }

    /**
     * @return string
     */
    #[\Override]
    public function getId(): mixed
    {
        return $this->_id;
    }

    /**
     * @return string
     */
    public function getType(): ?string
    {
        return $this->_type;
    }

    /**
     * @return Form|AbstractForm
     */
    public function getForm(): ?AbstractForm
    {
        return $this->_form;
    }

    /**
     * @return $this
     */
    #[\Override]
    public function setId(mixed $id): static
    {
        $this->_id = $id;
        $this->setData('html_id', $id);
        return $this;
    }

    public function getHtmlId(): string
    {
        return $this->getForm()->getHtmlIdPrefix() . $this->getData('html_id') . $this->getForm()->getHtmlIdSuffix();
    }

    /**
     * @return string
     */
    public function getName(): false|string|null
    {
        $name = $this->getData('name');
        if ($suffix = $this->getForm()->getFieldNameSuffix()) {
            $name = $this->getForm()->addSuffixToName($name, $suffix);
        }
        return $name;
    }

    /**
     * @return $this
     */
    public function setType(string $type): static
    {
        $this->_type = $type;
        $this->setData('type', $type);
        return $this;
    }

    /**
     * @param AbstractForm $form
     * @return $this
     */
    public function setForm(?AbstractForm $form): static
    {
        $this->_form = $form;
        return $this;
    }

    #[\Override]
    public function removeField(?string $elementId): self
    {
        $this->getForm()->removeField($elementId);
        return parent::removeField($elementId);
    }

    /**
     * @return list<string>
     */
    public function getHtmlAttributes(): array
    {
        return ['type', 'title', 'class', 'style', 'onclick', 'onchange', 'disabled', 'readonly', 'tabindex', 'autocomplete'];
    }

    /**
     * @param string $class
     * @return $this
     */
    public function addClass(?string $class): static
    {
        $oldClass = $this->getClass();
        $this->setClass($oldClass . ' ' . $class);
        return $this;
    }

    /**
     * Remove CSS class
     *
     * @return $this
     */
    public function removeClass(string $class): static
    {
        $classes = array_unique(explode(' ', (string) $this->getClass()));
        if (false !== ($key = array_search($class, $classes))) {
            unset($classes[$key]);
        }
        $this->setClass(implode(' ', $classes));
        return $this;
    }

    /**
     * @param string $string
     */
    protected function _escape(float|int|string|null $string): string
    {
        return htmlspecialchars((string) $string, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Escape a value for a quoted HTML attribute. Existing entities are not encoded again.
     */
    protected function _escapeAttribute(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
    }

    public function getEscapedValue(?int $index = null): string
    {
        $value = $this->getValue($index);

        if ($filter = $this->getValueFilter()) {
            $value = $filter->filter($value);
        }

        // Handle array values (e.g., from delete checkbox)
        if (is_array($value)) {
            return '';
        }

        return $this->_escape((string) $value);
    }

    /**
     * @return $this
     */
    public function setRenderer(RendererInterface $renderer): static
    {
        $this->_renderer = $renderer;
        return $this;
    }

    /**
     * @return RendererInterface
     */
    public function getRenderer(): ?RendererInterface
    {
        return $this->_renderer;
    }

    /**
     * @return string
     */
    public function getElementHtml(): ?string
    {
        $html = '<input id="' . $this->getHtmlId() . '" name="' . $this->getName()
             . '" value="' . $this->getEscapedValue() . '" ' . $this->serialize($this->getHtmlAttributes()) . '>' . "\n";
        $html .= $this->getAfterElementHtml();
        return $html;
    }

    /**
     * @return string
     */
    public function getAfterElementHtml(): ?string
    {
        return $this->getData('after_element_html');
    }

    /**
     * Render HTML for element's label
     */
    public function getLabelHtml(string $idSuffix = ''): string
    {
        if (!is_null($this->getLabel())) {
            $html = '<label for="' . $this->getHtmlId() . $idSuffix . '">' . $this->_escape($this->getLabel())
                  . ($this->getRequired() ? ' <span class="required">*</span>' : '') . '</label>' . "\n";
        } else {
            $html = '';
        }
        return $html;
    }

    /**
     * @return string
     */
    public function getDefaultHtml(): ?string
    {
        $html = $this->getData('default_html');
        if (is_null($html)) {
            $html = ($this->getNoSpan() === true) ? '' : '<span class="field-row">' . "\n";
            $html .= $this->getLabelHtml();
            $html .= $this->getElementHtml();
            $html .= ($this->getNoSpan() === true) ? '' : '</span>' . "\n";
        }
        return $html;
    }

    /**
     * @return string
     */
    public function getHtml(): ?string
    {
        if ($this->getRequired()) {
            $this->addClass('required-entry');
        }
        if ($this->_renderer) {
            $html = $this->_renderer->render($this);
        } else {
            $html = $this->getDefaultHtml();
        }
        return $html;
    }

    public function toHtml(): string
    {
        return $this->getHtml();
    }

    /**
     * @param list<string> $attributes
     */
    #[\Override]
    public function serialize($attributes = [], string $valueSeparator = '=', string $fieldSeparator = ' ', string $quote = '"'): string
    {
        if (in_array('disabled', $attributes) && !empty($this->_data['disabled'])) {
            $this->_data['disabled'] = 'disabled';
        } else {
            unset($this->_data['disabled']);
        }
        if (in_array('checked', $attributes) && !empty($this->_data['checked'])) {
            $this->_data['checked'] = 'checked';
        } else {
            unset($this->_data['checked']);
        }
        if (empty($this->_data['readonly'])) {
            unset($this->_data['readonly']);
        } else {
            $this->_data['readonly'] = 'readonly';
        }
        return parent::serialize($attributes, $valueSeparator, $fieldSeparator, $quote);
    }

    /**
     * @return bool
     */
    public function getReadonly(): ?bool
    {
        if ($this->hasData('readonly_disabled')) {
            $value = $this->getData('readonly_disabled');
            return $value === null ? null : (bool) $value;
        }

        $value = $this->getData('readonly');
        return $value === null ? null : (bool) $value;
    }

    /**
     * @return string
     */
    public function getHtmlContainerId(): ?string
    {
        if ($this->hasData('container_id')) {
            return $this->getData('container_id');
        }
        if ($idPrefix = $this->getForm()->getFieldContainerIdPrefix()) {
            return $idPrefix . $this->getId();
        }
        return '';
    }

    /**
     * Add specified values to element values
     *
     * @param string|int|array<array-key, string> $values
     * @return $this
     */
    public function addElementValues(array|int|string|null $values, bool $overwrite = false): static
    {
        if (empty($values) || (is_string($values) && trim($values) == '')) {
            return $this;
        }
        if (!is_array($values)) {
            $values = \Mage::helper('core')->escapeHtml(trim((string) $values));
            $values = [$values => $values];
        }
        $elementValues = $this->getValues();
        if (!empty($elementValues)) {
            foreach ($values as $key => $value) {
                if ((isset($elementValues[$key]) && $overwrite) || !isset($elementValues[$key])) {
                    $elementValues[$key] = \Mage::helper('core')->escapeHtml($value);
                }
            }
            $values = $elementValues;
        }
        $this->setValues($values);

        return $this;
    }

    public function setAfterElementHtml(?string $value): static
    {
        return $this->setData('after_element_html', $value);
    }

    public function getClass(): ?string
    {
        $value = $this->getData('class');
        return $value === null ? null : (string) $value;
    }

    public function setClass(?string $value): static
    {
        return $this->setData('class', $value);
    }

    public function setContainer(?AbstractForm $value): static
    {
        return $this->setData('container', $value);
    }

    public function setExtType(?string $value): static
    {
        return $this->setData('ext_type', $value);
    }

    public function getLabel(): ?string
    {
        $value = $this->getData('label');
        return $value === null ? null : (string) $value;
    }

    public function setLabel(?string $value): static
    {
        return $this->setData('label', $value);
    }

    public function getNoSpan(): ?bool
    {
        $value = $this->getData('no_span');
        return $value === null ? null : (bool) $value;
    }

    public function getRequired(): ?bool
    {
        $value = $this->getData('required');
        return $value === null ? null : (bool) $value;
    }

    /**
     * @return array<array-key, int|float|string|array<string, mixed>|\Maho\DataObject>|null
     */
    public function getValues(): ?array
    {
        return $this->getData('values');
    }

    /**
     * @param array<array-key, int|float|string|array<string, mixed>|\Maho\DataObject>|null $value
     */
    public function setValues(?array $value): static
    {
        return $this->setData('values', $value);
    }
}
