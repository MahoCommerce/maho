<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Newsletter
 */

declare(strict_types=1);

/**
 * Template model
 *
 * @package    Mage_Newsletter
 *
 * @method Mage_Newsletter_Model_Resource_Template _getResource()
 * @method Mage_Newsletter_Model_Resource_Template getResource()
 * @method bool hasTemplateActual()
 * @method bool hasAddedAt()
 */
class Mage_Newsletter_Model_Template extends Mage_Core_Model_Email_Template_Abstract
{
    /** The file in app/locale/<locale>/template/email/ that a new newsletter template starts with. */
    public const string DEFAULT_TEMPLATE_FILE = 'newsletter_default.html';

    /**
     * Template Text Preprocessed flag
     */
    protected bool $_preprocessFlag = false;

    /**
     * Mail object
     */
    protected ?Symfony\Component\Mime\Email $_mail = null;

    /**
     * Initialize resource model
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('newsletter/template');
    }

    #[\Override]
    protected function getBuilderFooterPart(): string
    {
        return self::BUILDER_NEWSLETTER_FOOTER;
    }

    /**
     * Validate Newsletter template
     *
     * @throws Mage_Core_Exception
     */
    public function validate(): void
    {
        $errorMessages = [];
        $helper = Mage::helper('core');

        // Validate template code
        if (empty(trim($this->getTemplateCode() ?? ''))) {
            $errorMessages[] = Mage::helper('newsletter')->__('Template code is required');
        }

        // Validate template type
        if (!is_numeric($this->getTemplateType())) {
            $errorMessages[] = Mage::helper('newsletter')->__('Template type must be numeric');
        }

        // Validate sender email
        if (!$helper->isValidEmail($this->getTemplateSenderEmail())) {
            $errorMessages[] = Mage::helper('newsletter')->__('Invalid sender email address');
        }

        // Validate sender name
        if (empty(trim($this->getTemplateSenderName() ?? ''))) {
            $errorMessages[] = Mage::helper('newsletter')->__('Sender name is required');
        }

        if ($errorMessages !== []) {
            Mage::throwException(implode("\n", $errorMessages));
        }
    }

    #[\Override]
    protected function _beforeSave(): static
    {
        $this->validate();
        return parent::_beforeSave();
    }

    /**
     * Put the default newsletter of $locale in this template: its text, its subject and its type. A
     * `<!--@type builder @-->` header in the file makes it a builder template.
     */
    public function loadDefault(?string $locale = null): static
    {
        $text = Mage::app()->getTranslator()->getTemplateFile(self::DEFAULT_TEMPLATE_FILE, 'email', $locale);

        $this->setTemplateType(self::TYPE_HTML);
        $this->applyTypeHeader($text);
        $text = (string) preg_replace('/<!--@type\s+\w+\s*@-->\s*/u', '', $text);

        if (preg_match('/<!--@subject\s*(.*?)\s*@-->\s*/u', $text, $matches)) {
            $this->setTemplateSubject($matches[1]);
            $text = str_replace($matches[0], '', $text);
        }

        return $this->setTemplateText(trim($text));
    }

    /**
     * Load template by code
     */
    public function loadByCode(string $templateCode): static
    {
        $this->_getResource()->loadByCode($this, $templateCode);
        return $this;
    }

    public function isValidForSend(): bool
    {
        return !Mage::getStoreConfigFlag('system/smtp/disable')
            && $this->getTemplateSenderName()
            && $this->getTemplateSenderEmail()
            && $this->getTemplateSubject();
    }

    /**
     * Getter for template type
     */
    #[\Override]
    public function getType(): ?int
    {
        $value = $this->getTemplateType();
        return $value === null ? null : (int) $value;
    }

    public function isPreprocessed(): bool
    {
        return $this->getTemplateTextPreprocessed() !== '';
    }

    public function getTemplateTextPreprocessed(): string
    {
        if ($this->_preprocessFlag) {
            $this->setTemplateTextPreprocessed($this->getProcessedTemplate());
        }

        return (string) $this->getData('template_text_preprocessed');
    }

    /**
     * @param array<string, mixed> $variables
     */
    public function getProcessedTemplate(array $variables = [], bool $usePreprocess = false): string
    {
        return $this->processTemplate($variables, $usePreprocess, false);
    }

    /**
     * Process this template as a part of another template. A builder template gives its content only,
     * with no header, no footer and no document around it.
     *
     * @param array<string, mixed> $variables
     */
    public function getProcessedInclude(array $variables = []): string
    {
        return $this->processTemplate($variables, false, true);
    }

