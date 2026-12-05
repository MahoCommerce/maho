<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_SalesRule
 */

declare(strict_types=1);

/**
 * Shopping Cart Rule data model
 *
 * @package    Mage_SalesRule
 *
 * @method Mage_SalesRule_Model_Resource_Rule _getResource()
 * @method Mage_SalesRule_Model_Resource_Rule getResource()
 * @method Mage_SalesRule_Model_Resource_Rule_Collection getCollection()
 *
 * @method bool hasStoreLabels()
 */
class Mage_SalesRule_Model_Rule extends Mage_Rule_Model_Abstract
{
    public function hasLoadedUnconditionalDiscount(): bool
    {
        return $this->_conditions !== null && $this->_conditions::class === Mage_SalesRule_Model_Rule_Condition_Combine::class
            && !$this->_conditions->getConditions() && !$this->hasConditionsSerialized()
            && $this->_actions !== null && $this->_actions::class === Mage_SalesRule_Model_Rule_Condition_Product_Combine::class
            && !$this->_actions->getConditions() && !$this->hasActionsSerialized();
    }

    /**
     * Free Shipping option "For matching items only"
     */
    public const int FREE_SHIPPING_ITEM    = 1;

    /**
     * Free Shipping option "For shipment with matching items"
     */
    public const int FREE_SHIPPING_ADDRESS = 2;

    /**
     * Coupon types
     */
    public const int COUPON_TYPE_NO_COUPON = 1;
    public const int COUPON_TYPE_SPECIFIC  = 2;
    public const int COUPON_TYPE_AUTO      = 3;

    /**
     * Rule type actions
     */
    public const string TO_PERCENT_ACTION = 'to_percent';
    public const string BY_PERCENT_ACTION = 'by_percent';
    public const string TO_FIXED_ACTION   = 'to_fixed';
    public const string BY_FIXED_ACTION   = 'by_fixed';
    public const string CART_FIXED_ACTION = 'cart_fixed';
    public const string BUY_X_GET_Y_ACTION = 'buy_x_get_y';

    /** The core actions of a cart price rule. getSimpleActions() returns the list that a store accepts. */
    public const array SIMPLE_ACTIONS = [self::BY_PERCENT_ACTION, self::BY_FIXED_ACTION, self::CART_FIXED_ACTION, self::BUY_X_GET_Y_ACTION];

    /** Each child node is the code of an action that a rule accepts. A module adds a node for its action. */
    public const string XML_PATH_SIMPLE_ACTIONS = 'global/salesrule/rule/simple_actions';

    /**
     * Store coupon code generator instance
     *
     * @var Mage_SalesRule_Model_Coupon_CodegeneratorInterface
     */
    protected static $_couponCodeGenerator;

    /**
     * Prefix of model events names
     *
     * @var string
     */
    #[\Override]
    protected $_eventPrefix = 'salesrule_rule';

    /**
     * Parameter name in event
     *
     * In observe method you can use $observer->getEvent()->getRule() in this case
     *
     * @var string
     */
    #[\Override]
    protected $_eventObject = 'rule';

    /**
     * Rule's primary coupon
     *
     * @var Mage_SalesRule_Model_Coupon
     */
    protected $_primaryCoupon;

    /**
     * Rule's subordinate coupons
     *
     * @var array<Mage_SalesRule_Model_Coupon>|null
     */
    protected ?array $_coupons = null;

    /**
     * Coupon types cache for lazy getter
     *
     * @var array<int, string>|null
     */
    protected ?array $_couponTypes = null;

    /**
     * Store already validated addresses and validation results
     *
     * @var array<int, bool> the validation results, by address ID
     */
    protected array $_validatedAddresses = [];

    /**
     * Set resource model and Id field name
     */
    #[\Override]
    protected function _construct()
    {
        parent::_construct();
        $this->_init('salesrule/rule');
        $this->setIdFieldName('rule_id');
    }

    /**
     * Returns code mass generator instance for auto generated specific coupons
     *
     * @return Mage_Core_Model_Abstract|Mage_SalesRule_Model_Coupon_Massgenerator
     */
    public static function getCouponMassGenerator()
    {
        return Mage::getSingleton('salesrule/coupon_massgenerator');
    }

    /**
     * @throws Mage_Core_Exception_Input with one error for each problem of the rule
     */
    #[\Override]
    protected function _beforeSave()
    {
        $this->validateRecord()->throwIfErrors();
        return parent::_beforeSave();
    }

