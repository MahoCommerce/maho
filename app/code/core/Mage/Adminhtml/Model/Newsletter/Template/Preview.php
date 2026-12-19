<?php

/**
 * Live preview of a builder newsletter, for the newsletter template form and the newsletter queue form.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Model_Newsletter_Template_Preview extends Mage_Adminhtml_Model_Email_Template_Preview
{
    /** The fields of the forms, and the fields of the email template that they fill. */
    public const array FORM_FIELDS = ['subject' => 'template_subject', 'text' => 'template_text'];

    #[\Override]
    public function prepare(array $post): array
    {
        $data = [];
        foreach ($this->pick($post, array_keys(self::FORM_FIELDS)) as $field => $value) {
            $data[self::FORM_FIELDS[$field]] = $value;
        }
        return ['data' => $data, 'warnings' => []];
    }

    /**
     * The queue sends a newsletter with the template filter and the footer of the newsletter, so the preview uses them too.
     */
    #[\Override]
    protected function createTemplate(): Mage_Core_Model_Email_Template
    {
        return parent::createTemplate()
            ->setTemplateFilter(Mage::helper('newsletter')->getTemplateProcessor())
            ->setBuilderFooter(Mage_Core_Model_Email_Template_Abstract::BUILDER_NEWSLETTER_FOOTER);
    }
}
