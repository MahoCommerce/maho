<?php

/**
 * Adds the total and the links to the other pages to the headers of a REST list.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

namespace Maho\ApiPlatform\EventListener;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\State\Pagination\PaginatorInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * A plain JSON list is an array, so it has no place for the total. JSON-LD has the same values in its body.
 * A QUERY has its filters in the body, so a link cannot repeat it: the answer has the total only.
 */
#[AsEventListener(event: KernelEvents::RESPONSE, priority: 0)]
final class PaginationHeadersListener
{
    public const string TOTAL_HEADER = 'X-Total-Count';

    public function __invoke(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();
        $list = $request->attributes->get('data');
        if (!$event->isMainRequest() || $response->getStatusCode() !== 200
            || !$request->attributes->get('_api_operation') instanceof CollectionOperationInterface
            || !in_array($request->getMethod(), ['GET', 'HEAD', 'QUERY'], true)
            || !(is_array($list) || $list instanceof PaginatorInterface)
        ) {
            return;
        }

        $response->headers->set(self::TOTAL_HEADER, (string) (is_array($list) ? count($list) : (int) $list->getTotalItems()));
        // An array is the whole list, on one page
        if (is_array($list) || $request->getMethod() === 'QUERY') {
            return;
        }

        $page = (int) $list->getCurrentPage();
        $lastPage = max(1, (int) $list->getLastPage());
        $links = array_filter([
            'first' => 1,
            'prev' => $page > 1 ? min($page - 1, $lastPage) : null,
            'next' => $page < $lastPage ? $page + 1 : null,
            'last' => $lastPage,
        ], static fn(?int $target): bool => $target !== null);
        $response->headers->set('Link', implode(', ', array_map(
            fn(string $rel, int $target): string => sprintf('<%s>; rel="%s"', $this->pageUrl($request, $target), $rel),
            array_keys($links),
            $links,
        )), false);
    }

    private function pageUrl(Request $request, int $page): string
    {
        return $request->getUriForPath($request->getPathInfo())
            . '?' . http_build_query(['page' => $page] + $request->query->all(), encoding_type: PHP_QUERY_RFC3986);
    }
}
