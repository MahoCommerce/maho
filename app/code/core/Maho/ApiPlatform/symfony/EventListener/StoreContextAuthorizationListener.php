<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

namespace Maho\ApiPlatform\EventListener;

use Maho\ApiPlatform\Security\ApiUser;
use Maho\ApiPlatform\Service\StoreContext;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Validates the user's right to operate in the store switched in by
 * StoreContextListener. Runs at priority 6, after the firewall (8), so the
 * security token is populated.
 *
 * - Service-account tokens carry `allowedStoreIds`; the requested store must
 *   be in that list (canAccessStore returns true when allowedStoreIds is null,
 *   so unrestricted keys are unaffected).
 * - When the customer accounts are per website, a customer token has the store
 *   views of the website of the customer, as the storefront does. A request
 *   that names no store view then works in the default store view of that
 *   website, and a request that names a store view of another website gets
 *   a 403.
 * - Guests and customer tokens are denied the admin scope (store 0); otherwise
 *   guests pass through, the per-resource providers gate their visibility.
 * - Guests and customer tokens get the answer of an unknown store for a store
 *   view that is not active, so that its content and its existence stay hidden.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 6)]
class StoreContextAuthorizationListener
{
    public function __construct(
        private readonly TokenStorageInterface $tokenStorage,
    ) {}

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $requestedStoreId = $request->attributes->get(StoreContextListener::ATTR_RESOLVED_STORE_ID);
        $resolvedStoreId = $requestedStoreId ?? StoreContext::getStoreId();

        $token = $this->tokenStorage->getToken();
        $user = $token?->getUser();
        $isBackend = $user instanceof ApiUser && ($user->isAdmin() || $user->isApiUser());

        if ($requestedStoreId === null && $user instanceof ApiUser && $user->isCustomer() && !$user->canAccessStore((int) $resolvedStoreId)) {
            $resolvedStoreId = $this->switchToStoreOfCustomer($user) ?? $resolvedStoreId;
        }

        // The admin store (0) is the global scope: raw default attribute values and
        // the full category tree. Only backend callers may request it; guests
        // and customer tokens are limited to real store views.
        if ((int) $resolvedStoreId === 0 && !$isBackend) {
            throw new AccessDeniedHttpException('The admin scope is restricted to backend tokens.');
        }

        // Same exception and message as StoreContextListener gives for an unknown store
        if ($requestedStoreId !== null && !$isBackend && !\Mage::app()->getStore((int) $requestedStoreId)->getIsActive()) {
            throw new BadRequestHttpException('Unknown store: ' . $request->attributes->get(StoreContextListener::ATTR_REQUESTED_STORE_CODE));
        }

        if ($user instanceof ApiUser) {
            if (!$user->canAccessStore((int) $resolvedStoreId)) {
                throw new AccessDeniedHttpException('Token is not authorized for the requested store.');
            }
        }
    }

    /**
     * Make a store view of the website of the customer of $user the store of the request, and return its ID. Return
     * null when the customer has no store view that is active.
     */
    private function switchToStoreOfCustomer(ApiUser $user): ?int
    {
        /** @var \Mage_Customer_Service_Customer $service */
        $service = \Mage::getService('customer/customer');
        // CustomerUserProvider filled the store views of the account, so the customer needs no second load
        $storeId = $service->getStoreIdIn($user->getAllowedStoreIds() ?? [], StoreContext::getStoreId());
        if ($storeId !== null) {
            StoreContext::setStore($storeId);
        }

        return $storeId;
    }
}
