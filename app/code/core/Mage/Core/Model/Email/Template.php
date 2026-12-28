<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);


/**
 * Template model
 *
 * Example:
 *
 * // Loading of template
 * $emailTemplate  = Mage::getModel('core/email_template')
 *    ->load(Mage::getStoreConfig('path_to_email_template_id_config'));
 * $variables = [
 *    'someObject' => Mage::getSingleton('some_model')
 *    'someString' => 'Some string value'
 * ];
 * $emailTemplate->send('some@domain.com', 'Name Of User', $variables);
 *
 * @method Mage_Core_Model_Resource_Email_Template _getResource()
 * @method Mage_Core_Model_Resource_Email_Template getResource()
 * @method int hasQueue()
 *
 * A default email template that a module declares under global/template/email: the label, the file in
 * the email folder of the locale, the type (html or text), and the attributes of the node under the key "@",
 * such as "module", the module that translates the label.
 * @phpstan-type DefaultTemplate array{label: string, file: string, type: string, '@': array<string, string>}
 */
class Mage_Core_Model_Email_Template extends Mage_Core_Model_Email_Template_Abstract
{
    public const string XML_PATH_TEMPLATE_EMAIL               = 'global/template/email';
    public const string XML_PATH_SENDING_SET_RETURN_PATH      = 'system/smtp/set_return_path';
    public const string XML_PATH_SENDING_RETURN_PATH_EMAIL    = 'system/smtp/return_path_email';

    protected ?Mage_Core_Model_Email_Template_Filter $_templateFilter = null;
    protected bool $_preprocessFlag = false;
    /** @var list<string> */
    protected array $_bccEmails = [];
    protected ?string $_replyToEmail = null;
    protected ?string $_returnPathEmail = null;

    /** @var Mage_Core_Model_Email_Attachment[] */
    protected array $_attachments = [];