    /**
     * Add an error to $errors for each problem of the rule, and return $errors. The coupon resource model
     * refuses a code that is too long or that another coupon uses. The coupon is a second record, so the
     * service requires its code: other code saves the rule first and creates the coupon after.
     */
    public function validateRecord(Mage_Core_Exception_Input $errors = new Mage_Core_Exception_Input()): Mage_Core_Exception_Input
    {
        $helper = Mage::helper('salesrule');
        $this->_validateScope($errors);

        $actions = $this->getSimpleActions();
        if (!in_array($this->getData('simple_action') ?? self::BY_PERCENT_ACTION, $actions, true)) {
            $this->_addRecordError($errors, 'simple_action', $helper->__('The action must be one of: %s.', implode(', ', $actions)));
        }
        $amount = (float) $this->getDiscountAmount();
        if ($amount < 0) {
            $this->_addRecordError($errors, 'discount_amount', $helper->__('The discount amount must be 0 or more.'));
        } elseif ($amount > 100 && $this->getSimpleAction() === self::BY_PERCENT_ACTION) {
            $this->_addRecordError($errors, 'discount_amount', $helper->__('The discount amount must not be more than 100 for a percent discount.'), ['simple_action']);
        }
        $counts = [
            'discount_qty' => 'Maximum Qty Discount is Applied To',
            'discount_step' => 'Discount Qty Step (Buy X)',
            'uses_per_coupon' => 'Uses per Coupon',
            'uses_per_customer' => 'Uses per Customer',
            'sort_order' => 'Priority',
        ];
        foreach ($counts as $field => $label) {
            if ((float) $this->getData($field) < 0) {
                $this->_addRecordError($errors, $field, $helper->__('%s must be 0 or more.', $helper->__($label)));
            }
        }
        if (!in_array((int) $this->getSimpleFreeShipping(), [0, self::FREE_SHIPPING_ITEM, self::FREE_SHIPPING_ADDRESS], true)) {
            $this->_addRecordError($errors, 'simple_free_shipping', $helper->__('The free shipping option must be 0, 1 or 2.'));
        }

        if (!in_array((int) ($this->getCouponType() ?? self::COUPON_TYPE_NO_COUPON), [self::COUPON_TYPE_NO_COUPON, self::COUPON_TYPE_SPECIFIC, self::COUPON_TYPE_AUTO], true)) {
            $this->_addRecordError($errors, 'coupon_type', $helper->__('The coupon type is not valid.'));
        }
        return $errors;
    }

    /**
     * Return the codes of the actions that a rule accepts: the child nodes of global/salesrule/rule/simple_actions.
     *
     * @return list<string>
     */
    public function getSimpleActions(): array
    {
        $node = Mage::getConfig()->getNode(self::XML_PATH_SIMPLE_ACTIONS);
        return $node ? array_map(strval(...), array_keys($node->asArray())) : self::SIMPLE_ACTIONS;
    }

    /**
     * Set coupon code and uses per coupon
     */
    #[\Override]
    protected function _afterLoad()
    {
        $this->setCouponCode($this->getPrimaryCoupon()->getCode());
        if ($this->getUsesPerCoupon() !== null && !$this->getUseAutoGeneration()) {
            $this->setUsesPerCoupon($this->getPrimaryCoupon()->getUsageLimit());
        }
        return parent::_afterLoad();
    }

    /**
     * Save/delete coupon
     *
     * @return $this
     */
    #[\Override]
    protected function _afterSave()
    {
        $couponCode = trim((string) $this->getCouponCode());
        if (strlen($couponCode)
            && $this->getCouponType() == self::COUPON_TYPE_SPECIFIC
            && !$this->getUseAutoGeneration()
        ) {
            $this->getPrimaryCoupon()
                ->setCode($couponCode)
                ->setUsageLimit($this->getUsesPerCoupon() ?: null)
                ->setUsagePerCustomer($this->getUsesPerCustomer() ?: null)
                ->save();
        } else {
            $this->getPrimaryCoupon()->delete();
        }

        parent::_afterSave();
        return $this;
    }

    /**
     * Initialize rule model data from array.
     * Set store labels if applicable.
     *
     * @return $this
     */
    #[\Override]
    public function loadPost(array $data)
    {
        parent::loadPost($data);

        if (isset($data['store_labels'])) {
            $this->setStoreLabels($data['store_labels']);
        }

        return $this;
    }

