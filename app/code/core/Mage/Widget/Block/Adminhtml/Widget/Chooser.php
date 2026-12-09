<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Widget
 */

declare(strict_types=1);

/**
 * WYSIWYG widget options form
 */
class Mage_Widget_Block_Adminhtml_Widget_Chooser extends Mage_Adminhtml_Block_Template
{
    /**
     * Internal constructor, that is called from real constructor
     */
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setTranslationHelper($this->helper('widget'));
    }

    /**
     * Chooser source URL getter
     */
    public function getSourceUrl(): ?string
    {
        $value = $this->_getData('source_url');
        return $value === null ? null : (string) $value;
    }

    /**
     * Chooser form element getter
     */
    public function getElement(): ?Maho\Data\Form\Element\AbstractElement
    {
        return $this->_getData('element');
    }

    /**
     * Convert Array config to Object
     */
    public function getConfig(): \Maho\DataObject
    {
        if ($this->_getData('config') instanceof \Maho\DataObject) {
            return $this->_getData('config');
        }

        $configArray = $this->_getData('config');
        $config = new \Maho\DataObject();
        $this->setConfig($config);
        if (!is_array($configArray)) {
            /** @var \Maho\DataObject $configData */
            $configData = $this->_getData('config');
            return $configData;
        }

        // define chooser label
        if (isset($configArray['label'])) {
            $config->setData('label', $this->__($configArray['label']));
        }

        // chooser control buttons
        $buttons = [
            'open'  => Mage::helper('widget')->__('Choose...'),
            'close' => Mage::helper('widget')->__('Close'),
        ];
        if (isset($configArray['button']) && is_array($configArray['button'])) {
            foreach ($configArray['button'] as $id => $label) {
                $buttons[$id] = $this->__($label);
            }
        }
        $config->setButtons($buttons);

        /** @var \Maho\DataObject $configData */
        $configData = $this->_getData('config');
        return $configData;
    }

    /**
     * Unique identifier for block that uses Chooser
     */
    public function getUniqId(): ?string
    {
        $value = $this->_getData('uniq_id');
        return $value === null ? null : (string) $value;
    }

    /**
     * Form element fieldset id getter for working with form in chooser
     */
    public function getFieldsetId(): ?string
    {
        $value = $this->_getData('fieldset_id');
        return $value === null ? null : (string) $value;
    }

    /**
     * Flag to indicate include hidden field before chooser or not
     */
    public function getHiddenEnabled(): bool
    {
        return $this->hasData('hidden_enabled') ? (bool) $this->_getData('hidden_enabled') : true;
    }

    /**
     * Return chooser HTML and init scripts
     */
    #[\Override]
    protected function _toHtml(): string
    {
        $element   = $this->getElement();
        /** @var \Maho\Data\Form\Element\Fieldset $fieldset */
        $fieldset  = $element->getForm()->getElement($this->getFieldsetId());
        $chooserId = $this->getUniqId();
        $config    = $this->getConfig();

        // add chooser element to fieldset
        $chooser = $fieldset->addField('chooser' . $element->getId(), 'note', [
            'label'       => $config->getLabel() ?: '',
            'value_class' => 'value2',
        ]);
        $hiddenHtml = '';
        if ($this->getHiddenEnabled()) {
            $hidden = new \Maho\Data\Form\Element\Hidden($element->getData());
            $hidden->setId("{$chooserId}value")->setForm($element->getForm());
            if ($element->getRequired()) {
                $hidden->addClass('required-entry');
            }
            $hiddenHtml = $hidden->getElementHtml();
            $element->setValue('');
        }

        $buttons = $config->getButtons();
        $chooseButton = $this->getLayout()->createBlock('adminhtml/widget_button')
            ->setType('button')
            ->setId($chooserId . 'control')
            ->setClass('btn-chooser')
            ->setLabel($buttons['open'])
            ->setOnclick($chooserId . '.choose()')
            ->setDisabled($element->getReadonly());
        $chooser->setData('after_element_html', $hiddenHtml . $chooseButton->toHtml());

        // render label and chooser scripts
        $configJson = Mage::helper('core')->jsonEncode($config->getData());
        return '
            <label class="widget-option-label" id="' . $chooserId . 'label">'
            . $this->quoteEscape($this->getLabel() ?: Mage::helper('widget')->__('Not Selected'))
            . '</label>
            <div id="' . $chooserId . 'advice-container" class="hidden"></div>
            <script>
                var instantiateChooser = function() {
                    window.' . $chooserId . ' = new WysiwygWidget.chooser(
                        "' . $chooserId . '",
                        "' . $this->getSourceUrl() . '",
                        ' . $configJson . '
                    );
                    if (document.getElementById("' . $chooserId . 'value")) {
                        document.getElementById("' . $chooserId . 'value").advaiceContainer = "' . $chooserId . 'advice-container";
                    }
                };

                if (document.loaded || document.readyState === "complete" || document.readyState === "interactive") {
                    instantiateChooser();
                } else {
                    document.addEventListener("DOMContentLoaded", instantiateChooser);
                }
            </script>
        ';
    }

    /**
     * @param array{label?: string, button?: array<string, string>, type?: string}|\Maho\DataObject|null $value
     */
    public function setConfig(array|\Maho\DataObject|null $value): static
    {
        return $this->setData('config', $value);
    }

    public function setElement(?\Maho\Data\Form\Element\AbstractElement $value): static
    {
        return $this->setData('element', $value);
    }

    public function setFieldsetId(?string $value): static
    {
        return $this->setData('fieldset_id', $value);
    }

    public function getLabel(): ?string
    {
        $value = $this->getData('label');
        return $value === null ? null : (string) $value;
    }

    public function setSourceUrl(?string $value): static
    {
        return $this->setData('source_url', $value);
    }

    public function setUniqId(?string $value): static
    {
        return $this->setData('uniq_id', $value);
    }
}
