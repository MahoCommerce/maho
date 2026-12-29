<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Review
 */

declare(strict_types=1);

namespace Mage\Review\Api;

use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\ApiProperty;
use Maho\ApiPlatform\Metadata\EnumSource;
use Maho\Config\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\GraphQl\Mutation;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use Maho\ApiPlatform\CrudResource;

#[ApiResource(
    mahoSection: 'Customers',
    mahoOperations: ['read' => 'View', 'write' => 'Submit'],
    mahoCustomerScoped: true,
    shortName: 'Review',
    description: 'View and submit product reviews',
    operations: [
        new GetCollection(
            uriTemplate: '/products/{productId}/reviews',
            uriVariables: [
                'productId' => new Link(toProperty: 'productId'),
            ],
            security: 'true',
            description: 'Get reviews for a product',
            paginationItemsPerPage: 10,
        ),
        new Get(
            uriTemplate: '/reviews/{id}',
            security: 'true',
            description: 'Get a single review',
        ),
        new Post(
            uriTemplate: '/products/{productId}/reviews',
            uriVariables: [
                'productId' => new Link(toProperty: 'productId'),
            ],
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('reviews/write')",
            description: 'Submit a review for a product (requires authentication)',
        ),
        new GetCollection(
            uriTemplate: '/customers/me/reviews',
            name: 'my_reviews',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('reviews/read')",
            description: 'Get current customer submitted reviews',
            paginationEnabled: false,
        ),
        // Moderation queue: backend callers with reviews/read see all
        // reviews across stores (optional ?status= filter); everyone else gets
        // an empty list, so the route can stay publicly routable.
        new GetCollection(
            uriTemplate: '/reviews',
            name: 'list_reviews',
            security: 'true',
            description: 'List reviews across stores, newest first (admin/service tokens with reviews/read; optional status=pending|approved|not_approved filter)',
            paginationItemsPerPage: 10,
        ),
        // Moderation: deliberately no ROLE_CUSTOMER in the expression, and the
        // permission voter only grants 'reviews/write' to API-key users, so
        // customer tokens can never reach the status write path.
        new Patch(
            uriTemplate: '/reviews/{id}',
            security: "is_granted('ROLE_ADMIN') or is_granted('reviews/write')",
            description: 'Moderate a review: set status to approved, pending or not_approved, and/or the stores that show it (admin/service tokens only). The text of the customer cannot change',
            // The processor loads the record itself
            read: false,
        ),
    ],
    graphQlOperations: [
        new Query(
            security: 'true',
            name: 'item_query',
            description: 'Get a review by ID',
        ),
        new QueryCollection(
            security: 'true',
            name: 'collection_query',
            description: 'Get reviews',
            extraArgs: [
                'status' => ['type' => 'String', 'description' => 'Only the reviews with this status: pending, approved or not_approved'],
            ],
        ),
        // Named 'product' → field `productReviews` (not `productReviewsReviews`).
        new QueryCollection(
            security: 'true',
            name: 'product',
            description: 'Get reviews for a product',
            args: [
                'productId' => ['type' => 'Int!', 'description' => 'Product ID'],
                'page' => ['type' => 'Int', 'description' => 'Page number'],
                'pageSize' => ['type' => 'Int', 'description' => 'Reviews per page'],
            ],
        ),
        // Named 'my' → field `myReviews`; 'submit' → `submitReview`.
        new QueryCollection(
            name: 'my',
            description: 'Get current customer submitted reviews',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('reviews/read')",
        ),
        new Mutation(
            name: 'submit',
            description: 'Submit a product review',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('reviews/write')",
            args: [
                'productId' => ['type' => 'Int!', 'description' => 'Product ID'],
                'title' => ['type' => 'String!', 'description' => 'Review title/summary'],
                'detail' => ['type' => 'String!', 'description' => 'Review content'],
                'nickname' => ['type' => 'String!', 'description' => 'Reviewer nickname'],
                'rating' => ['type' => 'Int', 'description' => 'Stars from 1 to 5. Without it, the review has no vote, as on the storefront form'],
                'captchaToken' => ['type' => 'String', 'description' => 'CAPTCHA token from the client-side widget, when the store uses a CAPTCHA'],
            ],
        ),
    ],
    provider: ReviewProvider::class,
    processor: ReviewProcessor::class,
)]
class Review extends CrudResource
{
    public const string MODEL = 'review/review';

