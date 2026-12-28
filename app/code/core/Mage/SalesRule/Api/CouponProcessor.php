<?php

/**
 * Read a coupon from REST or GraphQL, and give the write and the check of a code to the cart price rule service.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_SalesRule
 */

declare(strict_types=1);

namespace Mage\SalesRule\Api;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Put;
use Maho\ApiPlatform\Http\RequestInput;
use Maho\ApiPlatform\Trait\PriceRuleFieldsTrait;

final class CouponProcessor extends \Maho\ApiPlatform\Processor
{
    use PriceRuleFieldsTrait;

    private const array DISCOUNT_TYPE_MAP = [
        'percent' => 'by_percent',
        'fixed' => 'by_fixed',
        'cart_fixed' => 'cart_fixed',
        'buy_x_get_y' => 'buy_x_get_y',
    ];

    /** The rule column and the type of each field */
    private const array RULE_FIELDS = [
        'isActive' => ['is_active', 'bool'],
        'usageLimit' => ['uses_per_coupon', 'int'],
        'usagePerCustomer' => ['uses_per_customer', 'int'],
        'fromDate' => ['from_date', 'date'],
        'toDate' => ['to_date', 'date'],
        'sortOrder' => ['sort_order', 'int'],
        'stopRulesProcessing' => ['stop_rules_processing', 'bool'],
        'discountQty' => ['discount_qty', 'float'],
        'discountStep' => ['discount_step', 'int'],
        'simpleFreeShipping' => ['simple_free_shipping', 'int'],
        'applyToShipping' => ['apply_to_shipping', 'bool'],
    ];

    private const array GRAPHQL_NULL_FIELDS = ['usageLimit', 'usagePerCustomer', 'fromDate', 'toDate', 'sortOrder', 'discountQty', 'discountStep', 'simpleFreeShipping', 'expirationDate'];

    #[\Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?Coupon
    {
        $name = $operation->getName();
        $isGraphQl = in_array($name, ['create', 'update', 'delete', 'validate'], true);
        $input = $isGraphQl ? $context['args']['input'] ?? [] : ($operation instanceof Delete ? [] : $this->parseRequestBody($context['request'] ?? null));
        $id = $isGraphQl ? $this->parseGraphQlId($input['id'] ?? null) : (int) ($uriVariables['id'] ?? 0);

        $fields = RequestInput::of($input);

        return match (true) {
            str_contains($name, 'validate') => $this->validate($fields->string('code') ?? '', $fields->int('cartId')),
            $name === 'delete', $operation instanceof Delete => $this->delete($id),
            // The GraphQL mutation ignores a null, except for the fields that it can clear
            $name === 'update' => $this->update($id, array_filter(
                $input,
                static fn(mixed $value, string $field): bool => $value !== null || in_array($field, self::GRAPHQL_NULL_FIELDS, true),
                ARRAY_FILTER_USE_BOTH,
            )),
            isset($uriVariables['id']) => $this->update($id, $input, $operation instanceof Put),
            default => $this->create($input),
        };
    }

    /**
     * @param array<string, mixed> $data
     */
    private function create(array $data): Coupon
    {
        /** @var \Mage_SalesRule_Service_Rule $service */
        $service = \Mage::getService('salesrule/rule');
        $errors = new \Mage_Core_Exception_Input();
        $rule = $service->newRule();
        /** @var \Mage_SalesRule_Model_Coupon $coupon */
        $coupon = \Mage::getModel('salesrule/coupon');
        $coupon->setIsPrimary();
        $this->readFields($coupon, $rule, $this->withDefaults($data, true), $errors);
        return Coupon::fromModel($service->getCouponById((int) $service->saveCoupon($coupon, $rule, $errors)->getId()));
    }

    /**
     * Change the fields of $data only, or with $isReplace, give each field that $data leaves out the value of a new coupon.
     *
     * @param array<string, mixed> $data
     */
    private function update(int $id, array $data, bool $isReplace = false): Coupon
    {
        if (!$id) {
            throw new \Mage_Core_Exception_Input()->addError('id', 'Coupon ID is required');
        }
        /** @var \Mage_SalesRule_Service_Rule $service */
        $service = \Mage::getService('salesrule/rule');
        [$coupon, $rule] = $this->loadWritable($service, $id);
        $errors = new \Mage_Core_Exception_Input();
        $this->readFields($coupon, $rule, $this->withDefaults($data, $isReplace), $errors);
        $service->saveCoupon($coupon, $rule, $errors);

        return Coupon::fromModel($service->getCouponById($id));
    }

