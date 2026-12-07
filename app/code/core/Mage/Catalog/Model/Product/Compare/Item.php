<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * Catalog Compare Item Model
 *
 * @package    Mage_Catalog
 *
 * @method Mage_Catalog_Model_Resource_Product_Compare_Item _getResource()
 * @method Mage_Catalog_Model_Resource_Product_Compare_Item getResource()
 *
 * @method bool hasVisitorId()
 * @method bool hasCustomerId()
 * @method bool hasStoreId()
 */
class Mage_Catalog_Model_Product_Compare_Item extends Mage_Core_Model_Abstract
{
    /**
     * Model cache tag
     *
     * @var string|bool|list<string>
     */
    #[\Override]
    protected string|bool|array $_cacheTag = 'catalog_compare_item';

    /**
     * Prefix of model events names
     */
    #[\Override]
    protected string $_eventPrefix = 'catalog_compare_item';

    /**
     * Parameter name in event
     *
     * In observe method you can use $observer->getEvent()->getItem() in this case
     */
    #[\Override]
    protected string $_eventObject = 'item';

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalog/product_compare_item');
    }

    /**
     * Set current store before save
     *
     * @return $this
     */
    #[\Override]
    protected function _beforeSave(): static
    {
        parent::_beforeSave();
        if (!$this->hasStoreId()) {
            $this->setStoreId(Mage::app()->getStore()->getId());
        }

        return $this;
    }

    /**
     * Save object data
     *
     * @return $this
     */
    #[\Override]
    public function save(): static
    {
        if ($this->hasCustomerId() || $this->hasVisitorId()) {
            parent::save();
        }
        return $this;
    }

    /**
     * Tell the observers that the product left the compare list, and count the list of the session again. Each
     * caller that deletes one item gets both: the storefront and the admin order create.
     */
    #[\Override]
    protected function _afterDelete(): static
    {
        parent::_afterDelete();
        Mage::dispatchEvent('catalog_product_compare_remove_product', ['product' => $this]);
        Mage::helper('catalog/product_compare')->calculate();

        return $this;
    }

    /**
     * Add customer data from customer object
     */
    public function addCustomerData(Mage_Customer_Model_Customer $customer): static
    {
        $customerId = $customer->getId();
        return $this->setCustomerId($customerId === null ? null : (int) $customerId);
    }

    /**
     * Set visitor
     */
    public function addVisitorId(?int $visitorId): static
    {
        return $this->setVisitorId($visitorId);
    }

    /**
     * Load compare item by product
     *
     * @return $this
     */
    public function loadByProduct(int|Mage_Catalog_Model_Product $product): static
    {
        $this->_getResource()->loadByProduct($this, $product);
        return $this;
    }

    /**
     * Set product data
     *
     * @return $this
     */
    public function addProductData(int|\Mage_Catalog_Model_Product $product): static
    {
        if ($product instanceof Mage_Catalog_Model_Product) {
            $this->setProductId($product->getId());
        } elseif ((int) $product) {
            $this->setProductId((int) $product);
        }

        return $this;
    }

    /**
     * Retrieve data for save
     *
     * @return array{customer_id: ?int, visitor_id: ?int, product_id: ?int}
     */
    public function getDataForSave(): array
    {
        $customerId = $this->getCustomerId();
        $visitorId = $this->getVisitorId();
        return [
            'customer_id' => $customerId === null ? null : (int) $customerId,
            'visitor_id'  => $visitorId === null ? null : (int) $visitorId,
            'product_id'  => $this->getProductId(),
        ];
    }

    /**
     * Customer login bind process
     *
     * @return $this
     */
    #[Maho\Config\Observer('customer_login', area: 'frontend')]
    public function bindCustomerLogin(): static
    {
        $this->_getResource()->updateCustomerFromVisitor($this);

        Mage::helper('catalog/product_compare')->setCustomerId((int) $this->getCustomerId())->calculate();
        return $this;
    }

    /**
     * Customer logout bind process
     *
     * @return $this
     */
    #[Maho\Config\Observer('customer_logout', area: 'frontend')]
    public function bindCustomerLogout(?\Maho\Event\Observer $observer = null): static
    {
        $this->_getResource()->purgeVisitorByCustomer($this);

        Mage::helper('catalog/product_compare')->calculate(true);
        return $this;
    }

    /**
     * Clean compare items
     *
     * @return $this
     */
    public function clean(): static
    {
        $this->_getResource()->clean();
        return $this;
    }

    /**
     * Retrieve Customer Id if loggined
     *
     * @return int
     */
    public function getCustomerId(): ?int
    {
        if (!$this->hasData('customer_id')) {
            $customerId = Mage::getSingleton('customer/session')->getCustomerId();
            $this->setData('customer_id', $customerId);
        }
        $value = $this->getData('customer_id');
        return $value === null ? null : (int) $value;
    }

    /**
     * Retrieve Visitor Id
     *
     * @return int
     */
    public function getVisitorId(): ?int
    {
        if (!$this->hasData('visitor_id')) {
            $visitorId = Mage::getSingleton('log/visitor')->getVisitorId();
            $this->setData('visitor_id', $visitorId);
        }
        $value = $this->getData('visitor_id');
        return $value === null ? null : (int) $value;
    }

    public function setCustomerId(?int $value): static
    {
        return $this->setData('customer_id', $value);
    }

    public function getProductId(): ?int
    {
        $value = $this->getData('product_id');
        return $value === null ? null : (int) $value;
    }

    public function setProductId(?int $value): static
    {
        return $this->setData('product_id', $value);
    }

    public function getStoreId(): ?int
    {
        $value = $this->getData('store_id');
        return $value === null ? null : (int) $value;
    }

    public function setStoreId(?int $value): static
    {
        return $this->setData('store_id', $value);
    }

    public function setVisitorId(?int $value): static
    {
        return $this->setData('visitor_id', $value);
    }

}
