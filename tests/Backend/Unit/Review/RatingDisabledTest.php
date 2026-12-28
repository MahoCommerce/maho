<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Review
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Remove the configuration of Mage_Rating, as when the module is disabled. MahoBackendTestCase::tearDown() loads
 * the configuration again.
 */
function reviewDisableRatingModule(): void
{
    $config = Mage::getConfig();
    $config->setNode('modules/Mage_Rating/active', 'false');
    unset($config->getNode('global/models')->rating, $config->getNode('global/models')->rating_resource);
    unset($config->getNode('global/blocks')->rating);
    Mage::unregister('_helper/review');
}

describe('Mage_Review with Mage_Rating disabled', function (): void {
    beforeEach(function (): void {
        reviewDisableRatingModule();
    });

    test('the review collection adds no votes', function (): void {
        $collection = Mage::getResourceModel('review/review_collection');
        $collection->addItem(Mage::getModel('review/review')->setId(1));
        (fn() => $this->_setIsLoaded())->call($collection);

        expect($collection->addRateVotes())->toBe($collection)
            ->and($collection->getFirstItem()->getRatingVotes())->toBeNull();
    });

    test('the review form of the product page has no ratings', function (): void {
        expect(Mage::app()->getLayout()->createBlock('review/form')->getRatings())->toBeNull();
    });

    test('the API gives a review with no ratings', function (): void {
        $dto = new Mage\Review\Api\Review();
        Mage\Review\Api\Review::afterLoad($dto, Mage::getModel('review/review')->setId(1));

        expect($dto->ratings)->toBe([])
            ->and($dto->rating)->toBeNull();
    });

    test('a saved or deleted review aggregates no rating', function (): void {
        $resource = Mage::getResourceSingleton('review/review');
        $loadVotedRatingIds = new ReflectionMethod($resource, '_loadVotedRatingIds');

        expect($loadVotedRatingIds->invoke($resource, 1))->toBe([]);
    });

    test('the review service finds no rating for a star vote', function (): void {
        expect(Mage::getService('review/review')->getStarVotes(5, 1))->toBe([]);
    });
});
