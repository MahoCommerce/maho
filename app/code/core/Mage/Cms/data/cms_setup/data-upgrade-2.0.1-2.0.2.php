<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Cms
 */

declare(strict_types=1);

// The header and the footers of the emails of the email builder. A store that already has a block
// with one of these identifiers keeps it. The links use {{config}} and {{store}}, because the save sanitizer
// keeps a directive inside an attribute only when the CMS filter has it, and {{var}} is not one of them.
$blocks = [
    Mage_Cms_Model_Block::EMAIL_HEADER => [
        'title' => 'Email Header',
        'content' => '<p style="text-align: center">{{var logo_html}}</p>',
    ],
    Mage_Cms_Model_Block::EMAIL_FOOTER => [
        'title' => 'Email Footer',
        'content' => <<<'HTML'
            <p style="text-align: center"><strong>{{var store.getFrontendName()}}</strong></p>
            <p style="text-align: center"><a href="mailto:{{config path="trans_email/ident_support/email"}}">{{var store_email}}</a></p>
            <p style="text-align: center">{{depend store_phone}}<a href="tel:{{config path="general/store_information/phone"}}">{{var store_phone}}</a>{{/depend}}</p>
            <p style="text-align: center">{{depend store_hours}}{{var store_hours}}{{/depend}}</p>
            HTML,
    ],
    Mage_Cms_Model_Block::NEWSLETTER_FOOTER => [
        'title' => 'Newsletter Footer',
        'content' => '<p style="text-align: center">You get this email because you subscribed to the newsletter of '
            . '{{var store.getFrontendName()}}. <a href="{{store url="newsletter/subscriber/unsubscribe" '
            . 'id=$subscriber.id code=$subscriber.code}}">Unsubscribe</a></p>',
    ],
];

foreach ($blocks as $identifier => $data) {
    $exists = Mage::getResourceModel('cms/block_collection')
        ->addFieldToFilter('identifier', $identifier)
        ->getSize();
    if ($exists) {
        continue;
    }
    Mage::getModel('cms/block')->setData([
        ...$data,
        'identifier' => $identifier,
        'is_active' => 1,
        'stores' => [Mage_Core_Model_App::ADMIN_STORE_ID],
    ])->save();
}
