<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Checkout
 */

declare(strict_types=1);

namespace Mage\Checkout\Api;

use ApiPlatform\Metadata\Operation;
use Maho\ApiPlatform\CrudResource;
use Maho\ApiPlatform\Service\StoreContext;
use Mage_Checkout_Model_Agreement as Agreement;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class CheckoutAgreementProvider extends \Maho\ApiPlatform\Provider
{
    /**
     * @return list<Agreement>
     */
    #[\Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        StoreContext::ensureStore();
        $storeId = (int) StoreContext::getStoreId();
        $service = \Mage::getService('checkout/agreement');

        if ($operation->getName() === 'my_pending_checkout_agreements') {
            $customer = \Mage::getService('customer/customer')->getById($this->requireCustomerId());
            return array_map(self::resolveDirectives(...), $service->getPendingForCustomer($customer, $storeId));
        }

        $location = $this->stringFilter($context['filters'] ?? [], 'location') ?? Agreement::LOCATION_CHECKOUT;
        if (!in_array($location, [Agreement::LOCATION_CHECKOUT, Agreement::LOCATION_REGISTRATION], true)) {
            throw new BadRequestHttpException('location must be checkout or registration');
        }
        return array_map(self::resolveDirectives(...), $service->getActive($storeId, $location));
    }

    /**
     * Put the resolved text in $agreement, so that a client gets no template directive. A text agreement stays literal.
     * The directives resolve for $storeId, or for the current store when it is null.
     */
    public static function resolveDirectives(Agreement $agreement, ?int $storeId = null): Agreement
    {
        if ($agreement->getIsHtml() !== true) {
            return $agreement;
        }
        $content = $agreement->getContent();
        $checkboxText = $agreement->getCheckboxText();
        return $agreement
            ->setContent($content === null ? null : CrudResource::filterContent($content, $storeId))
            ->setCheckboxText($checkboxText === null ? null : CrudResource::filterContent($checkboxText, $storeId));
    }
}