    /**
     * Get rule condition combine model instance
     *
     * @return Mage_SalesRule_Model_Rule_Condition_Combine
     */
    #[\Override]
    public function getConditionsInstance()
    {
        return Mage::getModel('salesrule/rule_condition_combine');
    }

    /**
     * Get rule condition product combine model instance
     *
     * @return Mage_SalesRule_Model_Rule_Condition_Product_Combine
     */
    #[\Override]
    public function getActionsInstance()
    {
        return Mage::getModel('salesrule/rule_condition_product_combine');
    }

    /**
     * Returns code generator instance for auto generated coupons
     *
     * @return Mage_SalesRule_Model_Coupon_CodegeneratorInterface
     */
    public static function getCouponCodeGenerator()
    {
        if (!self::$_couponCodeGenerator) {
            return Mage::getSingleton('salesrule/coupon_codegenerator', ['length' => 16]);
        }
        return self::$_couponCodeGenerator;
    }

    /**
     * Set code generator instance for auto generated coupons
     */
    public static function setCouponCodeGenerator(Mage_SalesRule_Model_Coupon_CodegeneratorInterface $codeGenerator): void
    {
        self::$_couponCodeGenerator = $codeGenerator;
    }

    /**
     * Retrieve rule's primary coupon
     *
     * @return Mage_SalesRule_Model_Coupon
     */
    public function getPrimaryCoupon()
    {
        if ($this->_primaryCoupon === null) {
            $this->_primaryCoupon = Mage::getModel('salesrule/coupon');
            $this->_primaryCoupon->loadPrimaryByRule($this->getId());
            $this->_primaryCoupon->setRule($this)->setIsPrimary();
        }
        return $this->_primaryCoupon;
    }

    #[\Override]
    public function getCustomerGroupIds(): array
    {
        if (!$this->hasCustomerGroupIds()) {
            $customerGroupIds = $this->_getResource()->getCustomerGroupIds($this->getId());
            $this->setData('customer_group_ids', (array) $customerGroupIds);
        }
        return parent::getCustomerGroupIds() ?? [];
    }

    /**
     * Get Rule label by specified store
     *
     * @param Mage_Core_Model_Store|int|bool|null $store
     *
     * @return string|bool
     */
    public function getStoreLabel($store = null)
    {
        $storeId = Mage::app()->getStore($store)->getId();
        $labels = $this->getStoreLabels();
        if (isset($labels[$storeId])) {
            return $labels[$storeId];
        }

        if (isset($labels[0]) && $labels[0]) {
            return $labels[0];
        }

        return false;
    }

    /**
     * Set if not yet and retrieve rule store labels
     *
     * @return array<int, string>
     */
    public function getStoreLabels(): array
    {
        if (!$this->hasStoreLabels()) {
            $labels = $this->_getResource()->getStoreLabels((int) $this->getId());
            $this->setStoreLabels($labels);
        }

        return $this->getData('store_labels') ?? [];
    }

    /**
     * Retrieve subordinate coupons
     *
     * @return array<Mage_SalesRule_Model_Coupon>
     */
    public function getCoupons(): array
    {
        if ($this->_coupons === null) {
            $collection = Mage::getResourceModel('salesrule/coupon_collection');
            $collection->addRuleToFilter($this);
            $this->_coupons = $collection->getItems();
        }
        return $this->_coupons;
    }

    /**
     * Retrieve coupon types
     *
     * @return array<int, string>
     */
    public function getCouponTypes(): array
    {
        if ($this->_couponTypes === null) {
            $this->_couponTypes = [
                self::COUPON_TYPE_NO_COUPON => Mage::helper('salesrule')->__('No Coupon'),
                self::COUPON_TYPE_SPECIFIC  => Mage::helper('salesrule')->__('Specific Coupon'),
            ];
            $transport = new \Maho\DataObject([
                'coupon_types'                => $this->_couponTypes,
                'is_coupon_type_auto_visible' => false,
            ]);
            Mage::dispatchEvent('salesrule_rule_get_coupon_types', ['transport' => $transport]);
            $this->_couponTypes = $transport->getCouponTypes();
            if ($transport->getIsCouponTypeAutoVisible()) {
                $this->_couponTypes[self::COUPON_TYPE_AUTO] = Mage::helper('salesrule')->__('Auto');
            }
        }
        return $this->_couponTypes;
    }

