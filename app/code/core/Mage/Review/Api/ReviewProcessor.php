<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Review
 */

declare(strict_types=1);

namespace Mage\Review\Api;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Put;
use Maho\ApiPlatform\Security\ApiUser;
use Maho\ApiPlatform\Service\StoreContext;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Review Processor, handles review submission with custom logic.
 *
 * Reviews have a non-standard write flow (submit only, no generic CRUD update/delete),
 * so this extends the base Processor rather than CrudProcessor. It uses
 * CrudResource::fromModel() for building responses.
 */
final class ReviewProcessor extends \Maho\ApiPlatform\Processor
{
    private const STATUS_MAP = [
        'approved' => \Mage_Review_Model_Review::STATUS_APPROVED,
        'pending' => \Mage_Review_Model_Review::STATUS_PENDING,
        'not_approved' => \Mage_Review_Model_Review::STATUS_NOT_APPROVED,
    ];

    /**
     * @param Review $data
     * @return Review
     */
    #[\Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        StoreContext::ensureStore();
        $operationName = $operation->getName();

        if ($operationName === 'submit') {
            $args = $context['args']['input'] ?? [];
            return $this->submitReview(
                (int) $args['productId'],
                $args['title'],
                $args['detail'],
                $args['nickname'],
                (int) $args['rating'],
            );
        }

        if ($operation instanceof Put && isset($uriVariables['id']) && $data instanceof Review) {
            return $this->moderateReview((int) $uriVariables['id'], $data);
        }

        $productId = (int) ($uriVariables['productId'] ?? 0);
        if ($productId && $data instanceof Review) {
            return $this->submitReview(
                $productId,
                $data->title,
                $data->detail,
                $data->nickname,
                $data->rating,
            );
        }