    /** Admin ACL gate. No backend ReviewController declares ADMIN_RESOURCE; use the standard reviews path. */
    public const string ADMIN_RESOURCE = 'catalog/reviews_ratings/reviews';

    #[ApiProperty(writable: false, identifier: true)]
    public ?int $id = null;

    #[ApiProperty(identifier: false, extraProperties: ['modelField' => 'entity_pk_value'])]
    public ?int $productId = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $productName = null;

    public string $title = '';
    public string $detail = '';
    public string $nickname = '';

    /** On a read, the average of the votes. On a submit, the stars from 1 to 5, or none for a review with no vote. */
    #[ApiProperty(extraProperties: ['computed' => true])]
    public ?int $rating = null;

    #[ApiProperty(description: 'CAPTCHA token from the client-side widget, when the store uses a CAPTCHA', readable: false, extraProperties: ['computed' => true])]
    public ?string $captchaToken = null;

    /** approved | pending | not_approved. Writable through the moderation Patch only; submit always forces pending. */
    #[ApiProperty(securityPostDenormalize: "is_granted('ROLE_ADMIN') or is_granted('reviews/write')", extraProperties: [EnumSource::KEY => ['approved', 'pending', 'not_approved'], 'computed' => true])]
    public ?string $status = null;

    #[ApiProperty(writable: false)]
    public ?string $createdAt = null;

    /**
     * Per-rating breakdown from the rating votes.
     *
     * @var array<int, array{code: string, value: int, percent: float}>|null
     */
    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?array $ratings = null;

    /**
     * Store ids the review is assigned to. Writable on the moderation Patch only
     * (accepts store ids, codes, or ['all']); public submit ignores it and
     * always assigns the current store.
     *
     * @var array<int|string>|null
     */
    #[ApiProperty(securityPostDenormalize: "is_granted('ROLE_ADMIN') or is_granted('reviews/write')", extraProperties: ['computed' => true])]
    public ?array $stores = null;

    // Not serialized in responses: the author's internal customer id has no
    // client use and would link public reviews to specific accounts. It is set
    // server-side from the authenticated session on submit, never from input.
    #[ApiProperty(readable: false, writable: false)]
    public ?int $customerId = null;

    public static function afterLoad(self $dto, object $model): void
    {
        $statusId = (int) $model->getStatusId();
        $dto->status = match ($statusId) {
            \Mage_Review_Model_Review::STATUS_APPROVED => 'approved',
            \Mage_Review_Model_Review::STATUS_PENDING => 'pending',
            \Mage_Review_Model_Review::STATUS_NOT_APPROVED => 'not_approved',
            default => 'pending',
        };

        // Collection reads set the votes via addRateVotes(); single-model loads
        // don't, so fetch them here to keep the breakdown available everywhere.
        $ratingVotes = $model->getRatingVotes();
        if ($ratingVotes === null && $model->getId() && \Mage::helper('review')->isModuleEnabled('Mage_Rating')) {
            $storeId = (int) \Mage::app()->getStore()->getId();
            $ratingVotes = \Mage::getModel('rating/rating_option_vote')
                ->getResourceCollection()
                ->setReviewFilter((int) $model->getId())
                ->setStoreFilter($storeId)
                ->addRatingInfo($storeId)
                ->load();
        }

        $rating = null;
        $ratings = [];
        if ($ratingVotes && count($ratingVotes) > 0) {
            $totalPercent = 0;
            foreach ($ratingVotes as $vote) {
                $totalPercent += (float) $vote->getPercent();
                $ratings[] = [
                    'code' => (string) $vote->getRatingCode(),
                    'value' => (int) $vote->getValue(),
                    'percent' => (float) $vote->getPercent(),
                ];
            }
            $rating = max(1, min(5, (int) round(($totalPercent / count($ratingVotes)) / 20)));
        }
        $dto->ratings = $ratings;
        $dto->rating = $rating;

        $stores = $model->getData('stores');
        if (!is_array($stores)) {
            $resource = \Mage::getSingleton('core/resource');
            $read = $resource->getConnection('core_read');
            $select = $read->select()
                ->from($resource->getTableName('review/review_store'), ['store_id'])
                ->where('review_id = ?', (int) $model->getId());
            $stores = $read->fetchCol($select);
        }
        $dto->stores = array_map(intval(...), $stores);
    }
}
