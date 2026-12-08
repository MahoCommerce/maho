<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Payment
 */

declare(strict_types=1);

/**
 * The configuration of a payment method under payment/<code>, with these keys and the other fields of the method.
 * - model: the model alias of the method
 * - title: the title that the customer sees
 * - group: the code of the method group
 * - active: 1 when the method is on
 * - order_status: the status of a new order
 * @phpstan-type MethodConfig array{model?: string, title?: string, group?: string, active?: string, order_status?: string, ...<string, string>}
 * One payment method in a list of options: the method code and its title
 * @phpstan-type MethodOption array{value: string, label: string}
 * One group of payment methods in a list of options: the title of the group and its methods by method code.
 * The methods are empty when no active method belongs to the group.
 * @phpstan-type MethodGroupOption array{label: string, value: array<string, MethodOption>}
 */
class Mage_Payment_Helper_Data extends Mage_Core_Helper_Abstract
{
    public const string XML_PATH_PAYMENT_METHODS = 'payment';
    public const string XML_PATH_PAYMENT_GROUPS = 'global/payment/groups';

    #[\Override]
    protected ?string $_moduleName = 'Mage_Payment';

    /**
     * Retrieve the class name of the payment method's model
     */
    public function getMethodModelClassName(?string $code): ?string
    {
        $key = self::XML_PATH_PAYMENT_METHODS . '/' . $code . '/model';
        $value = Mage::getStoreConfig($key);
        return $value === null ? null : (string) $value;
    }

    /**
     * Retrieve method model object
     */
    public function getMethodInstance(?string $code): Mage_Payment_Model_Method_Abstract|false
    {
        $class = $this->getMethodModelClassName($code);
        if (is_null($class)) {
            Mage::logException(new Exception(sprintf('Unknown payment method with code "%s"', $code)));
            return false;
        }
        $instance = Mage::getModel($class);
        return $instance instanceof Mage_Payment_Model_Method_Abstract ? $instance : false;
    }

    /**
     * Get and sort available payment methods for specified or current store
     *
     * array structure:
     *  $index => \Maho\Simplexml\Element
     *
     * @return list<Mage_Payment_Model_Method_Abstract>
     */
    public function getStoreMethods(Mage_Core_Model_Store|int|null $store = null, ?Mage_Sales_Model_Quote $quote = null): array
    {
        $res = [];
        foreach (array_keys($this->getPaymentMethods($store)) as $code) {
            $prefix = self::XML_PATH_PAYMENT_METHODS . '/' . $code . '/';
            if (!$model = Mage::getStoreConfig($prefix . 'model', $store)) {
                continue;
            }
            $methodInstance = Mage::getModel($model);
            if (!$methodInstance instanceof Mage_Payment_Model_Method_Abstract) {
                continue;
            }
            $methodInstance->setStore($store);
            if (!$methodInstance->isAvailable($quote)) {
                /* if the payment method cannot be used at this time */
                continue;
            }
            $sortOrder = (int) $methodInstance->getConfigData('sort_order', $store);
            $methodInstance->setSortOrder($sortOrder);
            $res[] = $methodInstance;
        }

        usort($res, $this->_sortMethods(...));
        return $res;
    }

    protected function _sortMethods(?object $a, object $b): int
    {
        if (is_object($a)) {
            return (int) $a->sort_order <=> (int) $b->sort_order;
        }
        return 0;
    }

    /**
     * Retrieve payment method form html
     *
     * @return  Mage_Payment_Block_Form|Mage_Core_Block_Abstract
     */
    public function getMethodFormBlock(Mage_Payment_Model_Method_Abstract $method): false|Mage_Core_Block_Abstract
    {
        $block = false;
        $blockType = $method->getFormBlockType();
        if ($this->getLayout()) {
            $block = $this->getLayout()->createBlock($blockType);
            $block->setMethod($method);
        }
        return $block;
    }

    /**
     * Retrieve payment information block
     */
    public function getInfoBlock(Mage_Payment_Model_Info|false $info): Mage_Core_Block_Template|Mage_Core_Block_Abstract
    {
        $method = $info === false ? $this->__('No Data Found') : $info->getMethod();
        $block = null;
        if ($this->getMethodModelClassName($method) === null) {
            Mage::log(
                sprintf('Payment method was not found: %s', $method),
                Mage::LOG_NOTICE,
            );
        } elseif ($this->getLayout()) {
            $block = $this->getLayout()->createBlock($info->getMethodInstance()->getInfoBlockType());
        } else {
            $className = Mage::getConfig()->getBlockClassName($info->getMethodInstance()->getInfoBlockType());
            $block = new $className();
        }
        if (!$block instanceof Mage_Core_Block_Abstract) {
            return ($this->getLayout() ?? Mage::app()->getLayout())
                ->createBlock('core/text')
                ->setText($method);
        }
        $block->setInfo($info);
        return $block;
    }

    /**
     * Render the payment information block in secure mode, with the design of the store $storeId. Emails use it.
     */
    public function getInfoBlockHtmlForStore(Mage_Payment_Model_Info|false $info, int $storeId): string
    {
        return Mage::app()->emulate($storeId, function () use ($info, $storeId): string {
            $block = $this->getInfoBlock($info)->setIsSecureMode(true);
            if ($block instanceof Mage_Payment_Block_Info) {
                $block->getMethod()->setStore($storeId);
            }
            return $block->toHtml();
        });
    }