    /**
     * Acquire coupon instance
     *
     * @param bool $saveNewlyCreated Whether or not to save newly created coupon
     * @param int $saveAttemptCount Number of attempts to save newly created coupon
     *
     * @return Mage_SalesRule_Model_Coupon|null
     */
    public function acquireCoupon($saveNewlyCreated = true, $saveAttemptCount = 10)
    {
        if ($this->getCouponType() == self::COUPON_TYPE_NO_COUPON) {
            return null;
        }
        if ($this->getCouponType() == self::COUPON_TYPE_SPECIFIC) {
            return $this->getPrimaryCoupon();
        }
        $coupon = Mage::getModel('salesrule/coupon');
        $coupon->setRule($this)
            ->setIsPrimary(false)
            ->setUsageLimit($this->getUsesPerCoupon() ?: null)
            ->setUsagePerCustomer($this->getUsesPerCustomer() ?: null);

        $couponCode = self::getCouponCodeGenerator()->generateCode();
        $coupon->setCode($couponCode);

        $ok = false;
        if (!$saveNewlyCreated) {
            $ok = true;
        } elseif ($this->getId()) {
            for ($attemptNum = 0; $attemptNum < $saveAttemptCount; $attemptNum++) {
                try {
                    $coupon->save();
                } catch (Exception $e) {
                    if ($e instanceof Mage_Core_Exception || $coupon->getId()) {
                        throw $e;
                    }
                    $coupon->setCode(
                        $couponCode
                        . self::getCouponCodeGenerator()->getDelimiter()
                        . sprintf('%04u', random_int(0, 9999)),
                    );
                    continue;
                }
                $ok = true;
                break;
            }
        }
        if (!$ok) {
            Mage::throwException(Mage::helper('salesrule')->__('Can\'t acquire coupon.'));
        }

        return $coupon;
    }

    /**
     * Check cached validation result for specific address
     *
     * @param   Mage_Sales_Model_Quote_Address $address
     * @return  bool
     */
    public function hasIsValidForAddress($address)
    {
        $addressId = $this->_getAddressId($address);
        if ($addressId === null) {
            return false;
        }
        return isset($this->_validatedAddresses[$addressId]);
    }

    /**
     * Set validation result for specific address to results cache
     *
     * @param   Mage_Sales_Model_Quote_Address $address
     * @param   bool $validationResult
     * @return  $this
     */
    public function setIsValidForAddress($address, $validationResult)
    {
        $addressId = $this->_getAddressId($address);
        if ($addressId === null) {
            return $this;
        }
        $this->_validatedAddresses[$addressId] = $validationResult;
        return $this;
    }

    /**
     * Get cached validation result for specific address
     *
     * @param   Mage_Sales_Model_Quote_Address $address
     * @return  bool
     */
    public function getIsValidForAddress($address)
    {
        $addressId = $this->_getAddressId($address);
        if ($addressId === null) {
            return false;
        }
        return $this->_validatedAddresses[$addressId] ?? false;
    }

    /**
     * Return id for address
     *
     * @param   Mage_Sales_Model_Quote_Address $address
     * @return  string
     */
    private function _getAddressId($address)
    {
        if ($address instanceof Mage_Sales_Model_Quote_Address) {
            return $address->getId();
        }
        return $address;
    }

    /**
     * Get discount quantity with proper float casting
     * DBAL returns DECIMAL as string, so we cast to float
     */
    public function getDiscountQty(): ?float
    {
        $value = $this->getData('discount_qty');
        return $value !== null ? (float) $value : null;
    }

    public function getDiscountStep(): ?int
    {
        $value = $this->getData('discount_step');
        return $value === null ? null : (int) $value;
    }

    public function getApplyToShipping(): ?bool
    {
        $value = $this->getData('apply_to_shipping');
        return $value === null ? null : (bool) $value;
    }

    public function setApplyToShipping(?bool $value = true): static
    {
        return $this->setData('apply_to_shipping', $value);
    }

    public function getCouponCode(): ?string
    {
        $value = $this->getData('coupon_code');
        return $value === null ? null : (string) $value;
    }

    public function setCouponCode(?string $value): static
    {
        return $this->setData('coupon_code', $value);
    }

    public function getCouponType(): ?int
    {
        $value = $this->getData('coupon_type');
        return $value === null ? null : (int) $value;
    }

    public function setCouponType(?int $value): static
    {
        return $this->setData('coupon_type', $value);
    }

    public function getDescription(): ?string
    {
        $value = $this->getData('description');
        return $value === null ? null : (string) $value;
    }