        throw new BadRequestHttpException('Invalid review operation');
    }

    /**
     * Moderation is admin/service-token only, enforced by the operation's own
     * `security:` expression: no ROLE_CUSTOMER, and the permission voter never
     * grants 'reviews/write' to a non-API-key token.
     */
    private function moderateReview(int $reviewId, Review $data): Review
    {
        if ($data->status === null && ($data->stores === null || $data->stores === [])) {
            throw new UnprocessableEntityHttpException('Provide a status and/or stores to moderate');
        }
        if ($data->status !== null && !isset(self::STATUS_MAP[$data->status])) {
            throw new UnprocessableEntityHttpException('status must be one of: ' . implode(', ', array_keys(self::STATUS_MAP)));
        }

        /** @var \Mage_Review_Model_Review $review */
        $review = \Mage::getModel('review/review')->load($reviewId);
        if (!$review->getId()) {
            throw new NotFoundHttpException('Review not found');
        }

        // A store-restricted token may only moderate reviews assigned to a
        // store on its allowlist. Store 0 is a marker row every save adds, so
        // only a review with no real store assignment counts as all-stores.
        $user = $this->requireUser();
        $reviewStoreIds = array_values(array_filter(
            array_map(intval(...), (array) $review->getStores()),
            static fn(int $id): bool => $id !== 0,
        ));
        $this->validateEntityStoreAccess($reviewStoreIds === [] ? [0] : $reviewStoreIds, $user, 'review');

        if ($data->status !== null) {
            $review->setStatusId(self::STATUS_MAP[$data->status]);
        }
        if ($data->stores !== null && $data->stores !== []) {
            $review->setStores($this->resolveModerationStores($data->stores, $user));
        }
        $review->save();
        $review->aggregate();

        // Approved-review lists are cached (see ReviewProvider); a status flip must show up.
        \Mage::app()->cleanCache(['API_REVIEWS']);

        $review = \Mage::getModel('review/review')->load($reviewId);
        $dto = Review::fromModel($review);

        $product = \Mage::getModel('catalog/product')->load((int) $review->getEntityPkValue());
        if ($product->getId()) {
            $dto->productName = $product->getName();
        }

        return $dto;
    }

    /**
     * Resolve the moderation Put's stores payload (store ids, codes, or
     * ['all']) into store ids, enforcing the token's store allowlist.
     *
     * @param array<int|string> $stores
     * @return array<int>
     */
    private function resolveModerationStores(array $stores, ApiUser $user): array
    {
        try {
            return $this->resolveStoreIds(array_map(strval(...), $stores), $user);
        } catch (\Mage_Core_Model_Store_Exception) {
            throw new UnprocessableEntityHttpException('stores contains an unknown store');
        }
    }

    private function submitReview(
        int $productId,
        string $title,
        string $detail,
        string $nickname,
        int $rating,
    ): Review {
        $customerId = $this->requireCustomerId();

        // Limit by IP and by account: the IP check is skipped when the client IP
        // is unknown and can be sidestepped by IP rotation, so a per-customer
        // bucket backstops review flooding from a single account.
        $this->checkRateLimitByIp('review_submit', 'review_submit', 3600);
        $this->checkRateLimit('review_submit:customer:' . $customerId, 'review_submit', 3600);

        /** @var \Mage_Catalog_Model_Product $product */
        $product = \Mage::getModel('catalog/product')->load($productId);
        if (!$product->getId()) {
            throw new NotFoundHttpException('Product not found');
        }

        $title = trim($title);
        $detail = trim($detail);
        $nickname = trim($nickname);

        if (empty($title)) {
            throw new UnprocessableEntityHttpException('Review title is required');
        }
        if (strlen($title) > 255) {
            throw new UnprocessableEntityHttpException('Review title cannot exceed 255 characters');
        }
        if (empty($detail)) {
            throw new UnprocessableEntityHttpException('Review detail is required');
        }
        if (strlen($detail) > 65535) {
            throw new UnprocessableEntityHttpException('Review detail is too long');
        }
        if (empty($nickname)) {
            throw new UnprocessableEntityHttpException('Nickname is required');
        }
        if (strlen($nickname) > 255) {
            throw new UnprocessableEntityHttpException('Nickname cannot exceed 255 characters');
        }
        if ($rating < 1 || $rating > 5) {
            throw new UnprocessableEntityHttpException('Rating must be between 1 and 5');
        }

        $storeId = StoreContext::getStoreId();

        /** @var \Mage_Review_Model_Review $review */
        $review = \Mage::getModel('review/review');
        $review->setEntityPkValue($productId);
        $review->setTitle($title);
        $review->setDetail($detail);
        $review->setNickname($nickname);
        $review->setCustomerId($customerId);
        $review->setStoreId($storeId);
        $review->setStores([$storeId]);
        $review->setStatusId(\Mage_Review_Model_Review::STATUS_PENDING);
        $review->setEntityId($review->getEntityIdByCode(\Mage_Review_Model_Review::ENTITY_PRODUCT_CODE));

        $validate = $review->validate();
        if ($validate !== true && is_array($validate)) {
            throw new UnprocessableEntityHttpException(implode(', ', $validate));
        }

        $review->save();

        $this->addRatingVote($review, $rating, $productId, $customerId);
        $review->aggregate();

        $dto = Review::fromModel($review);
        $dto->productName = $product->getName();
        $dto->rating = $rating;
        $dto->status = 'pending';

        return $dto;
    }

    private function addRatingVote(
        \Mage_Review_Model_Review $review,
        int $rating,
        int $productId,
        int $customerId,
    ): void {
        if (!\Mage::helper('review')->isModuleEnabled('Mage_Rating')) {
            return;
        }
        /** @var \Mage_Rating_Model_Resource_Rating_Collection $ratingCollection */
        $ratingCollection = \Mage::getModel('rating/rating')->getCollection()
            ->addEntityFilter('product');

        $ratingModel = $ratingCollection->getFirstItem();

        if (!$ratingModel->getId()) {
            $ratingModel = \Mage::getModel('rating/rating')->load(1);
        }

        if ($ratingModel->getId()) {
            $optionId = $this->getRatingOptionId($ratingModel->getId(), $rating);

            if ($optionId) {
                /** @var \Mage_Rating_Model_Rating $ratingVote */
                $ratingVote = \Mage::getModel('rating/rating');
                $ratingVote->setRatingId($ratingModel->getId())
                    ->setReviewId($review->getId())
                    ->setCustomerId($customerId)
                    ->addOptionVote($optionId, (string) $productId);
            }
        }
    }

    private function getRatingOptionId(int $ratingId, int $starValue): ?int
    {
        /** @var \Mage_Rating_Model_Resource_Rating_Option_Collection $optionCollection */
        $optionCollection = \Mage::getModel('rating/rating_option')->getCollection();
        $optionCollection->addRatingFilter($ratingId);
        $optionCollection->setPositionOrder();

        $options = $optionCollection->getItems();

        $index = 0;
        foreach ($options as $option) {
            $index++;
            if ($index === $starValue) {
                return (int) $option->getId();
            }
        }

        return null;
    }
}