    /**
     * Retrieve available billing agreement methods
     *
     * @return list<Mage_Payment_Model_Method_Abstract>
     */
    public function getBillingAgreementMethods(Mage_Core_Model_Store|int|null $store = null, ?Mage_Sales_Model_Quote $quote = null): array
    {
        $result = [];
        foreach ($this->getStoreMethods($store, $quote) as $method) {
            if ($method->canManageBillingAgreements()) {
                $result[] = $method;
            }
        }
        return $result;
    }

    /**
     * @return array<string, MethodConfig>
     */
    public function getPaymentMethods(Mage_Core_Model_Store|int|null $store = null): array
    {
        return Mage::getStoreConfig(self::XML_PATH_PAYMENT_METHODS, $store);
    }

    /**
     * Retrieve all payment methods list as an array
     *
     * Possible output:
     * 1) assoc array as <code> => <title>
     * 2) array of ['label' => <title>, 'value' => <code>]
     * 3) array of [
     *                 ['value' => <code>, 'label' => <title>],
     *                 ['value' => [
     *                     'value' => [['code1' => <title1>, <code2> =>...],
     *                     'label' => <group name>
     *                 ]],
     *                 ['value' => <code>, 'label' => <title>],
     *                 ...
     *             ]
     *
     * @return ($asLabelValue is true ? array<string, MethodOption|MethodGroupOption> : array<string, string>)
     */
    public function getPaymentMethodList(bool $sorted = true, bool $asLabelValue = false, bool $withGroups = false, Mage_Core_Model_Store|int|null $store = null): array
    {
        $methods = [];
        $groups = [];
        $groupRelations = [];

        foreach ($this->getPaymentMethods($store) as $code => $data) {
            if ((isset($data['title']))) {
                $methods[$code] = $data['title'];
            } else {
                $paymentMethodModelClassName = $this->getMethodModelClassName($code);
                if ($paymentMethodModelClassName) {
                    $paymentMethod = Mage::getModel($paymentMethodModelClassName);
                    if ($paymentMethod instanceof Mage_Payment_Model_Method_Abstract) {
                        $methods[$code] = (string) $paymentMethod->getConfigData('title', $store);
                    }
                }
            }
            if ($asLabelValue && $withGroups && isset($data['group'])) {
                $groupRelations[$code] = $data['group'];
            }
        }
        if ($asLabelValue && $withGroups) {
            $groups = Mage::app()->getConfig()->getNode(self::XML_PATH_PAYMENT_GROUPS)->asCanonicalArray();
            foreach ($groups as $code => $title) {
                $methods[$code] = $title; // for sorting, see below
            }
        }
        if ($sorted) {
            asort($methods);
        }
        if ($asLabelValue) {
            $labelValues = [];
            foreach (array_keys($methods) as $code) {
                $labelValues[$code] = [];
            }
            foreach ($methods as $code => $title) {
                if (isset($groups[$code])) {
                    $labelValues[$code]['label'] = $title;
                    $labelValues[$code]['value'] ??= [];
                } elseif (isset($groupRelations[$code])) {
                    unset($labelValues[$code]);
                    $groupCode = $groupRelations[$code];
                    $labelValues[$groupCode]['label'] ??= $groupCode;
                    $labelValues[$groupCode]['value'][$code] = ['value' => $code, 'label' => $title . ' (' . $code . ')'];
                } else {
                    $labelValues[$code] = ['value' => $code, 'label' => $title . ' (' . $code . ')'];
                }
            }
            return $labelValues;
        }

        return $methods;
    }

    /**
     * Retrieve all billing agreement methods (code and label)
     *
     * @return array<string, string>
     */
    public function getAllBillingAgreementMethods(): array
    {
        $result = [];
        $interface = 'Mage_Payment_Model_Billing_Agreement_MethodInterface';
        foreach ($this->getPaymentMethods() as $code => $data) {
            if (!isset($data['model'])) {
                continue;
            }
            $method = Mage::app()->getConfig()->getModelClassName($data['model']);
            if (in_array($interface, class_implements($method))) {
                $result[$code] = $data['title'];
            }
        }
        return $result;
    }

    /**
     * Returns value of Zero Subtotal Checkout / Enabled
     */
    public function isZeroSubTotal(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return Mage::getStoreConfigFlag(Mage_Payment_Model_Method_Free::XML_PATH_PAYMENT_FREE_ACTIVE, $store);
    }

    /**
     * Returns value of Zero Subtotal Checkout / New Order Status
     */
    public function getZeroSubTotalOrderStatus(Mage_Core_Model_Store|int|string|null $store = null): ?string
    {
        $value = Mage::getStoreConfig(Mage_Payment_Model_Method_Free::XML_PATH_PAYMENT_FREE_ORDER_STATUS, $store);
        return $value === null ? null : (string) $value;
    }

    /**
     * Returns value of Zero Subtotal Checkout / Automatically Invoice All Items
     */
    public function getZeroSubTotalPaymentAutomaticInvoice(Mage_Core_Model_Store|int|string|null $store = null): ?string
    {
        $value = Mage::getStoreConfig(Mage_Payment_Model_Method_Free::XML_PATH_PAYMENT_FREE_PAYMENT_ACTION, $store);
        return $value === null ? null : (string) $value;

    }
}
