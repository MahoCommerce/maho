<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

namespace Mage\Sales\Api;

use ApiPlatform\Metadata\Operation;
use Maho\ApiPlatform\Http\RequestInput;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Credit Memo State Processor - Handles credit memo creation for API Platform.
 */
final class CreditMemoProcessor extends \Maho\ApiPlatform\Processor
{
    /** The fields of a comment body. */
    private const array COMMENT_FIELDS = ['comment', 'notifyCustomer', 'visibleOnFront'];

    private \Mage_Sales_Service_Order $orderService;

    public function __construct(Security $security)
    {
        parent::__construct($security);
        $this->orderService = \Mage::getService('sales/order');
    }

    #[\Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): CreditMemo
    {
        $this->normalizeGraphQlInput($context);

        return match ($operation->getName()) {
            'creditmemo_add_comment' => $this->addComment($uriVariables, $context),
            default => $this->createCreditMemo($uriVariables, $context),
        };
    }

    /**
     * Add a comment to an existing credit memo. Email the comment to the customer when notifyCustomer is true.
     *
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     */
    private function addComment(array $uriVariables, array $context): CreditMemo
    {
        $service = \Mage::getService('sales/order_document');
        $creditmemo = $service->requireCreditmemo((int) ($uriVariables['id'] ?? 0));
        $this->assertStoreAllowed($creditmemo->getStoreId(), $this->requireUser(), 'credit memo');

        $body = self::withoutUriVariables($context['args']['input'] ?? [], $uriVariables);
        self::rejectUnknownFields($body, self::COMMENT_FIELDS);
        $input = RequestInput::of($body);
        $creditmemo = $service->addComment(
            $creditmemo,
            $input->string('comment') ?? '',
            $input->bool('notifyCustomer') ?? false,
            $input->bool('visibleOnFront') ?? false,
        );

        return CreditMemo::fromModel(\Mage::getModel('sales/order_creditmemo')->load($creditmemo->getId()));
    }

    /**
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     */
    private function createCreditMemo(array $uriVariables, array $context): CreditMemo
    {
        $args = $context['args']['input'] ?? [];
        $input = RequestInput::of($args);
        $orderId = (int) ($uriVariables['orderId'] ?? $input->int('orderId') ?? 0);
        if (!$orderId) {
            throw new \Mage_Core_Exception_Input()->addError('order_id', 'Order ID is required');
        }

        $order = $this->orderService->getById($orderId);
        $this->assertStoreAllowed($order->getStoreId(), $this->requireUser(), 'order');

        return CreditMemo::fromModel(new RefundRequest()->refund($order, $input));
    }
}
