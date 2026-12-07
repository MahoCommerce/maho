<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

class Mage_Core_Model_Email_Template_Mailer extends \Maho\DataObject
{
    /**
     * List of email infos
     * @see Mage_Core_Model_Email_Info
     *
     * @var list<Mage_Core_Model_Email_Info>
     */
    protected array $_emailInfos = [];

    /**
     * Add new email info to corresponding list
     *
     * @return $this
     */
    public function addEmailInfo(Mage_Core_Model_Email_Info $emailInfo): static
    {
        $this->_emailInfos[] = $emailInfo;
        return $this;
    }

    /**
     * Send all emails from email list
     * @see self::$_emailInfos
     *
     * @return $this
     */
    public function send(): static
    {
        /** @var Mage_Core_Model_Email_Template $emailTemplate */
        $emailTemplate = Mage::getModel('core/email_template');
        // Send all emails from corresponding list
        while (!empty($this->_emailInfos)) {
            $emailInfo = array_pop($this->_emailInfos);
            // Handle "Bcc" recipients of the current email
            $emailTemplate->addBcc($emailInfo->getBccEmails());
            // Set (reset) the current email's attachments so they don't leak to the next recipient
            $emailTemplate->setAttachments($emailInfo->getAttachments());
            // Set required design parameters and delegate email sending to Mage_Core_Model_Email_Template
            $emailTemplate
                ->setDesignConfig(['area' => Mage_Core_Model_App_Area::AREA_FRONTEND, 'store' => $this->getStoreId()])
                ->setQueue($this->getQueue())
                ->sendTransactional(
                    $this->getTemplateId(),
                    $this->getSender(),
                    $emailInfo->getToEmails(),
                    $emailInfo->getToNames(),
                    $this->getTemplateParams(),
                    $this->getStoreId(),
                );
        }
        return $this;
    }

    /**
     * Set email sender
     *
     * @param string|array{name: string, email: string}|null $sender
     */
    public function setSender(string|array|null $sender): static
    {
        return $this->setData('sender', $sender);
    }

    /**
     * Get email sender
     *
     * @return string|array{name: string, email: string}|null
     */
    public function getSender(): string|array|null
    {
        return $this->getData('sender');
    }

    /**
     * Set store id
     *
     * @param int $storeId
     * @return $this
     */
    public function setStoreId(int|string|null $storeId): static
    {
        return $this->setData('store_id', $storeId);
    }

    /**
     * Get store id
     *
     * @return int|null
     */
    public function getStoreId(): int|string|null
    {
        return $this->_getData('store_id');
    }

    /**
     * Set template id
     *
     * @param int|array<mixed> $templateId
     * @return $this
     */
    public function setTemplateId(array|int|string|null $templateId): static
    {
        return $this->setData('template_id', $templateId);
    }

    /**
     * Get template id
     */
    public function getTemplateId(): int|string|null
    {
        return $this->getData('template_id');
    }

    /**
     * Set template parameters
     *
     * @param array<string, mixed> $templateParams
     */
    public function setTemplateParams(array $templateParams): static
    {
        return $this->setData('template_params', $templateParams);
    }

    /**
     * Get template parameters
     *
     * @return array<string, mixed>|null
     */
    public function getTemplateParams(): ?array
    {
        return $this->getData('template_params');
    }

    public function getQueue(): ?Mage_Core_Model_Email_Queue
    {
        return $this->getData('queue');
    }

    public function setQueue(?Mage_Core_Model_Email_Queue $value): static
    {
        return $this->setData('queue', $value);
    }

}
