<?php

/**
 * The email that a newsletter queue sends to one subscriber: an email template with the template filter and the
 * footer of the newsletter.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Newsletter
 */

declare(strict_types=1);

class Mage_Newsletter_Model_Email extends Mage_Core_Model_Email_Template
{
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setTemplateFilter(Mage::helper('newsletter')->getTemplateProcessor());
    }

    #[\Override]
    protected function getBuilderFooterPart(): string
    {
        return self::BUILDER_NEWSLETTER_FOOTER;
    }

    /**
     * Get the newsletter template with the code $template, as the preview of a newsletter does. When no
     * newsletter template has that code, get the email template with that code.
     *
     * @param array<string, mixed> $variables
     */
    #[\Override]
    public function getInclude(string $template, array $variables): string
    {
        $newsletter = Mage::getModel('newsletter/template')->loadByCode($template);

        return $newsletter->getId() ? $newsletter->getProcessedInclude($variables) : parent::getInclude($template, $variables);
    }
}
