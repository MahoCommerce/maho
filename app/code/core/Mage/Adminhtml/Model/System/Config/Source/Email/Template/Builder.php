<?php

/**
 * The email templates that the email builder can use as a header or a footer: the default one and the builder templates.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Model_System_Config_Source_Email_Template_Builder extends Mage_Adminhtml_Model_System_Config_Source_Email_Template
{
    #[\Override]
    public function toOptionArray(): array
    {
        $builderIds = array_map(intval(...), Mage::getResourceModel('core/email_template_collection')
            ->addFieldToFilter('template_type', Mage_Core_Model_Template::TYPE_BUILDER)
            ->getAllIds());

        return array_values(array_filter(
            parent::toOptionArray(),
            fn(array $option): bool => !is_numeric($option['value']) || in_array((int) $option['value'], $builderIds, true),
        ));
    }
}
