<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

/**
 * Email information model
 * Email message may contain addresses in any of these three fields:
 *  -To:  Primary recipients
 *  -Cc:  Carbon copy to secondary recipients and other interested parties
 *  -Bcc: Blind carbon copy to tertiary recipients who receive the message
 *        without anyone else (including the To, Cc, and Bcc recipients) seeing who the tertiary recipients are
 */
class Mage_Core_Model_Email_Info extends \Maho\DataObject
{
    /**
     * Name list of "Bcc" recipients
     *
     * @var list<string|null>
     */
    protected array $_bccNames = [];

    /**
     * Email list of "Bcc" recipients
     *
     * @var list<string>
     */
    protected array $_bccEmails = [];

    /**
     * Name list of "To" recipients
     *
     * @var list<string|null>
     */
    protected array $_toNames = [];

    /**
     * Email list of "To" recipients
     *
     * @var list<string>
     */
    protected array $_toEmails = [];

    /**
     * List of attachments to add to the email
     *
     * @var Mage_Core_Model_Email_Attachment[]
     */
    protected array $_attachments = [];

    /**
     * Add new "Bcc" recipient to current email
     *
     * @param string $email
     * @param string|null $name
     * @return $this
     */
    public function addBcc(#[\SensitiveParameter] $email, $name = null): static
    {
        $this->_bccNames[] = $name;
        $this->_bccEmails[] = $email;
        return $this;
    }

    /**
     * Add new "To" recipient to current email. When $email is an array, add each address in it with $name.
     * Skip an empty address, so that the other recipients still get the email.
     *
     * @param string|array<string>|null $email
     */
    public function addTo(#[\SensitiveParameter] string|array|null $email, ?string $name = null): static
    {
        foreach (is_array($email) ? $email : [$email] as $address) {
            if ($address === null || $address === '') {
                continue;
            }
            $this->_toNames[] = $name;
            $this->_toEmails[] = $address;
        }
        return $this;
    }

    /**
     * Add an attachment to the current email
     *
     * @return $this
     */
    public function addAttachment(Mage_Core_Model_Email_Attachment $attachment): static
    {
        $this->_attachments[] = $attachment;
        return $this;
    }

    /**
     * Add a lazily-generated PDF document attachment
     *
     * @return $this
     */
    public function addPdfAttachment(string $sourceModel, string $entityModel, int $entityId, string $filename): static
    {
        return $this->addAttachment(
            new Mage_Core_Model_Email_Attachment($sourceModel, $entityModel, $entityId, $filename),
        );
    }

    /**
     * Get the list of attachments
     *
     * @return Mage_Core_Model_Email_Attachment[]
     */
    public function getAttachments(): array
    {
        return $this->_attachments;
    }

    /**
     * Get the name list of "Bcc" recipients
     *
     * @return list<string|null>
     */
    public function getBccNames(): array
    {
        return $this->_bccNames;
    }

    /**
     * Get the email list of "Bcc" recipients
     *
     * @return list<string>
     */
    public function getBccEmails(): array
    {
        return $this->_bccEmails;
    }

    /**
     * Get the name list of "To" recipients
     *
     * @return list<string|null>
     */
    public function getToNames(): array
    {
        return $this->_toNames;
    }

    /**
     * Get the email list of "To" recipients
     *
     * @return list<string>
     */
    public function getToEmails(): array
    {
        return $this->_toEmails;
    }
}
