<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Newsletter
 */

declare(strict_types=1);

namespace Mage\Newsletter\Api;

use ApiPlatform\Metadata\ApiProperty;
use Maho\ApiPlatform\Metadata\EnumSource;
use Maho\Config\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GraphQl\Mutation;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use ApiPlatform\Metadata\Post;
use Maho\ApiPlatform\CrudResource;
use Maho\ApiPlatform\GraphQl\CustomQueryResolver;

#[ApiResource(
    mahoId: 'newsletter',
    mahoSection: 'Other',
    mahoOperations: ['read' => 'View Status', 'write' => 'Subscribe/Unsubscribe'],
    mahoCustomerScoped: true,
    shortName: 'Newsletter',
    description: 'View subscription status, subscribe/unsubscribe',
    operations: [
        new Get(
            uriTemplate: '/newsletter/status',
            name: 'status_rest',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('newsletter/read')",
            description: 'Get subscription status for authenticated customer',
        ),
        new Post(
            uriTemplate: '/newsletter/subscribe',
            name: 'subscribe_rest',
            status: 200,
            security: 'true',
            description: 'Subscribe to newsletter',
        ),
        new Post(
            uriTemplate: '/newsletter/unsubscribe',
            name: 'unsubscribe_rest',
            status: 200,
            security: 'true',
            description: 'Unsubscribe from newsletter',
        ),
    ],
    graphQlOperations: [
        // Admin/API only: the generic by-ID query has no per-record ownership
        // check (it falls through to CrudProvider::provideItem), so exposing it
        // to ROLE_CUSTOMER would let any logged-in customer read every subscriber's
        // email/customerId by iterating IDs. Customers use the `status` query.
        new Query(name: 'item_query', description: 'Get newsletter subscription', security: "is_granted('ROLE_ADMIN') or is_granted('newsletter/read')"),
        new QueryCollection(name: 'collection_query', description: 'Get newsletter subscriptions', security: "is_granted('ROLE_ADMIN') or is_granted('newsletter/read')"),
        new Query(
            name: 'status',
            args: [],
            description: 'Get subscription status for authenticated customer',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('newsletter/read')",
            resolver: CustomQueryResolver::class,
        ),
        new Mutation(
            security: 'true',
            name: 'subscribe',
            args: [
                'email' => ['type' => 'String'],
                'storeId' => ['type' => 'Int', 'description' => 'Store view to subscribe on (defaults to the ambient store)'],
                'captchaToken' => ['type' => 'String', 'description' => 'CAPTCHA token from the client-side widget, when the store uses a CAPTCHA'],
            ],
            description: 'Subscribe to newsletter',
        ),
        new Mutation(
            security: 'true',
            name: 'unsubscribe',
            args: ['email' => ['type' => 'String']],
            description: 'Unsubscribe from newsletter',
        ),
    ],
    provider: NewsletterProvider::class,
    processor: NewsletterProcessor::class,
)]
class NewsletterSubscription extends CrudResource
{
    public const string MODEL = 'newsletter/subscriber';

    /** Admin ACL gate. Mirrors backend Mage_Adminhtml_Newsletter_SubscriberController. */
    public const string ADMIN_RESOURCE = \Mage_Adminhtml_Newsletter_SubscriberController::ADMIN_RESOURCE;

    #[ApiProperty(writable: false, identifier: true)]
    public ?int $subscriberId = null;

    #[ApiProperty(extraProperties: ['modelField' => 'subscriber_email'])]
    public ?string $email = null;

    public ?int $customerId = null;

    /** Writable on subscribe only; defaults to the ambient store */
    public ?int $storeId = null;

    #[ApiProperty(description: 'CAPTCHA token from the client-side widget, when the store uses a CAPTCHA', readable: false, extraProperties: ['computed' => true])]
    public ?string $captchaToken = null;

    #[ApiProperty(writable: false)]
    public ?string $changeStatusAt = null;

    #[ApiProperty(writable: false, extraProperties: [EnumSource::KEY => ['subscribed', 'not_active', 'unsubscribed', 'unconfirmed'], 'computed' => true])]
    public string $status = '';

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public bool $isSubscribed = false;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $message = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public bool $confirmationRequired = false;

    public static function mapStatus(int $status): string
    {
        return match ($status) {
            \Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED => 'subscribed',
            \Mage_Newsletter_Model_Subscriber::STATUS_NOT_ACTIVE => 'not_active',
            \Mage_Newsletter_Model_Subscriber::STATUS_UNSUBSCRIBED => 'unsubscribed',
            \Mage_Newsletter_Model_Subscriber::STATUS_UNCONFIRMED => 'unconfirmed',
            default => 'unknown',
        };
    }

    public static function afterLoad(self $dto, object $model): void
    {
        $dto->isSubscribed = (bool) $model->isSubscribed();
        $dto->status = self::mapStatus((int) $model->getSubscriberStatus());
    }
}
