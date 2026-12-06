<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Data;

use Maho\Data\Form\AbstractForm;
use Maho\Data\Form\Element\Collection as ElementCollection;
use Maho\Data\Form\Element\Renderer\RendererInterface;
use Maho\Profiler;

/**
 * @phpstan-import-type ElementConfig from Form\Element\AbstractElement
 */
class Form extends AbstractForm
{
    /**
     * All form elements collection
     *
     * @var ElementCollection
     */
    protected $_allElements;

    /**
     * form elements index
     *
     * @var array<string, Form\Element\AbstractElement>
     */
    protected $_elementsIndex;

    protected static ?\Maho\Data\Form\Element\Renderer\RendererInterface $_defaultElementRenderer = null;
    protected static ?\Maho\Data\Form\Element\Renderer\RendererInterface $_defaultFieldsetRenderer = null;
    protected static ?\Maho\Data\Form\Element\Renderer\RendererInterface $_defaultFieldsetElementRenderer = null;

    /**
     * @param ElementConfig $attributes
     */
    public function __construct($attributes = [])
    {
        parent::__construct($attributes);
        $this->_allElements = new ElementCollection($this);
    }

    public static function setElementRenderer(RendererInterface $renderer): void
    {
        self::$_defaultElementRenderer = $renderer;
    }

    public static function setFieldsetRenderer(RendererInterface $renderer): void
    {
        self::$_defaultFieldsetRenderer = $renderer;
    }

    public static function setFieldsetElementRenderer(RendererInterface $renderer): void
    {
        self::$_defaultFieldsetElementRenderer = $renderer;
    }

    /**
     * @return RendererInterface
     */
    public static function getElementRenderer(): ?\Maho\Data\Form\Element\Renderer\RendererInterface
    {
        return self::$_defaultElementRenderer;
    }

    /**
     * @return RendererInterface
     */
    public static function getFieldsetRenderer(): ?\Maho\Data\Form\Element\Renderer\RendererInterface
    {
        return self::$_defaultFieldsetRenderer;
    }

    /**
     * @return RendererInterface
     */
    public static function getFieldsetElementRenderer(): ?\Maho\Data\Form\Element\Renderer\RendererInterface
    {
        return self::$_defaultFieldsetElementRenderer;
    }

    /**
     * Return allowed HTML form attributes
     * @return list<string>
     */
    public function getHtmlAttributes(): array
    {
        return ['id', 'name', 'method', 'action', 'enctype', 'class', 'onsubmit'];
    }

    /**
     * Add form element
     *
     * @param string|false $after
     * @return $this
     * @throws \Exception
     */
    #[\Override]
    public function addElement(Form\Element\AbstractElement $element, $after = false): static
    {
        $this->checkElementId((string) $element->getId());
        parent::addElement($element, $after);
        $this->addElementToCollection($element);
        return $this;
    }

    /**
     * Check existing element
     */
    protected function _elementIdExists(?string $elementId): bool
    {
        return isset($this->_elementsIndex[(string) $elementId]);
    }

    /**
     * Return every element of the form, the elements of the fieldsets included.
     */
    public function getAllElements(): ElementCollection
    {
        return $this->_allElements;
    }

    public function addElementToCollection(Form\Element\AbstractElement $element): self
    {
        $this->_elementsIndex[(string) $element->getId()] = $element;
        $this->_allElements->add($element);
        return $this;
    }

    /**
     * @throws \Exception
     */
    public function checkElementId(?string $elementId): bool
    {
        if ($this->_elementIdExists($elementId)) {
            throw new \Exception('Element with id "' . $elementId . '" already exists');
        }
        return true;
    }

    /**
     * @return $this
     */
    public function getForm(): static
    {
        return $this;
    }

    public function getElement(?string $elementId): ?Form\Element\AbstractElement
    {
        return $this->_elementsIndex[(string) $elementId] ?? null;
    }

    /**
     * @param array<string, mixed> $values
     * @return $this
     */
    public function setValues($values): static
    {
        foreach ($this->_allElements as $element) {
            if (isset($values[$element->getId()])) {
                $element->setValue($values[$element->getId()]);
            } else {
                $element->setValue(null);
            }
        }
        return $this;
    }

    /**
     * @param array<string, mixed> $values
     * @return $this
     */
    public function addValues($values): static
    {
        if (!is_array($values)) {
            return $this;
        }
        foreach ($values as $elementId => $value) {
            if ($element = $this->getElement((string) $elementId)) {
                $element->setValue($value);
            }
        }
        return $this;
    }

    /**
     * Add suffix to name of all elements
     *
     * @param string $suffix
     */
    public function addFieldNameSuffix($suffix): static
    {
        foreach ($this->_allElements as $element) {
            $name = $element->getName();
            if ($name) {
                $element->setName($this->addSuffixToName($name, $suffix));
            }
        }
        return $this;
    }

    /**
     * @param string $name
     * @param string $suffix
     * @return string
     */
    public function addSuffixToName($name, $suffix)
    {
        if (!$name) {
            return $suffix;
        }
        $vars = explode('[', $name);
        $newName = $suffix;
        foreach ($vars as $index => $value) {
            $newName .= '[' . $value;
            if ($index == 0) {
                $newName .= ']';
            }
        }
        return $newName;
    }

    /**
     * @return $this
     */
    #[\Override]
    public function removeField(?string $elementId): self
    {
        unset($this->_elementsIndex[(string) $elementId]);
        return $this;
    }

    /**
     * @param string $prefix
     * @return $this
     */
    public function setFieldContainerIdPrefix($prefix): static
    {
        $this->setData('field_container_id_prefix', $prefix);
        return $this;
    }

    /**
     * @return string
     */
    public function getFieldContainerIdPrefix()
    {
        return $this->getData('field_container_id_prefix');
    }

    public function toHtml(): string
    {
        Profiler::start('form/toHtml');
        $html = '';
        if ($useContainer = $this->getUseContainer()) {
            $html .= '<form ' . $this->serialize($this->getHtmlAttributes()) . '>';
            $html .= '<div>';
            if (strtolower((string) $this->getData('method')) == 'post') {
                $html .= '<input name="form_key" type="hidden" value="' . \Mage::getSingleton('core/session')->getFormKey() . '">';
            }
            $html .= '</div>';
        }

        foreach ($this->getElements() as $element) {
            $html .= $element->toHtml();
        }

        if ($useContainer) {
            $html .= '</form>';
        }
        Profiler::stop('form/toHtml');
        return $html;
    }

    public function getHtml(): string
    {
        return $this->toHtml();
    }

    public function getDataObject(): ?\Mage_Core_Model_Abstract
    {
        return $this->getData('data_object');
    }

    public function setDataObject(?\Mage_Core_Model_Abstract $value): static
    {
        return $this->setData('data_object', $value);
    }

    public function getFieldNameSuffix(): ?string
    {
        $value = $this->getData('field_name_suffix');
        return $value === null ? null : (string) $value;
    }

    public function setFieldNameSuffix(?string $value): static
    {
        return $this->setData('field_name_suffix', $value);
    }

    public function getHtmlIdPrefix(): ?string
    {
        $value = $this->getData('html_id_prefix');
        return $value === null ? null : (string) $value;
    }

    public function setHtmlIdPrefix(?string $value): static
    {
        return $this->setData('html_id_prefix', $value);
    }

    public function getHtmlIdSuffix(): ?string
    {
        $value = $this->getData('html_id_suffix');
        return $value === null ? null : (string) $value;
    }
}