    /**
     * @param array<string, mixed> $variables
     */
    protected function processTemplate(array $variables, bool $usePreprocess, bool $isInclude): string
    {
        /** @var Mage_Newsletter_Model_Template_Filter $processor */
        $processor = Mage::helper('newsletter')->getTemplateProcessor();

        if (!$this->_preprocessFlag) {
            $variables['this'] = $this;
        }

        if (Mage::app()->isSingleStoreMode()) {
            $processor->setStoreId((int) Mage::app()->getStore()->getId());
        } else {
            $storeId = Mage::app()->getRequest()->getParam('store_id');
            $processor->setStoreId($storeId === null || $storeId === '' ? null : (int) $storeId);
        }

        // Populate the variables array with store, store info, logo, etc. variables
        $variables = $this->_addEmailVariables($variables, $processor->getStoreId());

        $processor
            ->setTemplateProcessor($this->getTemplateByConfigPath(...))
            ->setIncludeProcessor($this->getInclude(...))
            ->setVariables($variables);

        $this->resetEmailRenderers();
        // Filter the template text so that all HTML content will be present
        $result = $processor->filter($this->isBuilder() ? $this->renderBuilderText($isInclude) : (string) $this->getTemplateText());
        // If the {{inlinecss file=""}} directive was included in the template, grab filename to use for inlining
        $this->setInlineCssFile($processor->getInlineCssFile());

        if ($isInclude && $this->isBuilder()) {
            return $result;
        }

        // Now that all HTML has been assembled, run email through CSS inlining process
        if ($usePreprocess && $this->isPreprocessed()) {
            $processedResult = $this->getPreparedTemplateText(true, $result);
        } else {
            $processedResult = $this->getPreparedTemplateText(false, $result);
        }

        return $processedResult;
    }

    /**
     * Makes additional text preparations for HTML templates
     *
     * @param bool $usePreprocess Use Preprocessed text or original text
     */
    public function getPreparedTemplateText(bool $usePreprocess = false, ?string $html = null): ?string
    {
        if ($usePreprocess) {
            $text = $this->getTemplateTextPreprocessed();
        } elseif ($html) {
            $text = $html;
        } else {
            $text = $this->getTemplateText();
        }

        if ($this->_preprocessFlag || $this->isPlain()) {
            return $text;
        }

        return $this->_applyInlineCss($text);
    }

    /**
     * Get the newsletter template with the code $templateCode. When no newsletter template has that code, get
     * the email template with that code.
     *
     * @param array<string, mixed> $variables
     */
    public function getInclude(string $templateCode, array $variables): string
    {
        $newsletter = Mage::getModel('newsletter/template')->loadByCode($templateCode);

        return $newsletter->getId()
            ? $newsletter->getProcessedInclude($variables)
            : Mage::getModel('core/email_template')->getInclude($templateCode, $variables);
    }

    /**
     * @param array<string, mixed> $variables
     */
    public function getProcessedTemplateSubject(array $variables): string
    {
        $processor = new \Maho\Filter\Template();

        if (!$this->_preprocessFlag) {
            $variables['this'] = $this;
        }

        $processor->setVariables($variables);
        return $processor->filter($this->getTemplateSubject());
    }

    public function getAddedAt(): ?string
    {
        $value = $this->getData('added_at');
        return $value === null ? null : (string) $value;
    }

    public function setAddedAt(?string $value): static
    {
        return $this->setData('added_at', $value);
    }

    public function getIsSystem(): ?bool
    {
        $value = $this->getData('is_system');
        return $value === null ? null : (bool) $value;
    }

    public function getModifiedAt(): ?string
    {
        $value = $this->getData('modified_at');
        return $value === null ? null : (string) $value;
    }

    public function setModifiedAt(?string $value): static
    {
        return $this->setData('modified_at', $value);
    }

    public function getTemplateActual(): ?bool
    {
        $value = $this->getData('template_actual');
        return $value === null ? null : (bool) $value;
    }

    public function setTemplateActual(?bool $value = true): static
    {
        return $this->setData('template_actual', $value);
    }

    public function getTemplateCode(): ?string
    {
        $value = $this->getData('template_code');
        return $value === null ? null : (string) $value;
    }

    public function setTemplateCode(?string $value): static
    {
        return $this->setData('template_code', $value);
    }

    public function getTemplateSenderEmail(): ?string
    {
        $value = $this->getData('template_sender_email');
        return $value === null ? null : (string) $value;
    }

    public function setTemplateSenderEmail(?string $value): static
    {
        return $this->setData('template_sender_email', $value);
    }

    public function getTemplateSenderName(): ?string
    {
        $value = $this->getData('template_sender_name');
        return $value === null ? null : (string) $value;
    }

    public function setTemplateSenderName(?string $value): static
    {
        return $this->setData('template_sender_name', $value);
    }

    public function getTemplateSubject(): ?string
    {
        $value = $this->getData('template_subject');
        return $value === null ? null : (string) $value;
    }

    public function setTemplateSubject(?string $value): static
    {
        return $this->setData('template_subject', $value);
    }

    public function setTemplateTextPreprocessed(?string $value): static
    {
        return $this->setData('template_text_preprocessed', $value);
    }

}
