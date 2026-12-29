<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Contacts
 */

declare(strict_types=1);

namespace Mage\Contacts\Api;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Post;

#[ApiResource(
    shortName: 'ContactForm',
    description: 'Contact form submission and configuration',
    operations: [
        new Get(
            uriTemplate: '/contact/config',
            name: 'contact_config',
            provider: ContactFormProvider::class,
            security: 'true',
            description: 'Get contact form configuration (CAPTCHA provider, site key, honeypot)',
        ),
        new Post(
            uriTemplate: '/contact',
            name: 'submit_contact',
            status: 200,
            processor: ContactFormProcessor::class,
            security: 'true',
            description: 'Submit a contact form message',
        ),
    ],
    security: 'true',
    // No MCP tools: a public endpoint that emails the merchant is a spam vector, and
    // an agent operating the store has no reason to email it.
    mcp: [],
)]
class ContactForm extends \Maho\ApiPlatform\Resource
{
    #[ApiProperty(identifier: true)]
    public ?string $id = 'contact';

    #[ApiProperty(description: 'Contact name', readable: false, writable: true)]
    public ?string $name = null;

    #[ApiProperty(description: 'Contact email', readable: false, writable: true)]
    public ?string $email = null;

    #[ApiProperty(description: 'Message body', readable: false, writable: true)]
    public ?string $comment = null;

    #[ApiProperty(description: 'Phone number', readable: false, writable: true)]
    public ?string $telephone = null;

    #[ApiProperty(description: 'CAPTCHA token from client-side widget', readable: false, writable: true)]
    public ?string $captchaToken = null;

    #[ApiProperty(description: 'Whether the contact form is enabled')]
    public bool $enabled = false;

    #[ApiProperty(description: 'CAPTCHA provider that the store uses: none, altcha, or the name that a CAPTCHA module gives')]
    public ?string $captchaProvider = null;

    #[ApiProperty(description: 'Public key for the CAPTCHA widget, when the provider has one')]
    public ?string $captchaSiteKey = null;

    #[ApiProperty(description: 'URL of the challenge for the CAPTCHA widget, when the provider has one (Altcha)')]
    public ?string $captchaChallengeUrl = null;

    #[ApiProperty(description: 'Honeypot field name if enabled, null otherwise')]
    public ?string $honeypotField = null;

    #[ApiProperty(description: 'Whether the submission was successful')]
    public ?bool $success = null;

    #[ApiProperty(description: 'Response message')]
    public ?string $message = null;
}