    public function setDescription(?string $value): static
    {
        return $this->setData('description', $value);
    }

    public function setDiscountAmount(?float $value): static
    {
        return $this->setData('discount_amount', $value);
    }

    public function setDiscountQty(?float $value): static
    {
        return $this->setData('discount_qty', $value);
    }

    public function setDiscountStep(?int $value): static
    {
        return $this->setData('discount_step', $value);
    }

    public function getFromDate(): ?string
    {
        $value = $this->getData('from_date');
        return $value === null ? null : (string) $value;
    }

    public function setFromDate(?string $value): static
    {
        return $this->setData('from_date', $value);
    }

    public function getIsActive(): ?bool
    {
        $value = $this->getData('is_active');
        return $value === null ? null : (bool) $value;
    }

    public function setIsActive(?bool $value = true): static
    {
        return $this->setData('is_active', $value);
    }

    public function getIsAdvanced(): ?bool
    {
        $value = $this->getData('is_advanced');
        return $value === null ? null : (bool) $value;
    }

    public function setIsAdvanced(?bool $value = true): static
    {
        return $this->setData('is_advanced', $value);
    }

    public function getIsRss(): ?bool
    {
        $value = $this->getData('is_rss');
        return $value === null ? null : (bool) $value;
    }

    public function setIsRss(?bool $value = true): static
    {
        return $this->setData('is_rss', $value);
    }

    public function getName(): ?string
    {
        $value = $this->getData('name');
        return $value === null ? null : (string) $value;
    }

    public function setName(?string $value): static
    {
        return $this->setData('name', $value);
    }

    public function getProductIds(): ?string
    {
        $value = $this->getData('product_ids');
        return $value === null ? null : (string) $value;
    }

    public function setProductIds(?string $value): static
    {
        return $this->setData('product_ids', $value);
    }

    public function getRuleId(): ?int
    {
        $value = $this->getData('rule_id');
        return $value === null ? null : (int) $value;
    }

    public function getSimpleAction(): ?string
    {
        $value = $this->getData('simple_action');
        return $value === null ? null : (string) $value;
    }

    public function setSimpleAction(?string $value): static
    {
        return $this->setData('simple_action', $value);
    }

    public function getSimpleFreeShipping(): ?int
    {
        $value = $this->getData('simple_free_shipping');
        return $value === null ? null : (int) $value;
    }

    public function setSimpleFreeShipping(?int $value): static
    {
        return $this->setData('simple_free_shipping', $value);
    }

    public function getSortOrder(): ?int
    {
        $value = $this->getData('sort_order');
        return $value === null ? null : (int) $value;
    }

    public function setSortOrder(?int $value): static
    {
        return $this->setData('sort_order', $value);
    }

    public function getStopRulesProcessing(): ?bool
    {
        $value = $this->getData('stop_rules_processing');
        return $value === null ? null : (bool) $value;
    }

    public function setStopRulesProcessing(?bool $value = true): static
    {
        return $this->setData('stop_rules_processing', $value);
    }

    /**
     * @param array<int, string>|null $value
     */
    public function setStoreLabels(?array $value): static
    {
        return $this->setData('store_labels', $value);
    }

    public function getTimesUsed(): ?int
    {
        $value = $this->getData('times_used');
        return $value === null ? null : (int) $value;
    }

    public function setTimesUsed(?int $value): static
    {
        return $this->setData('times_used', $value);
    }

    public function getToDate(): ?string
    {
        $value = $this->getData('to_date');
        return $value === null ? null : (string) $value;
    }

    public function setToDate(?string $value): static
    {
        return $this->setData('to_date', $value);
    }

    public function getUseAutoGeneration(): ?bool
    {
        $value = $this->getData('use_auto_generation');
        return $value === null ? null : (bool) $value;
    }

    public function setUseAutoGeneration(?bool $value = true): static
    {
        return $this->setData('use_auto_generation', $value);
    }

    public function getUsesPerCoupon(): ?int
    {
        $value = $this->getData('uses_per_coupon');
        return $value === null ? null : (int) $value;
    }

    public function setUsesPerCoupon(?int $value): static
    {
        return $this->setData('uses_per_coupon', $value);
    }

    public function getUsesPerCustomer(): ?int
    {
        $value = $this->getData('uses_per_customer');
        return $value === null ? null : (int) $value;
    }

    public function setUsesPerCustomer(?int $value): static
    {
        return $this->setData('uses_per_customer', $value);
    }

}
