<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Giftcard
 */

declare(strict_types=1);

namespace Maho\Giftcard\Api;

use Maho\ApiPlatform\CrudProvider;
use Maho\ApiPlatform\Resource;
use Maho\ApiPlatform\Service\StoreContext;

/**
 * Gift Card Provider, only needs the checkGiftcardBalance named query.
 *
 * All standard CRUD (get, list) is handled by CrudProvider + CrudResource.
 */
final class GiftCardProvider extends CrudProvider
{
    #[\Override]
    protected array $defaultSort = ['created_at' => 'DESC'];

    #[\Override]
    protected function handleOperation(string $name, array $context, array $uriVariables): ?GiftCard
    {
        if ($name === 'checkBalance') {
            $giftcard = \Mage::getService('giftcard/giftcard')->checkBalance(
                (string) ($context['args']['code'] ?? ''),
                (int) StoreContext::getStore()->getWebsiteId(),
                $this->getAuthenticatedCustomerId(),
            );
            return $this->toBalanceDto($giftcard);
        }

        return null;
    }

    /**
     * Restricted tokens only see cards reaching one of their allowed websites.
     */
    #[\Override]
    protected function provideItem(int|string $id): ?Resource
    {
        $dto = parent::provideItem($id);
        if ($dto instanceof GiftCard) {
            $this->assertAnyWebsiteAllowed($dto->websiteIds ?? [], $this->requireUser(), 'gift card');
        }
        return $dto;
    }

    /**
     * Membership lives in the junction, so the shared main_table.website_id
     * filter does not apply here.
     */
    #[\Override]
    protected function applyCollectionFilters(object $collection, array $filters): void
    {
        parent::applyCollectionFilters($collection, $filters);
        // Hydrate up front; without the aggregated column afterMap() runs one junction query per card
        $collection->addWebsiteIdsToSelect();
        $allowedWebsiteIds = $this->allowedWebsiteIds($this->requireUser());
        if ($allowedWebsiteIds !== null) {
            $collection->addWebsiteIdsFilter($allowedWebsiteIds);
        }
    }

    /**
     * Minimal projection for the public balance check: only spendable/status
     * fields, never the recipient/sender PII or message the full DTO carries.
     * The code is masked so a balance probe can't echo back full codes.
     */
    private function toBalanceDto(\Maho_Giftcard_Model_Giftcard $giftcard): GiftCard
    {
        $dto = new GiftCard();
        $dto->id = 0;
        $dto->code = \Mage::helper('giftcard')->maskCode((string) $giftcard->getCode());
        $dto->balance = (float) $giftcard->getBalance();
        $dto->status = $giftcard->getStatus();
        $dto->currencyCode = $giftcard->getCurrencyCode();
        $dto->expiresAt = $giftcard->getExpiresAt();

        return $dto;
    }
}