    /**
     * Replace each null of $data with the value that a new coupon has. With $isComplete, add the fields that $data
     * leaves out too. A new coupon is active, for all groups and for the website of the current store only.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function withDefaults(array $data, bool $isComplete): array
    {
        $defaults = [
            'code' => '',
            'discountType' => '',
            'discountAmount' => 0,
            'description' => null,
            'isActive' => true,
            'usageLimit' => 0,
            'usagePerCustomer' => 0,
            'fromDate' => null,
            'toDate' => null,
            'sortOrder' => 0,
            'stopRulesProcessing' => false,
            'discountQty' => null,
            'discountStep' => 0,
            'simpleFreeShipping' => 0,
            'applyToShipping' => false,
            'customerGroupIds' => \Mage::getResourceModel('customer/group_collection')->getAllIds(),
            'websiteIds' => [\Maho\ApiPlatform\Service\StoreContext::getStore()->getWebsiteId()],
            'minimumSubtotal' => 0,
            'expirationDate' => null,
        ];
        $data = $isComplete ? $data + $defaults : $data;
        foreach ($data as $field => $value) {
            $data[$field] = $value ?? $defaults[$field] ?? null;
        }
        return $data;
    }

    private function delete(int $id): null
    {
        if (!$id) {
            throw new \Mage_Core_Exception_Input()->addError('id', 'Coupon ID is required');
        }
        /** @var \Mage_SalesRule_Service_Rule $service */
        $service = \Mage::getService('salesrule/rule');
        $service->deleteCoupon($this->loadWritable($service, $id)[0]);
        return null;
    }

    /**
     * Load the coupon $id and its rule. A restricted token changes only a coupon whose rule has all its websites
     * in the scope of the token, and does not see a coupon whose rule has none.
     *
     * @return array{\Mage_SalesRule_Model_Coupon, \Mage_SalesRule_Model_Rule}
     */
    private function loadWritable(\Mage_SalesRule_Service_Rule $service, int $id): array
    {
        $user = $this->requireUser();
        $coupon = $service->getCouponById($id, $this->allowedWebsiteIds($user));
        $rule = $service->getById((int) $coupon->getRuleId());
        $this->assertAllWebsitesAllowed($rule->getWebsiteIds(), $user, 'coupon');
        return [$coupon, $rule];
    }

    /**
     * Put the fields of $data into $coupon and $rule. An empty date removes the date. The description is also the name of the rule.
     *
     * @param array<string, mixed> $data
     */
    private function readFields(\Mage_SalesRule_Model_Coupon $coupon, \Mage_SalesRule_Model_Rule $rule, array $data, \Mage_Core_Exception_Input $errors): void
    {
        $input = RequestInput::of($data);
        $code = $input->string('code');
        if ($code !== null) {
            $coupon->setCode($code);
        }
        if (array_key_exists('description', $data)) {
            $description = $input->string('description');
            $rule->setName($description ?? mb_substr("Coupon: {$coupon->getCode()}", 0, 255))->setDescription($description ?? '');
        }
        $discountAmount = $input->float('discountAmount');
        if ($discountAmount !== null) {
            $rule->setDiscountAmount($discountAmount);
        }
        $this->readExpirationDate($coupon, $data, $errors);
        foreach (self::RULE_FIELDS as $field => [$column, $type]) {
            if (array_key_exists($field, $data)) {
                $rule->setData($column, match ($type) {
                    'bool' => $input->bool($field),
                    'int' => $input->int($field) ?? 0,
                    'float' => $input->float($field),
                    'date' => $input->string($field) ?: null,
                });
            }
        }

        $discountType = $input->string('discountType');
        if ($discountType !== null) {
            if (!isset(self::DISCOUNT_TYPE_MAP[$discountType])) {
                $errors->addError('discount_type', 'Invalid discount type. Must be one of: ' . implode(', ', array_keys(self::DISCOUNT_TYPE_MAP)));
            } else {
                $rule->setSimpleAction(self::DISCOUNT_TYPE_MAP[$discountType]);
            }
        }
        foreach (['customerGroupIds' => 'customer_group_ids', 'websiteIds' => 'website_ids'] as $field => $column) {
            if (isset($data[$field])) {
                $ids = $this->readIdList($data[$field]);
                if ($ids === null) {
                    $errors->addError($column, "{$field} must be a list of IDs");
                    continue;
                }
                if ($column === 'website_ids') {
                    $this->assertWebsitesInScope($ids);
                }
                $rule->setData($column, $ids);
            }
        }
        $minimumSubtotal = $input->float('minimumSubtotal');
        if ($minimumSubtotal !== null) {
            $this->setMinimumSubtotalCondition($rule, $minimumSubtotal);
        }
    }

    /**
     * Put the expiration date of $data into $coupon. An empty value removes it.
     *
     * @param array<string, mixed> $data
     */
    private function readExpirationDate(\Mage_SalesRule_Model_Coupon $coupon, array $data, \Mage_Core_Exception_Input $errors): void
    {
        if (!array_key_exists('expirationDate', $data)) {
            return;
        }
        $value = RequestInput::of($data)->string('expirationDate');
        try {
            $coupon->setExpirationDate($value === null || $value === '' ? null : \Mage::app()->getLocale()->formatDateForDb($value));
        } catch (\Exception) {
            $errors->addError('expiration_date', 'Invalid date for expirationDate; use Y-m-d or Y-m-d H:i:s format.');
        }
    }

    /**
     * Check the code for the website, the group and the customer of the caller, or of the cart for an admin or an
     * API integration. An anonymous caller gets a yes or no only, so that it cannot read the value of each code
     * before it uses it. A cart preview needs a caller that may read the cart.
     */
    private function validate(string $code, ?int $cartId): Coupon
    {
        $customerId = $this->getAuthenticatedCustomerId();
        $isPrivileged = $this->isAdmin() || $this->isApiUser();
        /** @var \Mage_Checkout_Service_Cart $cartService */
        $cartService = \Mage::getService('checkout/cart');
        // The service refuses a guest cart by its ID: its masked ID goes through the coupon endpoints of the cart
        $quote = $cartId ? $cartService->requireAccessible($cartService->findById($cartId), false, $customerId, $isPrivileged) : null;
        $useCart = $isPrivileged && $quote !== null;
        $groupId = match (true) {
            $useCart => (int) $quote->getCustomerGroupId(),
            $customerId !== null => (int) \Mage::getModel('customer/customer')->load($customerId)->getGroupId(),
            $isPrivileged => null,
            default => \Mage_Customer_Model_Group::NOT_LOGGED_IN_ID,
        };

        $dto = new Coupon();
        $dto->id = 0;
        $dto->code = $code;
        /** @var \Mage_SalesRule_Service_Rule $service */
        $service = \Mage::getService('salesrule/rule');
        try {
            $coupon = $service->checkCoupon(
                $code,
                (int) ($useCart ? $quote->getStore() : \Maho\ApiPlatform\Service\StoreContext::getStore())->getWebsiteId(),
                $groupId,
                $useCart ? ((int) $quote->getCustomerId() ?: null) : $customerId,
            );
        } catch (\Mage_SalesRule_Exception $e) {
            $dto->isValid = false;
            $dto->validationMessage = $e->getMessage();
            return $dto;
        }

        if ($quote !== null) {
            // A copy, so that the stored cart does not change
            $preview = clone $quote;
            $preview->setCouponCode($code)->setTotalsCollectedFlag(false)->collectTotals();
            $dto->discountPreview = abs((float) $preview->getShippingAddress()->getDiscountAmount());
        }
        $dto->isValid = true;
        $dto->validationMessage = 'Coupon is valid';
        if ($customerId === null && !$isPrivileged) {
            return $dto;
        }

        $rule = $service->getById((int) $coupon->getRuleId());
        $dto->id = (int) $coupon->getId();
        $dto->ruleId = (int) $coupon->getRuleId();
        $dto->discountType = array_search($rule->getSimpleAction(), self::DISCOUNT_TYPE_MAP, true) ?: $rule->getSimpleAction();
        $dto->discountAmount = (float) $rule->getDiscountAmount();
        return $dto;
    }

    /**
     * Insert, change or remove the top-level condition "subtotal equals or greater than" and keep all other conditions.
     * A root that is not "ALL of these conditions are TRUE" gives the minimum another meaning, so the change is refused.
     *
     * @throws \Mage_Core_Exception_Conflict when the rule has other conditions under another root
     */
    private function setMinimumSubtotalCondition(\Mage_SalesRule_Model_Rule $rule, float $minimumSubtotal): void
    {
        $conditions = $rule->getConditions();
        $children = $conditions->getConditions();
        if ($minimumSubtotal <= 0 && array_filter($children, self::isMinimumSubtotal(...)) === []) {
            return;
        }
        if ($conditions->getAggregator() !== 'all' || !$conditions->getValue()) {
            if ($children !== []) {
                throw new \Mage_Core_Exception_Conflict('The rule has advanced conditions. Change them with /cart-price-rules.');
            }
            $conditions->setAggregator('all')->setValue(1);
        }

        $subtotalCondition = null;
        foreach ($children as $index => $child) {
            if (self::isMinimumSubtotal($child)) {
                $subtotalCondition = $child;
                if ($minimumSubtotal <= 0) {
                    unset($children[$index]);
                    $conditions->setConditions(array_values($children));
                }
                break;
            }
        }

        if ($minimumSubtotal <= 0) {
            return;
        }
        if ($subtotalCondition === null) {
            /** @var \Mage_SalesRule_Model_Rule_Condition_Address $subtotalCondition */
            $subtotalCondition = \Mage::getModel('salesrule/rule_condition_address');
            $subtotalCondition->setType('salesrule/rule_condition_address')->setAttribute('base_subtotal')->setOperator('>=');
            $conditions->addCondition($subtotalCondition);
        }
        $subtotalCondition->setValue((string) $minimumSubtotal);
    }

    private static function isMinimumSubtotal(\Mage_Rule_Model_Condition_Abstract $condition): bool
    {
        return $condition instanceof \Mage_SalesRule_Model_Rule_Condition_Address
            && $condition->getAttribute() === 'base_subtotal'
            && $condition->getOperator() === '>=';
    }
}