    /** @var array<string, DefaultTemplate>|null */
    protected static ?array $_defaultTemplates = null;

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('core/email_template');
    }

    /**
     * Declare template processing filter
     */
    public function setTemplateFilter(Mage_Core_Model_Email_Template_Filter $filter): static
    {
        $this->_templateFilter = $filter;
        return $this;
    }

    /**
     * Get filter object for template processing logi
     */
    public function getTemplateFilter(): \Mage_Core_Model_Email_Template_Filter
    {
        if (empty($this->_templateFilter)) {
            $this->_templateFilter = Mage::getModel('core/email_template_filter');
            $this->_templateFilter->setUseAbsoluteLinks($this->getUseAbsoluteLinks())
                ->setStoreId($this->getDesignConfigStoreId());
        }
        return $this->_templateFilter;
    }

    /**
     * Load template by code
     */
    public function loadByCode(string $templateCode): static
    {
        $this->addData($this->getResource()->loadByCode($templateCode));
        return $this;
    }

    /**
     * Load default email template from locale translate
     */
    public function loadDefault(?string $templateId, ?string $locale = null): static
    {
        $defaultTemplates = self::getDefaultTemplates();
        if (!isset($defaultTemplates[$templateId])) {
            return $this;
        }

        $data = &$defaultTemplates[$templateId];
        $this->setTemplateType(self::typeFromConfig((string) $data['type']));

        $templateText = Mage::app()->getTranslator()->getTemplateFile(
            $data['file'],
            'email',
            $locale,
        );

        $this->applyTypeHeader($templateText);
        $templateText = (string) preg_replace('/<!--@type\s+\w+\s*@-->\s*/u', '', $templateText);

        if (preg_match('/<!--@subject\s*(.*?)\s*@-->/u', $templateText, $matches)) {
            $this->setTemplateSubject($matches[1]);
            $templateText = str_replace($matches[0], '', $templateText);
        }

        if (preg_match('/<!--@vars\s*((?:.)*?)\s*@-->/us', $templateText, $matches)) {
            $this->setData('orig_template_variables', str_replace("\n", '', $matches[1]));
            $templateText = str_replace($matches[0], '', $templateText);
        }

        if (preg_match('/<!--@styles\s*(.*?)\s*@-->/s', $templateText, $matches)) {
            $this->setTemplateStyles($matches[1]);
            $templateText = str_replace($matches[0], '', $templateText);
        }

        /**
         * Remove comment lines
         */
        $templateText = preg_replace('#\{\*.*\*\}#suU', '', $templateText);

        $this->setTemplateText($templateText);
        $this->setId($templateId);

        return $this;
    }

    /**
     * Retrieve default templates from config
     *
     * @return array<string, DefaultTemplate>
     */
    public static function getDefaultTemplates(): array
    {
        if (self::$_defaultTemplates === null) {
            self::$_defaultTemplates = [];
            foreach (Mage::getConfig()->getNode(self::XML_PATH_TEMPLATE_EMAIL)->children() as $code => $node) {
                self::$_defaultTemplates[$code] = [
                    'label' => (string) $node->label,
                    'file' => (string) $node->file,
                    'type' => (string) $node->type,
                    '@' => array_map(strval(...), iterator_to_array($node->attributes())),
                ];
            }
        }

        return self::$_defaultTemplates;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function getDefaultTemplatesAsOptionsArray(): array
    {
        $options = [
            ['value' => '', 'label' => ''],
        ];

        $idLabel = [];
        foreach (self::getDefaultTemplates() as $templateId => $row) {
            $idLabel[$templateId] = Mage::helper($row['@']['module'] ?? 'adminhtml')->__($row['label']);
        }
        asort($idLabel);
        foreach ($idLabel as $templateId => $label) {
            $options[] = ['value' => $templateId, 'label' => $label];
        }

        return $options;
    }

    /**
     * Return template id
     * return int|null
     */
    #[\Override]
    public function getId(): int|string|null
    {
        return $this->getTemplateId();
    }

    /**
     * Set id of template. A template from the database has an integer id, and a default template from the
     * locale files has its string code.
     */
    #[\Override]
    public function setId(mixed $value): static
    {
        $this->setTemplateId($value);
        return $this;
    }

    /**
     * Return true if this template can be used for sending queue as main template. A template of a part of the
     * builder frame, such as a header, is not a whole email.
     */
    public function isValidForSend(): bool
    {
        return $this->getSenderName()
            && $this->getSenderEmail()
            && $this->getTemplateSubject()
            && $this->getOwnBuilderPart() === null;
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

    /**
     * Process email template code
     *
     * @param   array<string, mixed> $variables
     */
    public function getProcessedTemplate(array $variables = []): string
    {
        return $this->processTemplate($variables, false);
    }

    /**
     * Process this template as a part of the template that includes it with {{template config_path=...}}. A builder
     * template gives its content only: the template that includes it has the frame, and inlines the CSS of the
     * whole email.
     *
     * @param   array<string, mixed> $variables
     */
    public function getProcessedInclude(array $variables = []): string
    {
        return $this->processTemplate($variables, true);
    }

    /**
     * @param   array<string, mixed> $variables
     */
    protected function processTemplate(array $variables, bool $isInclude): string
    {
        $processor = $this->getTemplateFilter();
        $processor->setPlainTemplateMode($this->isPlain());

        if (!$this->_preprocessFlag) {
            $variables['this'] = $this;
        }

        if (isset($variables['subscriber']) && ($variables['subscriber'] instanceof Mage_Newsletter_Model_Subscriber)) {
            $processor->setStoreId($variables['subscriber']->getStoreId());
        }

        $this->resetEmailRenderers();
        // Run in the store of the design config, so that all the code below reads the correct store
        return $this->withDesignConfig(function () use ($processor, $variables, $isInclude): string {
            // Populate the variables array with store, store info, logo, etc. variables
            $variables = $this->_addEmailVariables($variables, $processor->getStoreId());

            $processor
                ->setTemplateProcessor($this->getTemplateByConfigPath(...))
                ->setIncludeProcessor($this->getInclude(...))
                ->setVariables($variables);

            // Filter the template text so that all HTML content will be present
            $text = $this->isBuilder() ? $this->renderBuilderText($isInclude) : $this->getTemplateText();
            $result = $processor->filter($text);
            $transport = new \Maho\DataObject(['html' => $result]);
            Mage::dispatchEvent('email_template_filter_after', [
                'template'  => $this,
                'variables' => $variables,
                'transport' => $transport,
            ]);
            $result = (string) $transport->getData('html');
            // If the {{inlinecss file=""}} directive was included in the template, grab filename to use for inlining
            $this->setInlineCssFile($processor->getInlineCssFile());
            if ($isInclude && $this->isBuilder()) {
                return $result;
            }
            // Now that all HTML has been assembled, run email through CSS inlining process
            return $this->getPreparedTemplateText($result);
        });
    }

    /**
     * Makes additional text preparations for HTML templates
     */
    public function getPreparedTemplateText(?string $html = null): ?string
    {
        if ($this->isPlain() && $html) {
            return $html;
        }
        if ($this->isPlain()) {
            return $this->getTemplateText();
        }

        return $this->_applyInlineCss($html);
    }

    /**
     * Get template code for include directive
     *
     * @param   array<string, mixed> $variables
     */
    public function getInclude(string $template, array $variables): string
    {
        $thisClass = self::class;
        $includeTemplate = new $thisClass();
        $includeTemplate->loadByCode($template);

        return $includeTemplate->getProcessedInclude($variables);
    }

    /**
     * Send mail to recipient
     *
     * @param   string|array<string>              $email        E-mail(s)
     * @param   string|array<string|null>|null    $name         receiver name(s)
     * @param   array<string, mixed>              $variables    template variables
     **/
    public function send(#[\SensitiveParameter] string|array|null $email, string|array|null $name = null, array $variables = []): bool
    {
        if (!$this->isValidForSend()) {
            Mage::logException(new Exception('This letter cannot be sent.'));
            return false;
        }

        $emails = array_values((array) $email);
        $names = is_array($name) ? $name : (array) $name;
        $names = array_values($names);
        foreach ($emails as $key => $email) {
            $names[$key] ??= (string) strstr($email, '@', true);
        }

        $variables['email'] = reset($emails);
        $variables['name'] = reset($names);

        $this->setUseAbsoluteLinks(true);

        // The email belongs to the store of its design config, so its event and its message are made there too
        return $this->withDesignConfig(fn(): bool => $this->renderAndDispatch($emails, $names, $variables));
    }

    /**
     * Render the email for $emails and $names, and send it or put it in the queue
     *
     * @param list<string> $emails
     * @param list<string> $names
     * @param array<string, mixed> $variables
     */
    private function renderAndDispatch(array $emails, array $names, array $variables): bool
    {
        $text = $this->getProcessedTemplate($variables);
        $subject = $this->getProcessedTemplateSubject($variables);

        $returnPathEmail = match ((int) Mage::getStoreConfig(self::XML_PATH_SENDING_SET_RETURN_PATH)) {
            1 => $this->getSenderEmail(),
            2 => (string) Mage::getStoreConfig(self::XML_PATH_SENDING_RETURN_PATH_EMAIL),
            default => null,
        };

        $recipients = [];
        foreach ($emails as $key => $recipientEmail) {
            $recipients[] = [$recipientEmail, $names[$key], Mage_Core_Model_Email_Queue::EMAIL_TYPE_TO];
        }
        foreach ($this->_bccEmails as $bccEmail) {
            $recipients[] = [$bccEmail, '', Mage_Core_Model_Email_Queue::EMAIL_TYPE_BCC];
        }

        $headers = new \Maho\DataObject();
        if ($this->getTemplateId()) {
            $headers->setData('X-Maho-Template', (string) $this->getTemplateId());
        }
        Mage::dispatchEvent('email_template_dispatch_before', [
            'template'  => $this,
            'variables' => $variables,
            'headers'   => $headers,
        ]);

        $queueMeta = $this->hasQueue() && $this->getQueue() instanceof Mage_Core_Model_Email_Queue
            ? $this->getQueue()
            : null;

        $message = new Mage_Core_Model_Email_SendMessage(
            subject: $subject,
            body: $text,
            isPlain: $this->isPlain(),
            fromEmail: $this->getSenderEmail(),
            fromName: $this->getSenderName(),
            recipients: $recipients,
            replyTo: $this->_replyToEmail,
            returnPath: $this->_returnPathEmail ?? $returnPathEmail,
            attachments: array_map(fn(\Mage_Core_Model_Email_Attachment $a): array => $a->toArray(), $this->_attachments),
            headers: $headers->getData(),
            entityId: $queueMeta?->getData('entity_id') !== null ? (int) $queueMeta->getData('entity_id') : null,
            entityType: $queueMeta?->getData('entity_type'),
            eventType: $queueMeta?->getData('event_type'),
        );

        // Developer mode shortcut: same builder, no queue, so errors surface immediately
        // and no worker is needed locally.
        if (Mage::getIsDeveloperMode()) {
            try {
                Mage::getSingleton('core/email_sendMessageHandler')->__invoke($message);
                return true;
            } catch (Throwable $e) {
                Mage::logException($e);
                return false;
            }
        }

        $dedupeKey = null;
        if ($queueMeta?->getIsForceCheck()) {
            $dedupeKey = md5(implode('|', [
                (string) $queueMeta->getData('entity_id'),
                (string) $queueMeta->getData('entity_type'),
                (string) $queueMeta->getData('event_type'),
                md5($text),
                md5(serialize($recipients)),
            ]));
        }

        try {
            \Maho\Queue\QueueManager::dispatch(
                $message,
                queue: $this->getQueueName() ?: Mage_Core_Model_Email_Queue::QUEUE_NAME,
                dedupeKey: $dedupeKey,
            );
            return true;
        } catch (Exception $e) {
            Mage::logException($e);
            return false;
        }
    }

    /**
     * Send transactional email to recipient
     *
     * @param   string|array{name: string, email: string} $sender sender information, can be declared as part of config path
     * @param   string|array<string> $email recipient email
     * @param   string|array<string|null>|null $name recipient name
     * @param   array<string, mixed> $vars variables which can be used in template
     *
     * @throws Mage_Core_Exception
     */
    public function sendTransactional(int|string|null $templateId, array|string|null $sender, #[\SensitiveParameter] array|string|null $email, array|string|null $name, ?array $vars = [], ?int $storeId = null): static
    {
        $this->setSentSuccess(false);
        if ($storeId !== null && $this->_designConfig === null) {
            // A caller that sets no design config renders the email in the store that it sends from
            $this->setDesignConfig(['area' => self::DEFAULT_DESIGN_AREA, 'store' => $storeId]);
        } elseif (($storeId === null) && $this->getDesignConfig()->getStore()) {
            $storeId = $this->getDesignConfig()->getStore();
        }

        if (is_numeric($templateId)) {
            $queue = $this->getQueue();
            $this->load($templateId);
            $this->setQueue($queue);
        } else {
            $localeCode = Mage::getStoreConfig('general/locale/code', $storeId);
            $this->loadDefault($templateId, $localeCode);
        }

        if (!$this->getId()) {
            throw Mage::exception('Mage_Core', Mage::helper('core')->__('Invalid transactional email code: %s', $templateId));
        }

        if (!is_array($sender)) {
            $this->setSenderName(Mage::getStoreConfig('trans_email/ident_' . $sender . '/name', $storeId));
            $this->setSenderEmail(Mage::getStoreConfig('trans_email/ident_' . $sender . '/email', $storeId));
        } else {
            $this->setSenderName($sender['name']);
            $this->setSenderEmail($sender['email']);
        }

        $vars['store'] ??= Mage::app()->getStore($storeId);
        $this->setSentSuccess($this->send($email, $name, $vars));
        return $this;
    }

    /**
     * Process email subject
     *
     * @param   array<string, mixed> $variables
     */
    public function getProcessedTemplateSubject(array $variables): string
    {
        $processor = $this->getTemplateFilter();

        if (!$this->_preprocessFlag) {
            $variables['this'] = $this;
        }

        $processor->setVariables($variables);

        return $this->withDesignConfig(fn(): string => $processor->filter($this->getTemplateSubject()));
    }

    /**
     * @param string|list<string> $bcc
     */
    public function addBcc(array|string $bcc): static
    {
        if (is_array($bcc)) {
            foreach ($bcc as $email) {
                $this->_bccEmails[] = $email;
            }
        } elseif ($bcc) {
            $this->_bccEmails[] = $bcc;
        }
        return $this;
    }

    /**
     * Set the attachments to add to the email
     *
     * @param Mage_Core_Model_Email_Attachment[] $attachments
     */
    public function setAttachments(array $attachments): static
    {
        $this->_attachments = $attachments;
        return $this;
    }

    /**
     * @return Mage_Core_Model_Email_Attachment[]
     */
    public function getAttachments(): array
    {
        return $this->_attachments;
    }

    public function setReturnPath(#[\SensitiveParameter] string $email): static
    {
        $this->_returnPathEmail = $email;
        return $this;
    }

    /**
     * Add Reply-To header
     */
    public function setReplyTo(#[\SensitiveParameter] string $email): static
    {
        $this->_replyToEmail = $email;
        return $this;
    }

    /**
     * Parse variables string into array of variables
     *
     * @return array<array-key, mixed> the decoded JSON object: the label of each variable, by variable directive
     */
    protected function _parseVariablesString(?string $variablesString): array
    {
        $variables = [];
        if ($variablesString) {
            $variablesString = str_replace("\n", '', $variablesString);
            $variables = Mage::helper('core')->jsonDecode($variablesString);
        }
        return is_array($variables) ? $variables : [];
    }

    /**
     * @param bool $withGroup if true wrap variable options in group
     * @return list<array{value: string, label: string}>|array{label: string, value: list<array{value: string, label: string}>}
     */
    public function getVariablesOptionArray(bool $withGroup = false): array
    {
        $optionArray = [];
        $variables = $this->_parseVariablesString($this->getData('orig_template_variables'));
        if ($variables !== []) {
            foreach ($variables as $value => $label) {
                if (!is_scalar($label)) {
                    continue;
                }
                $optionArray[] = [
                    'value' => '{{' . $value . '}}',
                    'label' => Mage::helper('core')->__((string) $label),
                ];
            }
            if ($withGroup) {
                $optionArray = [
                    'label' => Mage::helper('core')->__('Template Variables'),
                    'value' => $optionArray,
                ];
            }
        }
        return $optionArray;
    }

    /**
     * The name must be set, and no other template can have it.
     *
     * @throws Mage_Core_Exception_Conflict when another template has the name
     * @throws Mage_Core_Exception_Input when the name is empty
     */
    #[\Override]
    protected function _beforeSave(): static
    {
        $helper = Mage::helper('core');
        $code = trim((string) $this->getTemplateCode());
        $this->setTemplateCode($code);
        if ($code === '') {
            throw new Mage_Core_Exception_Input()
                ->addError('template_code', $helper->__('The template Name must not be empty.'));
        }
        $this->assertCodeNotInUse();
        return parent::_beforeSave();
    }

    /**
     * @throws Mage_Core_Exception_Conflict when another template has the name of this template
     */
    public function assertCodeNotInUse(): void
    {
        if ($this->_getResource()->checkCodeUsage($this)) {
            throw new Mage_Core_Exception_Conflict(
                Mage::helper('core')->__("An email template with code '%s' already exists", trim((string) $this->getTemplateCode())),
            );
        }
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

    public function getModifiedAt(): ?string
    {
        $value = $this->getData('modified_at');
        return $value === null ? null : (string) $value;
    }

    public function setModifiedAt(?string $value): static
    {
        return $this->setData('modified_at', $value);
    }

    public function getOrigTemplateCode(): ?string
    {
        $value = $this->getData('orig_template_code');
        return $value === null ? null : (string) $value;
    }

    public function setOrigTemplateCode(?string $value): static
    {
        return $this->setData('orig_template_code', $value);
    }

    public function getOrigTemplateVariables(): ?string
    {
        $value = $this->getData('orig_template_variables');
        return $value === null ? null : (string) $value;
    }

    public function setOrigTemplateVariables(?string $value): static
    {
        return $this->setData('orig_template_variables', $value);
    }

    public function getQueue(): ?Mage_Core_Model_Email_Queue
    {
        return $this->getData('queue');
    }

    public function setQueue(?Mage_Core_Model_Email_Queue $value): static
    {
        return $this->setData('queue', $value);
    }

    public function getQueueName(): ?string
    {
        $value = $this->getData('queue_name');
        return $value === null ? null : (string) $value;
    }

    public function setQueueName(?string $value): static
    {
        return $this->setData('queue_name', $value);
    }

    public function getSenderEmail(): ?string
    {
        $value = $this->getData('sender_email');
        return $value === null ? null : (string) $value;
    }

    public function setSenderEmail(?string $value): static
    {
        return $this->setData('sender_email', $value);
    }

    public function getSenderName(): ?string
    {
        $value = $this->getData('sender_name');
        return $value === null ? null : (string) $value;
    }

    public function setSenderName(?string $value): static
    {
        return $this->setData('sender_name', $value);
    }

    public function getSentSuccess(): ?bool
    {
        $value = $this->getData('sent_success');
        return $value === null ? null : (bool) $value;
    }

    public function setSentSuccess(?bool $value = true): static
    {
        return $this->setData('sent_success', $value);
    }

    public function getTemplateActual(): ?int
    {
        $value = $this->getData('template_actual');
        return $value === null ? null : (int) $value;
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

    public function getTemplateId(): int|string|null
    {
        return $this->getData('template_id');
    }

    public function setTemplateId(int|string|null $value): static
    {
        return $this->setData('template_id', $value);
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

    public function getUseAbsoluteLinks(): ?bool
    {
        $value = $this->getData('use_absolute_links');
        return $value === null ? null : (bool) $value;
    }

    public function setUseAbsoluteLinks(?bool $value = true): static
    {
        return $this->setData('use_absolute_links', $value);
    }

}
