<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

/**
 * API v2 Review Moderation Tests (WRITE)
 *
 * Status changes must be possible for admin/service tokens and impossible for
 * customer tokens. Also covers the ratings breakdown and stores read fields.
 *
 * A single submitted review is shared across tests: review submission is
 * rate-limited (10/hour per customer and per IP), so each test creating its
 * own review would eat into the shared budget of the whole suite run.
 *
 * @group write
 */

afterAll(function (): void {
    cleanupTestData();
});

function pestModerationReviewId(): int
{
    static $id = null;
    if ($id !== null) {
        return $id;
    }

    $productId = fixtures('product_id');

    $response = apiPost("/api/rest/v2/products/{$productId}/reviews", [
        'title' => 'Moderation test ' . uniqid(),
        'detail' => 'Automated review created to exercise the moderation endpoint.',
        'nickname' => 'PestModeration',
        'rating' => 4,
    ], customerToken());

    expect($response['status'])->toBeIn([200, 201]);
    expect($response['json']['status'])->toBe('pending');
    $id = (int) $response['json']['id'];
    expect($id)->toBeGreaterThan(0);
    trackCreated('review', $id);

    return $id;
}

describe('Review moderation', function (): void {

    it('denies status changes with a customer token', function (): void {
        $reviewId = pestModerationReviewId();

        $response = apiPatch("/api/rest/v2/reviews/{$reviewId}", [
            'status' => 'approved',
        ], customerToken());

        expect($response['status'])->toBeForbidden();

        // The review is still pending (author may read their own pending review).
        $get = apiGet("/api/rest/v2/reviews/{$reviewId}", customerToken());
        expect($get['status'])->toBe(200);
        expect($get['json']['status'])->toBe('pending');
    });

    it('denies status changes without the reviews/write permission', function (): void {
        $response = apiPatch('/api/rest/v2/reviews/' . pestModerationReviewId(), [
            'status' => 'approved',
        ], serviceToken(['cms-pages/write']));

        expect($response['status'])->toBeForbidden();
    });

    it('lets a service token approve the pending review', function (): void {
        $reviewId = pestModerationReviewId();
        $token = serviceToken(['reviews/write', 'reviews/read']);

        $approve = apiPatch("/api/rest/v2/reviews/{$reviewId}", [
            'status' => 'approved',
        ], $token);

        expect($approve['status'])->toBe(200);
        expect($approve['json']['status'])->toBe('approved');

        $get = apiGet("/api/rest/v2/reviews/{$reviewId}", $token);
        expect($get['status'])->toBe(200);
        expect($get['json']['status'])->toBe('approved');

        // Read enrichments: per-rating breakdown and assigned stores.
        expect($get['json']['ratings'])->toBeArray();
        expect($get['json']['stores'])->toBeArray();
        expect($get['json']['stores'])->not->toBeEmpty();
        if ($get['json']['ratings'] !== []) {
            expect($get['json']['ratings'][0])->toHaveKeys(['code', 'value', 'percent']);
        }
    });

    it('keeps the status when a moderation Patch only touches stores', function (): void {
        // Approved by the previous test; a stores-only body must not demote it.
        $reviewId = pestModerationReviewId();
        $token = serviceToken(['reviews/write', 'reviews/read']);

        $response = apiPatch("/api/rest/v2/reviews/{$reviewId}", [
            'stores' => [1],
        ], $token);

        expect($response['status'])->toBe(200);
        expect($response['json']['status'])->toBe('approved');
    });

    it('rejects a moderation Patch with neither status nor stores', function (): void {
        $response = apiPatch('/api/rest/v2/reviews/' . pestModerationReviewId(), [], adminToken());

        expect($response['status'])->toBe(422);
    });

    it('lets an admin token move the review to not_approved', function (): void {
        $reviewId = pestModerationReviewId();

        $reject = apiPatch("/api/rest/v2/reviews/{$reviewId}", [
            'status' => 'not_approved',
        ], adminToken());

        expect($reject['status'])->toBe(200);
        expect($reject['json']['status'])->toBe('not_approved');
    });

    it('hides the non-approved review from a service token without reviews/read', function (): void {
        // Left at not_approved by the previous test.
        $reviewId = pestModerationReviewId();

        $unscoped = apiGet("/api/rest/v2/reviews/{$reviewId}", serviceToken(['newsletter/read']));
        expect($unscoped['status'])->toBe(404);

        $scoped = apiGet("/api/rest/v2/reviews/{$reviewId}", serviceToken(['reviews/read']));
        expect($scoped['status'])->toBe(200);
        expect($scoped['json']['status'])->not->toBe('approved');
    });

    it('shows a moderator the votes of a review from another store', function (): void {
        $defaultStoreId = (int) Mage::app()->getDefaultStoreView()->getId();
        $otherStoreId = null;
        foreach (Mage::app()->getStores() as $store) {
            if ((int) $store->getId() !== $defaultStoreId) {
                $otherStoreId = (int) $store->getId();
                break;
            }
        }
        $rating = Mage::getModel('rating/rating')->getCollection()->addEntityFilter('product')->getFirstItem();
        $option = Mage::getModel('rating/rating_option')->getCollection()
            ->addRatingFilter($rating->getId())->setPositionOrder()->getLastItem();
        if ($otherStoreId === null || !$rating->getId() || !$option->getId()) {
            $this->markTestSkipped('Needs a second store view and a product rating with options');
        }

        $productId = (int) fixtures('product_id');
        $review = Mage::getModel('review/review');
        $review->setEntityId($review->getEntityIdByCode(Mage_Review_Model_Review::ENTITY_PRODUCT_CODE))
            ->setEntityPkValue($productId)
            ->setStatusId(Mage_Review_Model_Review::STATUS_PENDING)
            ->setTitle('Other store vote ' . uniqid())
            ->setDetail('Automated review with a vote in a store that is not the default one.')
            ->setNickname('PestModeration')
            ->setStoreId($otherStoreId)
            ->setStores([$otherStoreId])
            ->save();
        trackCreated('review', (int) $review->getId());
        Mage::getModel('rating/rating')
            ->setRatingId($rating->getId())
            ->setReviewId($review->getId())
            ->addOptionVote($option->getId(), $productId);

        $expected = ['code' => $rating->getRatingCode(), 'value' => (int) $option->getValue()];

        // The API runs in the default store; the votes are in the other store.
        $get = apiGet('/api/rest/v2/reviews/' . $review->getId(), adminToken());
        expect($get['status'])->toBe(200);
        expect($get['json']['ratings'])->toHaveCount(1);
        expect($get['json']['ratings'][0])->toMatchArray($expected);

        $list = apiGet('/api/rest/v2/reviews?status=pending&itemsPerPage=100', adminToken());
        $listed = array_values(array_filter($list['json']['member'] ?? [], fn(array $item): bool => $item['id'] === (int) $review->getId()));
        expect($listed)->toHaveCount(1);
        expect($listed[0]['ratings'][0] ?? null)->toMatchArray($expected);
    });

    it('rejects an invalid status value', function (): void {
        $response = apiPatch('/api/rest/v2/reviews/' . pestModerationReviewId(), [
            'status' => 'sideways',
        ], adminToken());

        expect($response['status'])->toBeGreaterThanOrEqual(400);
        expect($response['status'])->toBeLessThan(500);
    });

});
