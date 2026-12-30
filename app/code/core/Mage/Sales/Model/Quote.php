<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

/**
 * Quote model
 *
 * Supported events:
 *  sales_quote_load_after
 *  sales_quote_save_before
 *  sales_quote_save_after
 *  sales_quote_delete_before
 *  sales_quote_delete_after
 *
 * @method Mage_Sales_Model_Resource_Quote _getResource()
 * @method Mage_Sales_Model_Resource_Quote getResource()
 *
 * @method bool hasCanApplyMsrp()
 * @method bool hasChangedFlag()
 * @method bool hasForcedCurrency()
 * @method bool hasItemsCollection()
 * @method bool hasStoreId()
 *
 * @phpstan-import-type CalculationStep from Mage_Tax_Model_Resource_Calculation
 */
class Mage_Sales_Model_Quote extends Mage_Core_Model_Abstract
{
    #[\Override]
    protected string $_eventPrefix = 'sales_quote';
    #[\Override]
    protected string $_eventObject = 'quote';

    /**
     * Model cache tag for clear cache in after save and after delete
     *
     * When you use true - all cache will be clean
     *
     * @var string|bool|list<string>
     */
    #[\Override]
    protected string|bool|array $_cacheTag = 'quote';

    /**
     * Quote customer model object
     */
    protected ?Mage_Customer_Model_Customer $_customer = null;

    /**
     * Quote addresses collection
     */
    protected ?Mage_Sales_Model_Resource_Quote_Address_Collection $_addresses = null;

    /**
     * Quote items collection
     */
    protected ?Mage_Sales_Model_Resource_Quote_Item_Collection $_items = null;

    /**
     * Quote payments
     */
    protected ?Mage_Sales_Model_Resource_Quote_Payment_Collection $_payments = null;

    /**
     * Different groups of error infos
     *
     * @var array<string, Mage_Sales_Model_Status_List> the error information of the quote, by error type
     */
    protected array $_errorInfoGroups = [];

    /**
     * Whether quote should not be saved
     */
    protected bool $_preventSaving = false;

    /**
     * Not in the data of the model, because load() replaces the data
     */
    private ?bool $isSuperMode = null;

    /**
     * Init resource model
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('sales/quote');
    }

    /**
     * Get quote store identifier
     */
    public function getStoreId(): ?int
    {
        if (!$this->hasStoreId()) {
            return Mage::app()->getStore()->getId();
        }
        return (int) $this->_getData('store_id');
    }

    /**
     * Get quote store model object
     */
    public function getStore(): ?Mage_Core_Model_Store
    {
        return Mage::app()->getStore($this->getStoreId());
    }

    /**
     * Declare quote store model
     */
    public function setStore(Mage_Core_Model_Store $store): static
    {
        if (!$this->hasStoreId() || $this->getStoreId() != $store->getId()) {
            $this->setStoreId($store->getId());
        }
        return $this;
    }

    /**
     * Get all available store ids for quote
     *
     * @return array<int, int> the IDs of the store views that share the quote
     */
    public function getSharedStoreIds(): array
    {
        $ids = $this->_getData('shared_store_ids');
        if (is_null($ids) || !is_array($ids)) {
            if ($website = $this->getWebsite()) {
                return $website->getStoreIds();
            }
            return $this->getStore()->getWebsite()->getStoreIds();
        }
        return $ids;
    }

    /**
     * @throws Mage_Core_Exception
     */
    #[\Override]
    protected function _beforeSave(): static
    {
        $this->refreshCurrencyStamp();

        if (!$this->hasChangedFlag() || $this->getChangedFlag() == true) {
            $this->setIsChanged();
        } else {
            $this->setIsChanged(false);
        }

        if ($this->_customer) {
            $this->setCustomerId($this->_customer->getId());
        }

        return parent::_beforeSave();
    }

    /**
     * Price this quote in a currency other than the store's, refusing one with no rate from base.
     *
     * @throws Mage_Core_Exception
     */
    public function setForcedCurrency(Mage_Directory_Model_Currency $currency): static
    {
        $baseCode = $this->getStore()->getBaseCurrencyCode();
        $code = (string) $currency->getCode();

        if (Mage::helper('directory')->getRate($baseCode, $code) === null) {
            Mage::throwException(Mage::helper('directory')->__('There is no exchange rate from %s to %s.', $baseCode, $code));
        }

        $this->setData('forced_currency', $currency);

        return $this;
    }

    /**
     * Restate which currency this quote's amounts are in, from the store as it
     * is right now. Shared with placement, which needs these fields refreshed
     * without saving, so the two can never drift apart.
     *
     * global - currency which is set for default in backend
     * base - currency which is set for current website. all attributes that
     *      have 'base_' prefix saved in this currency
     * store - all the time it was currency of website and all attributes
     *      with 'base_' were saved in this currency. From now on it is
     *      deprecated and will be duplication of base currency code.
     * quote/order - currency which was selected by customer or configured by
     *      admin for current store. currency in which customer sees
     *      price thought all checkout.
     *
     * Rates:
     *      store_to_base & store_to_quote/store_to_order - are deprecated
     *      base_to_global & base_to_quote/base_to_order - must be used instead
     */
    public function refreshCurrencyStamp(): static
    {
        $globalCurrencyCode  = Mage::app()->getBaseCurrencyCode();
        $baseCurrency = $this->getStore()->getBaseCurrency();

        if ($this->hasForcedCurrency()) {
            $quoteCurrency = $this->getForcedCurrency();
        } else {
            $quoteCurrency = $this->getStore()->getCurrentCurrency();
        }

        $this->setGlobalCurrencyCode($globalCurrencyCode);
        $this->setBaseCurrencyCode($baseCurrency->getCode());
        $this->setStoreCurrencyCode($baseCurrency->getCode());
        $this->setQuoteCurrencyCode($quoteCurrency->getCode());

        // No rate is stamped as no rate: a zero reads like one, and converts the quote to nothing.
        $rates = Mage::helper('directory');
        $baseToGlobalRate = $rates->getRateOrWarn($baseCurrency->getCode(), $globalCurrencyCode, 'a quote currency stamp');
        $baseToQuoteRate  = $rates->getRateOrWarn($baseCurrency->getCode(), $quoteCurrency->getCode(), 'a quote currency stamp');

        //deprecated, read above
        $this->setStoreToBaseRate($baseToGlobalRate);
        $this->setStoreToQuoteRate($baseToQuoteRate);

        $this->setBaseToGlobalRate($baseToGlobalRate);
        $this->setBaseToQuoteRate($baseToQuoteRate);

        return $this;
    }

    /**
     * Save related items
     */
    #[\Override]
    protected function _afterSave(): static
    {
        parent::_afterSave();

        if ($this->_addresses !== null) {
            $this->getAddressesCollection()->save();
        }

        if ($this->_items !== null) {
            $this->getItemsCollection()->save();
        }

        if ($this->_payments !== null) {
            $this->getPaymentsCollection()->save();
        }
        return $this;
    }

    /**
     * Gives an order placed from this quote an order copy of each uploaded option file it lacks
     *
     * The quote copies stay: other quotes can name the same file, and the nightly sweep deletes the
     * ones that nothing uses.
     */
    #[\Override]
    protected function _beforeDelete(): static
    {
        // A copy that fails keeps the quote, so the sweep keeps its files for the next attempt
        $this->_getResource()->copyOrderedItemFiles($this);

        return parent::_beforeDelete();
    }

    /**
     * Loading quote data by customer
     */
    public function loadByCustomer(Mage_Customer_Model_Customer|int $customer): static
    {
        if ($customer instanceof Mage_Customer_Model_Customer) {
            $customerId = (int) $customer->getId();
        } else {
            $customerId = $customer;
        }
        // A customer with no id has no cart, and a guest cart can hold customer_id 0
        if ($customerId) {
            $this->_getResource()->loadByCustomerId($this, $customerId);
        }
        $this->_afterLoad();
        $this->setOrigData();
        $this->setDataChanges(false);
        return $this;
    }

    /**
     * Loading only active quote
     *
     * @param int|string|null $quoteId A quote ID, also as a session or a request holds it
     */
    public function loadActive(int|string|null $quoteId): static
    {
        $this->_getResource()->loadActive($this, $quoteId === null ? null : (int) $quoteId);
        $this->_afterLoad();
        $this->setOrigData();
        $this->setDataChanges(false);
        return $this;
    }

    /**
     * Loading quote by identifier
     *
     * @param int|string|null $quoteId A quote ID, also as a session or a request holds it
     */
    public function loadByIdWithoutStore(int|string|null $quoteId): static
    {
        $this->_getResource()->loadByIdWithoutStore($this, $quoteId === null ? null : (int) $quoteId);
        $this->_afterLoad();
        $this->setOrigData();
        $this->setDataChanges(false);
        return $this;
    }

    /**
     * Assign customer model object data to quote
     */
    public function assignCustomer(Mage_Customer_Model_Customer $customer): static
    {
        return $this->assignCustomerWithAddressChange($customer);
    }

    /**
     * Assign customer model to quote with billing and shipping address change
     *
     * @throws Mage_Core_Exception
     */
    public function assignCustomerWithAddressChange(
        Mage_Customer_Model_Customer    $customer,
        ?Mage_Sales_Model_Quote_Address  $billingAddress = null,
        ?Mage_Sales_Model_Quote_Address  $shippingAddress = null,
    ): static {
        if ($customer->getId()) {
            $this->setCustomer($customer);

            if (!is_null($billingAddress)) {
                $this->setBillingAddress($billingAddress);
            } else {
                $defaultBillingAddress = $customer->getDefaultBillingAddress();
                if ($defaultBillingAddress && $defaultBillingAddress->getId()) {
                    $billingAddress = Mage::getModel('sales/quote_address')
                        ->importCustomerAddress($defaultBillingAddress);
                    $this->setBillingAddress($billingAddress);
                }
            }

            if (is_null($shippingAddress)) {
                $defaultShippingAddress = $customer->getDefaultShippingAddress();
                if ($defaultShippingAddress && $defaultShippingAddress->getId()) {
                    $shippingAddress = Mage::getModel('sales/quote_address')
                        ->importCustomerAddress($defaultShippingAddress);
                } else {
                    $shippingAddress = Mage::getModel('sales/quote_address');
                }
            }
            $this->setShippingAddress($shippingAddress);
        }

        return $this;
    }

    /**
     * Define customer object
     */
    public function setCustomer(Mage_Customer_Model_Customer $customer): static
    {
        $this->_customer = $customer;
        $this->setCustomerId($customer->getId());
        Mage::helper('core')->copyFieldset('customer_account', 'to_quote', $customer, $this);
        return $this;
    }

    /**
     * Retrieve customer model object
     */
    public function getCustomer(): Mage_Customer_Model_Customer
    {
        if (is_null($this->_customer)) {
            $this->_customer = Mage::getModel('customer/customer');
            if ($customerId = $this->getCustomerId()) {
                $this->_customer->load($customerId);
                if (!$this->_customer->getId()) {
                    $this->_customer->setCustomerId(null);
                }
            }
        }
        return $this->_customer;
    }

    public function getCustomerGroupId(): int
    {
        if ($this->hasData('customer_group_id')) {
            return (int) $this->getData('customer_group_id');
        }
        if ($this->getCustomerId()) {
            return (int) $this->getCustomer()->getGroupId();
        }
        return Mage_Customer_Model_Group::NOT_LOGGED_IN_ID;
    }

    public function getCustomerTaxClassId(): ?int
    {
        /*
        * tax class can vary at any time. so instead of using the value from session,
        * we need to retrieve from db every time to get the correct tax class
        */
        //if (!$this->getData('customer_group_id') && !$this->getData('customer_tax_class_id')) {
        $classId = Mage::getModel('customer/group')->getTaxClassId($this->getCustomerGroupId());
        $this->setCustomerTaxClassId($classId);
        //}

        return $classId;
    }

    /**
     * Retrieve quote address collection
     */
    public function getAddressesCollection(): Mage_Sales_Model_Resource_Quote_Address_Collection
    {
        if (is_null($this->_addresses)) {
            $this->_addresses = Mage::getModel('sales/quote_address')->getCollection()
                ->setQuoteFilter((int) $this->getId());

            if ($this->getId()) {
                foreach ($this->_addresses as $address) {
                    $address->setQuote($this);
                }
            }
        }
        return $this->_addresses;
    }

    /**
     * Retrieve quote address by type
     */
    protected function _getAddressByType(string $type): Mage_Sales_Model_Quote_Address
    {
        foreach ($this->getAddressesCollection() as $address) {
            if ($address->getAddressType() == $type && !$address->isDeleted()) {
                return $address;
            }
        }

        $address = Mage::getModel('sales/quote_address')->setAddressType($type);
        $this->addAddress($address);
        return $address;
    }

    /**
     * Retrieve quote billing address
     */
    #[\Override]
    public function getBillingAddress(): Mage_Sales_Model_Quote_Address
    {
        return $this->_getAddressByType(Mage_Sales_Model_Quote_Address::TYPE_BILLING);
    }

    /**
     * Retrieve quote shipping address
     */
    #[\Override]
    public function getShippingAddress(): Mage_Sales_Model_Quote_Address
    {
        return $this->_getAddressByType(Mage_Sales_Model_Quote_Address::TYPE_SHIPPING);
    }

    /**
     * @return Mage_Sales_Model_Quote_Address[]
     */
    public function getAllShippingAddresses(): array
    {
        $addresses = [];
        foreach ($this->getAddressesCollection() as $address) {
            if ($address->getAddressType() == Mage_Sales_Model_Quote_Address::TYPE_SHIPPING
                && !$address->isDeleted()
            ) {
                $addresses[] = $address;
            }
        }
        return $addresses;
    }

    /**
     * @return Mage_Sales_Model_Quote_Address[]
     */
    public function getAllAddresses(): array
    {
        $addresses = [];
        foreach ($this->getAddressesCollection() as $address) {
            if (!$address->isDeleted()) {
                $addresses[] = $address;
            }
        }
        return $addresses;
    }

    public function getAddressById(int $addressId): \Mage_Sales_Model_Quote_Address|false
    {
        foreach ($this->getAddressesCollection() as $address) {
            if ($address->getId() == $addressId) {
                return $address;
            }
        }
        return false;
    }

    public function getAddressByCustomerAddressId(int $addressId): \Mage_Sales_Model_Quote_Address|false
    {
        foreach ($this->getAddressesCollection() as $address) {
            if (!$address->isDeleted() && $address->getCustomerAddressId() == $addressId) {
                return $address;
            }
        }
        return false;
    }

    public function getShippingAddressByCustomerAddressId(int $addressId): \Mage_Sales_Model_Quote_Address|false
    {
        foreach ($this->getAddressesCollection() as $address) {
            if (!$address->isDeleted() && $address->getAddressType() == Mage_Sales_Model_Quote_Address::TYPE_SHIPPING
                && $address->getCustomerAddressId() == $addressId
            ) {
                return $address;
            }
        }
        return false;
    }

    public function removeAddress(int $addressId): static
    {
        foreach ($this->getAddressesCollection() as $address) {
            if ($address->getId() == $addressId) {
                $address->isDeleted(true);
                break;
            }
        }
        return $this;
    }

    /**
     * Leave no more than one billing and one shipping address, fill them with default data
     */
    public function removeAllAddresses(): static
    {
        $addressByType = [];
        $addressesCollection = $this->getAddressesCollection();

        // mark all addresses as deleted
        foreach ($addressesCollection as $address) {
            $type = $address->getAddressType();
            if (!isset($addressByType[$type]) || $addressByType[$type]->getId() > $address->getId()) {
                $addressByType[$type] = $address;
            }
            $address->isDeleted(true);
        }

        // create new billing and shipping addresses filled with default values, set this data to existing records
        foreach ($addressByType as $type => $address) {
            $id = $address->getId();
            $emptyAddress = $this->_getAddressByType($type);
            $address->setData($emptyAddress->getData())->setId($id)->isDeleted(false);
            $emptyAddress->setDeleteImmediately();
        }

        // remove newly created billing and shipping addresses from collection to avoid senseless delete queries
        foreach ($addressesCollection as $key => $item) {
            if ($item->getDeleteImmediately()) {
                $addressesCollection->removeItemByKey($key);
            }
        }

        return $this;
    }

    /**
     * @throws Mage_Core_Exception
     */
    public function addAddress(Mage_Sales_Model_Quote_Address $address): static
    {
        $address->setQuote($this);
        if (!$address->getId()) {
            $this->getAddressesCollection()->addItem($address);
        }
        return $this;
    }

    public function setBillingAddress(Mage_Sales_Model_Quote_Address $address): static
    {
        $this->getBillingAddress()->addData($address->getData());
        return $this;
    }

    public function setShippingAddress(Mage_Sales_Model_Quote_Address $address): static
    {
        $this->getShippingAddress()->addData($address->getData());
        return $this;
    }

    public function addShippingAddress(Mage_Sales_Model_Quote_Address $address): static
    {
        $this->setShippingAddress($address);
        return $this;
    }

    /**
     * Retrieve quote items collection
     */
    public function getItemsCollection(bool $useCache = true): ?Mage_Sales_Model_Resource_Quote_Item_Collection
    {
        if ($this->hasItemsCollection()) {
            return $this->getData('items_collection');
        }
        if (is_null($this->_items)) {
            $this->_items = Mage::getModel('sales/quote_item')->getCollection();
            $this->_items->setQuote($this);
        }
        return $this->_items;
    }

    /**
     * Retrieve quote items array
     *
     * @return Mage_Sales_Model_Quote_Item[]
     */
    public function getAllItems(): array
    {
        $items = [];
        foreach ($this->getItemsCollection() as $item) {
            if (!$item->isDeleted()) {
                $items[] =  $item;
            }
        }
        return $items;
    }

    /**
     * Get array of all items what can be display directly
     *
     * @return Mage_Sales_Model_Quote_Item[]
     */
    public function getAllVisibleItems(): array
    {
        $items = [];
        foreach ($this->getItemsCollection() as $item) {
            if (!$item->isDeleted() && !$item->getParentItemId()) {
                $items[] =  $item;
            }
        }
        return $items;
    }

    /**
     * Checking items availability
     */
    public function hasItems(): bool
    {
        return count($this->getAllItems()) > 0;
    }

    /**
     * Checking availability of items with decimal qty
     */
    public function hasItemsWithDecimalQty(): bool
    {
        return array_any($this->getAllItems(), fn(\Mage_Sales_Model_Quote_Item $item): bool => $item->getProduct()->getStockItem()
            && $item->getProduct()->getStockItem()->getIsQtyDecimal());
    }

    /**
     * Checking product exist in Quote
     */
    public function hasProductId(int $productId): bool
    {
        return array_any($this->getAllItems(), fn(\Mage_Sales_Model_Quote_Item $item): bool => $item->getProductId() == $productId);
    }

    public function getItemById(?int $itemId): ?Mage_Sales_Model_Quote_Item
    {
        $quoteItem = $this->getItemsCollection()->getItemById($itemId);
        if ($quoteItem) {
            return $quoteItem;
        }
        foreach ($this->getItemsCollection() as $item) {
            if ($item->getId() == $itemId) {
                return $item;
            }
        }
        return null;
    }

    /**
     * Return the cart line $itemId, or null. The items inside a bundle or a configurable product are not cart lines.
     */
    public function getVisibleItemById(int $itemId): ?Mage_Sales_Model_Quote_Item
    {
        foreach ($this->getAllVisibleItems() as $item) {
            if ((int) $item->getId() === $itemId) {
                return $item;
            }
        }
        return null;
    }

    /**
     * Delete quote item. If it does not have identifier then it will be only removed from collection
     */
    public function deleteItem(Mage_Sales_Model_Quote_Item $item): static
    {
        if ($item->getId()) {
            $this->removeItem($item->getId());
        } else {
            $quoteItems = $this->getItemsCollection();
            $items = [$item];
            if ($item->getHasChildren()) {
                foreach ($item->getChildren() as $child) {
                    $items[] = $child;
                }
            }
            foreach ($quoteItems as $key => $quoteItem) {
                foreach ($items as $item) {
                    if ($quoteItem->compare($item)) {
                        $quoteItems->removeItemByKey($key);
                    }
                }
            }
        }

        return $this;
    }

    /**
     * Remove quote item by item identifier
     */
    public function removeItem(?int $itemId): static
    {
        $item = $this->getItemById($itemId);

        if ($item) {
            $item->setQuote($this);
            $item->isDeleted(true);
            if ($item->getHasChildren()) {
                foreach ($item->getChildren() as $child) {
                    $child->isDeleted(true);
                }
            }

            $parent = $item->getParentItem();
            if ($parent) {
                $parent->isDeleted(true);
            }

            Mage::dispatchEvent('sales_quote_remove_item', ['quote_item' => $item]);
        }

        return $this;
    }

    /**
     * Mark all quote items as deleted (empty quote)
     */
    public function removeAllItems(): static
    {
        foreach ($this->getItemsCollection() as $itemId => $item) {
            if (is_null($item->getId())) {
                $this->getItemsCollection()->removeItemByKey($itemId);
            } else {
                $item->isDeleted(true);
            }
        }
        return $this;
    }

    /**
     * Adding new item to quote
     */
    public function addItem(Mage_Sales_Model_Quote_Item $item): static
    {
        $item->setQuote($this);
        if (!$item->getId()) {
            // Load the saved items first: a later load would assign options to this unsaved item too
            $this->getItemsCollection()->load()->addItem($item);
            Mage::dispatchEvent('sales_quote_add_item', ['quote_item' => $item]);
        }
        return $this;
    }

    /**
     * Advanced func to add product to quote - processing mode can be specified there.
     * Returns error message if product type instance can't prepare product.
     */
    public function addProductAdvanced(Mage_Catalog_Model_Product $product, float|Maho\DataObject|null $request = null, ?string $processMode = null): Mage_Sales_Model_Quote_Item|string|null
    {
        $request ??= 1;
        if (is_numeric($request)) {
            $request = new \Maho\DataObject(['qty' => $request]);
        }

        $cartCandidates = $product->getTypeInstance(true)
            ->prepareForCartAdvanced($request, $product, $processMode);

        /**
         * Error message
         */
        if (is_string($cartCandidates)) {
            return $cartCandidates;
        }

        $parentItem = null;
        $errors = [];
        $items = [];
        $oldQtys = [];
        foreach ($cartCandidates as $candidate) {
            // Child items can be sticked together only within their parent
            $stickWithinParent = $candidate->getParentProductId() ? $parentItem : null;
            $candidate->setStickWithinParent($stickWithinParent);
            $item = $this->_addCatalogProduct($candidate, $candidate->getCartQty());
            $items[] = $item;

            /**
             * As parent item we should always use the item of first added product
             */
            if (!$parentItem) {
                $parentItem = $item;
            }
            if ($candidate->getParentProductId()) {
                $item->setParentItem($parentItem);
            }

            /**
             * We specify qty after we know about parent (for stock)
             */
            $oldQtys[] = $item->getQty();
            $item->addQty($candidate->getCartQty());

            // collect errors instead of throwing first one
            if ($item->getHasError()) {
                $message = $item->getMessage();
                if (!in_array($message, $errors)) { // filter duplicate messages
                    $errors[] = $message;
                }
            }
        }
        if ($errors !== []) {
            // A caller can ignore the exception and save the cart, so an existing line gets its old quantity back
            foreach ($items as $index => $item) {
                if ($oldQtys[$index] > 0 && !$item->getParentItem()) {
                    $item->setQty($oldQtys[$index]);
                }
            }
            Mage::throwException(implode("\n", $errors));
        }

        Mage::dispatchEvent('sales_quote_product_add_after', ['items' => $items]);

        return $parentItem;
    }

    /**
     * Add product to quote
     *
     * return error message if product type instance can't prepare product
     */
    public function addProduct(Mage_Catalog_Model_Product $product, float|\Maho\DataObject|null $request = null): Mage_Sales_Model_Quote_Item|string
    {
        return $this->addProductAdvanced(
            $product,
            $request,
            Mage_Catalog_Model_Product_Type_Abstract::PROCESS_MODE_FULL,
        );
    }

    /**
     * Adding catalog product object data to quote
     *
     * @throws Mage_Core_Model_Store_Exception
     */
    protected function _addCatalogProduct(Mage_Catalog_Model_Product $product, ?float $qty = 1.0): Mage_Sales_Model_Quote_Item
    {
        $newItem = false;
        $item = $this->getItemByProduct($product);
        if (!$item) {
            $item = Mage::getModel('sales/quote_item');
            $item->setQuote($this);
            if (Mage::app()->getStore()->isAdmin()) {
                $item->setStoreId($this->getStore()->getId());
            } else {
                $item->setStoreId(Mage::app()->getStore()->getId());
            }
            $newItem = true;
        }

        // A saved child item keeps its qty and its product. The order shows the options of the last add
        if ($item->getId() && $product->getParentProductId()) {
            // The cart saves the options of a changed item only, and setOptions() does not mark the item as changed
            return $item->setOptions($product->getCustomOptions())->setDataChanges(true);
        }

        $item->setOptions($product->getCustomOptions())
            ->setProduct($product);

        // Add only item that is not in quote already (there can be other new or already saved item
        if ($newItem) {
            $this->addItem($item);
        }

        return $item;
    }

    /**
     * Updates quote item with new configuration
     *
     * $params sets how current item configuration must be taken into account and additional options.
     * It's passed to Mage_Catalog_Helper_Product->addParamsToBuyRequest() to compose resulting buyRequest.
     *
     * Basically it can hold
     * - 'current_config', \Maho\DataObject or array - current buyRequest that configures product in this item,
     *   used to restore currently attached files
     * - 'files_prefix': string[a-z0-9_] - prefix that was added at frontend to names of file options (file inputs), so they won't
     *   intersect with other submitted options
     *
     * For more options see Mage_Catalog_Helper_Product->addParamsToBuyRequest()
     *
     * @param array<string, mixed>|\Maho\DataObject|null $params
     *
     * @see Mage_Catalog_Helper_Product::addParamsToBuyRequest()
     */
    public function updateItem(int $itemId, \Maho\DataObject $buyRequest, array|\Maho\DataObject|null $params = null): Mage_Sales_Model_Quote_Item
    {
        $item = $this->getItemById($itemId);
        if (!$item) {
            Mage::throwException(Mage::helper('sales')->__('Wrong quote item id to update configuration.'));
        }
        $productId = $item->getProduct()->getId();

        //We need to create new clear product instance with same $productId
        //to set new option values from $buyRequest
        $product = Mage::getModel('catalog/product')
            ->setStoreId($this->getStore()->getId())
            ->load($productId);

        if (!$params) {
            $params = new \Maho\DataObject();
        } elseif (is_array($params)) {
            $params = new \Maho\DataObject($params);
        }
        $currentConfig = $item->getBuyRequest();
        // The configure page of a grouped child is the page of the child, so its form does not post the grouped product
        if ($buyRequest->getData('super_product_config') === null && $currentConfig->getData('super_product_config') !== null) {
            $buyRequest->setData('super_product_config', $currentConfig->getData('super_product_config'));
        }
        $params->setCurrentConfig($currentConfig);
        $buyRequest = Mage::helper('catalog/product')->addParamsToBuyRequest($buyRequest, $params);

        // The result replaces this item, so the stock check must not count both
        $oldQty = $item->getQty();
        $item->setData('qty', 0);
        try {
            $resultItem = $this->addProduct($product, $buyRequest);
            if (is_string($resultItem)) {
                Mage::throwException($resultItem);
            }
        } finally {
            $item->setData('qty', $oldQty);
        }

        if ($resultItem->getParentItem()) {
            /** @var Mage_Sales_Model_Quote_Item $resultItem */
            $resultItem = $resultItem->getParentItem();
        }

        if ($resultItem->getId() != $itemId) {
            /*
             * Product configuration didn't stick to original quote item
             * It either has same configuration as some other quote item's product or completely new configuration
             */
            $this->removeItem($itemId);

            $items = $this->getAllItems();
            foreach ($items as $item) {
                if (($item->getProductId() == $productId) && ($item->getId() != $resultItem->getId())) {
                    if ($resultItem->compare($item)) {
                        // Product configuration is same as in other quote item
                        $resultItem->setQty($resultItem->getQty() + $item->getQty());
                        $this->removeItem($item->getId());
                        break;
                    }
                }
            }
        } else {
            $qty = $buyRequest->getQty();
            $resultItem->setQty($qty === null ? null : (float) $qty);
        }

        return $resultItem;
    }

    /**
     * Retrieve quote item by product id
     */
    public function getItemByProduct(Mage_Catalog_Model_Product $product): Mage_Sales_Model_Quote_Item|false
    {
        foreach ($this->getAllItems() as $item) {
            if ($item->representProduct($product)) {
                return $item;
            }
        }
        return false;
    }

    public function getItemsSummaryQty(): float
    {
        $qty = $this->getData('all_items_qty');
        if (is_null($qty)) {
            $qty = 0;
            foreach ($this->getAllItems() as $item) {
                if ($item->getParentItem()) {
                    continue;
                }

                if (($children = $item->getChildren()) && $item->isShipSeparately()) {
                    foreach ($children as $child) {
                        $qty += $child->getQty() * $item->getQty();
                    }
                } else {
                    $qty += $item->getQty();
                }
            }
            $this->setData('all_items_qty', $qty);
        }
        return (float) $qty;
    }

    public function getItemVirtualQty(): float
    {
        $qty = $this->getData('virtual_items_qty');
        if (is_null($qty)) {
            $qty = 0;
            foreach ($this->getAllItems() as $item) {
                if ($item->getParentItem()) {
                    continue;
                }

                if (($children = $item->getChildren()) && $item->isShipSeparately()) {
                    foreach ($children as $child) {
                        if ($child->getProduct()->getIsVirtual()) {
                            $qty += $child->getQty();
                        }
                    }
                } else {
                    if ($item->getProduct()->getIsVirtual()) {
                        $qty += $item->getQty();
                    }
                }
            }
            $this->setData('virtual_items_qty', $qty);
        }
        return (float) $qty;
    }

    /*********************** PAYMENTS ***************************/
    public function getPaymentsCollection(): Mage_Sales_Model_Resource_Quote_Payment_Collection
    {
        if (is_null($this->_payments)) {
            $this->_payments = Mage::getModel('sales/quote_payment')->getCollection()
                ->setQuoteFilter((int) $this->getId());

            if ($this->getId()) {
                foreach ($this->_payments as $payment) {
                    $payment->setQuote($this);
                }
            }
        }
        return $this->_payments;
    }

    public function getPayment(): ?Mage_Sales_Model_Quote_Payment
    {
        foreach ($this->getPaymentsCollection() as $payment) {
            if (!$payment->isDeleted()) {
                return $payment;
            }
        }
        $payment = Mage::getModel('sales/quote_payment');
        $this->addPayment($payment);
        return $payment;
    }

    public function getPaymentById(int $paymentId): Mage_Sales_Model_Quote_Payment|false
    {
        foreach ($this->getPaymentsCollection() as $payment) {
            if ($payment->getId() == $paymentId) {
                return $payment;
            }
        }
        return false;
    }

    /**
     * @throws Mage_Core_Exception
     */
    public function addPayment(Mage_Sales_Model_Quote_Payment $payment): static
    {
        $payment->setQuote($this);
        if (!$payment->getId()) {
            $this->getPaymentsCollection()->addItem($payment);
        }
        return $this;
    }

    public function setPayment(Mage_Sales_Model_Quote_Payment $payment): Mage_Sales_Model_Quote_Payment
    {
        if (!$this->getIsMultiPayment() && ($old = $this->getPayment())) {
            $payment->setId($old->getId());
        }
        $this->addPayment($payment);

        return $payment;
    }

    public function removePayment(): static
    {
        $this->getPayment()->isDeleted(true);
        return $this;
    }

    public function collectTotals(): static
    {
        // Load the items first: a load inside the address loop below can call collectTotals() and double the quote totals
        $this->getAllItems();

        /**
         * Protect double totals collection
         */
        if ($this->getTotalsCollectedFlag()) {
            return $this;
        }
        Mage::dispatchEvent($this->_eventPrefix . '_collect_totals_before', [$this->_eventObject => $this]);
        $this->removeDisabledItems();

        $this->setSubtotal(0);
        $this->setBaseSubtotal(0);

        $this->setSubtotalWithDiscount(0);
        $this->setBaseSubtotalWithDiscount(0);

        $this->setGrandTotal(0);
        $this->setBaseGrandTotal(0);

        foreach ($this->getAllAddresses() as $address) {
            $address->setSubtotal(0);
            $address->setBaseSubtotal(0);

            $address->setGrandTotal(0);
            $address->setBaseGrandTotal(0);

            $address->collectTotals();

            $this->setSubtotal((float) $this->getSubtotal() + $address->getSubtotal());
            $this->setBaseSubtotal((float) $this->getBaseSubtotal() + $address->getBaseSubtotal());

            $this->setSubtotalWithDiscount(
                (float) $this->getSubtotalWithDiscount() + $address->getSubtotalWithDiscount(),
            );
            $this->setBaseSubtotalWithDiscount(
                (float) $this->getBaseSubtotalWithDiscount() + $address->getBaseSubtotalWithDiscount(),
            );

            $this->setGrandTotal((float) $this->getGrandTotal() + $address->getGrandTotal());
            $this->setBaseGrandTotal((float) $this->getBaseGrandTotal() + $address->getBaseGrandTotal());
        }

        Mage::helper('sales')->checkQuoteAmount($this, $this->getGrandTotal());
        Mage::helper('sales')->checkQuoteAmount($this, $this->getBaseGrandTotal());

        $this->setItemsCount(0);
        $this->setItemsQty(0);
        $this->setVirtualItemsQty(0);

        foreach ($this->getAllVisibleItems() as $item) {
            if ($item->getParentItem()) {
                continue;
            }

            $children = $item->getChildren();
            if ($children && $item->isShipSeparately()) {
                foreach ($children as $child) {
                    if ($child->getProduct()->getIsVirtual()) {
                        $this->setVirtualItemsQty($this->getVirtualItemsQty() + $child->getQty() * $item->getQty());
                    }
                }
            }

            if ($item->getProduct()->getIsVirtual()) {
                $this->setVirtualItemsQty($this->getVirtualItemsQty() + $item->getQty());
            }
            $this->setItemsCount($this->getItemsCount() + 1);
            $this->setItemsQty((float) $this->getItemsQty() + $item->getQty());
        }

        $this->setData('trigger_recollect', 0);
        $this->_validateCouponCode();

        Mage::dispatchEvent($this->_eventPrefix . '_collect_totals_after', [$this->_eventObject => $this]);

        $this->setTotalsCollectedFlag();
        return $this;
    }

    /**
     * Remove each line with a disabled product before the calculation. A removal can make the quote virtual, which
     * moves the items to the other address, and it changes the shipping rates. Return true when a line is removed.
     */
    public function removeDisabledItems(): bool
    {
        if ($this->getIsSuperMode()) {
            return false;
        }

        $isDisabled = static fn(Mage_Sales_Model_Quote_Item $item): bool => !$item->getProduct()?->isVisibleInCatalog();
        $disabledLines = array_filter(
            $this->getAllItems(),
            static fn(Mage_Sales_Model_Quote_Item $item): bool => !$item->getParentItem() && array_any([$item, ...$item->getChildren()], $isDisabled),
        );
        if ($disabledLines === []) {
            return false;
        }
        foreach ($disabledLines as $line) {
            $this->deleteItem($line);
        }

        $this->resetCollectedTotals();
        // The save after this calculation deletes the items, so a later request does not know that the rates are old
        foreach ($this->getAllShippingAddresses() as $address) {
            $address->setCollectShippingRates();
        }
        return true;
    }

    /**
     * Make the next collectTotals() call calculate again, with the current items.
     */
    public function resetCollectedTotals(): static
    {
        foreach ($this->getAllAddresses() as $address) {
            $address->unsetData('cached_items_all');
        }
        return $this->setTotalsCollectedFlag(false);
    }

    /**
     * Get all quote totals (sorted by priority)
     * Method process quote states isVirtual
     *
     * @return array<string, Mage_Sales_Model_Quote_Address_Total>
     */
    public function getTotals(): array
    {
        /**
         * If quote is virtual we are using totals of billing address because
         * all items assigned to it
         */
        if ($this->isVirtual()) {
            return $this->getBillingAddress()->getTotals();
        }

        $shippingAddress = $this->getShippingAddress();
        $totals = $shippingAddress->getTotals();
        // Going through all quote addresses and merge their totals
        foreach ($this->getAddressesCollection() as $address) {
            if ($address->isDeleted() || $address === $shippingAddress) {
                continue;
            }
            foreach ($address->getTotals() as $code => $total) {
                if (isset($totals[$code])) {
                    $totals[$code]->merge($total);
                } else {
                    $totals[$code] = $total;
                }
            }
        }

        $sortedTotals = [];
        foreach ($this->getBillingAddress()->getTotalCollector()->getRetrievers() as $total) {
            /** @var Mage_Sales_Model_Quote_Address_Total_Abstract $total */
            if (isset($totals[$total->getCode()])) {
                $sortedTotals[$total->getCode()] = $totals[$total->getCode()];
            }
        }
        return $sortedTotals;
    }

    public function addMessage(?string $message, string $index = 'error'): static
    {
        $messages = $this->getData('messages');
        $messages ??= [];

        if (isset($messages[$index])) {
            return $this;
        }

        if (is_string($message)) {
            $message = Mage::getSingleton('core/message')->error($message);
        }

        $messages[$index] = $message;
        $this->setData('messages', $messages);
        return $this;
    }

    /**
     * Retrieve current quote messages
     *
     * @return Mage_Core_Model_Message_Abstract[]
     */
    public function getMessages(): ?array
    {
        $messages = $this->getData('messages');
        if (is_null($messages)) {
            $messages = [];
            $this->setData('messages', $messages);
        }
        return $messages;
    }

    /**
     * Retrieve current quote errors
     *
     * @return list<Mage_Core_Model_Message_Abstract>
     */
    public function getErrors(): array
    {
        $errors = [];
        foreach ($this->getMessages() as $message) {
            if ($message->getType() == Mage_Core_Model_Message::ERROR) {
                $errors[] = $message;
            }
        }
        return $errors;
    }

    /**
     * Sets flag, whether this quote has some error associated with it.
     */
    protected function _setHasError(bool $flag): static
    {
        return $this->setData('has_error', $flag);
    }

    /**
     * Sets flag, whether this quote has some error associated with it.
     * When TRUE - also adds 'unknown' error information to list of quote errors.
     * When FALSE - clears whole list of quote errors.
     * It's recommended to use addErrorInfo() instead - to be able to remove error statuses later.
     *
     * @see addErrorInfo()
     */
    public function setHasError(bool $flag): static
    {
        if ($flag) {
            $this->addErrorInfo();
        } else {
            $this->_clearErrorInfo();
        }
        return $this;
    }

    /**
     * Clears list of errors, associated with this quote.
     * Also automatically removes error-flag from oneself.
     */
    protected function _clearErrorInfo(): static
    {
        $this->_errorInfoGroups = [];
        $this->_setHasError(false);
        return $this;
    }

    /**
     * Adds error information to the quote.
     * Automatically sets error flag.
     *
     * @param ?string $type An internal error type ('error', 'qty', etc.), passed then to adding messages routine
     * @param string|null $origin Usually a name of module, that embeds error
     * @param int|null $code Error code, unique for origin, that sets it
     * @param string|null $message Error message
     * @param \Maho\DataObject|null $additionalData Any additional data, that caller would like to store
     */
    public function addErrorInfo(?string $type = 'error', ?string $origin = null, ?int $code = null, ?string $message = null, ?\Maho\DataObject $additionalData = null): static
    {
        $this->_errorInfoGroups[$type] ??= Mage::getModel('sales/status_list');

        $this->_errorInfoGroups[$type]->addItem($origin, $code, $message, $additionalData);

        if ($message !== null) {
            $this->addMessage($message, $type);
        }
        $this->_setHasError(true);

        return $this;
    }

    /**
     * Removes error infos, that have parameters equal to passed in $params.
     * $params can have the following keys (if not set - then any item is good for this key):
     *   'origin', 'code', 'message'
     *
     * @param string|null $type An internal error type ('error', 'qty', etc.), passed then to adding messages routine
     * @param array{origin?: string|null, code?: int|null, message?: string|null} $params
     */
    public function removeErrorInfosByParams(?string $type, array $params): static
    {
        if ($type && !isset($this->_errorInfoGroups[$type])) {
            return $this;
        }

        $errorLists = $type ? [$type => $this->_errorInfoGroups[$type]] : $this->_errorInfoGroups;

        foreach ($errorLists as $type => $errorList) {
            $removedItems = $errorList->removeItemsByParams($params);
            foreach ($removedItems as $item) {
                if ($item['message'] !== null) {
                    $this->removeMessageByText($type, $item['message']);
                }
            }
        }
        $errorsExist = array_any($this->_errorInfoGroups, static fn(Mage_Sales_Model_Status_List $errorList): bool => $errorList->getItems() !== []);
        if (!$errorsExist) {
            $this->_setHasError(false);
        }

        return $this;
    }

    public function removeMessageByText(string $type, string $text): static
    {
        $messages = $this->getData('messages');
        $messages ??= [];

        if (!isset($messages[$type])) {
            return $this;
        }

        $message = $messages[$type];
        if ($message instanceof Mage_Core_Model_Message_Abstract) {
            $message = $message->getText();
        } elseif (!is_string($message)) {
            return $this;
        }
        if ($message === $text) {
            unset($messages[$type]);
            $this->setData('messages', $messages);
        }
        return $this;
    }

    /**
     * The grand total that the page showed to the customer, or null when the flow shows none. Mage_Sales_Service_Order
     * refuses the order when the total is a different one. This value is not saved.
     */
    public function getShownTotal(): ?float
    {
        $value = $this->getData('shown_total');
        return $value === null ? null : (float) $value;
    }

    public function setShownTotal(?float $value): static
    {
        return $this->setData('shown_total', $value);
    }

    /**
     * Generate new increment order id and associate it with current quote
     */
    public function reserveOrderId(): static
    {
        if (!$this->getReservedOrderId()) {
            $this->setReservedOrderId($this->_getResource()->getReservedOrderId($this));
        } else {
            //checking if reserved order id was already used for some order
            //if yes reserving new one if not using old one
            if ($this->_getResource()->isOrderIncrementIdUsed($this->getReservedOrderId())) {
                $this->setReservedOrderId($this->_getResource()->getReservedOrderId($this));
            }
        }
        return $this;
    }

    public function validateMinimumAmount(): bool
    {
        $storeId = $this->getStoreId();
        $minOrderActive = Mage::getStoreConfigFlag('sales/minimum_order/active', $storeId);

        if (!$minOrderActive) {
            return true;
        }

        $addresses = $this->getAllAddresses();
        return array_all($addresses, fn(\Mage_Sales_Model_Quote_Address $address): bool => $address->validateMinimumAmount());
    }

    /**
     * Check quote for virtual product only
     */
    public function isVirtual(): bool
    {
        $isVirtual = true;
        $countItems = 0;
        foreach ($this->getItemsCollection() as $item) {
            /** @var Mage_Sales_Model_Quote_Item $item */
            if ($item->isDeleted() || $item->getParentItemId()) {
                continue;
            }
            $countItems++;
            if (!$item->getProduct()->getIsVirtual()) {
                $isVirtual = false;
                break;
            }
        }
        return $countItems === 0 ? false : $isVirtual;
    }

    /**
     * Check quote for virtual product only
     */
    public function getIsVirtual(): int
    {
        return (int) $this->isVirtual();
    }

    /**
     * Has a virtual products on quote
     */
    public function hasVirtualItems(): bool
    {
        $hasVirtual = false;
        foreach ($this->getItemsCollection() as $quoteItem) {
            if ($quoteItem->getParentItemId()) {
                continue;
            }
            if ($quoteItem->getProduct()->isVirtual()) {
                $hasVirtual = true;
            }
        }
        return $hasVirtual;
    }

    /**
     * Merge quotes
     */
    public function merge(self $quote): static
    {
        Mage::dispatchEvent(
            $this->_eventPrefix . '_merge_before',
            [
                $this->_eventObject => $this,
                'source' => $quote,
            ],
        );

        foreach ($quote->getAllVisibleItems() as $item) {
            $found = false;
            foreach ($this->getAllItems() as $quoteItem) {
                if ($quoteItem->compare($item)) {
                    $quoteItem->setQty($quoteItem->getQty() + $item->getQty());
                    $found = true;
                    break;
                }
            }

            if (!$found) {
                $newItem = clone $item;
                $this->addItem($newItem);
                if ($item->getHasChildren()) {
                    foreach ($item->getChildren() as $child) {
                        $newChild = clone $child;
                        $newChild->setParentItem($newItem);
                        $this->addItem($newChild);
                    }
                }
            }
        }

        /**
         * Init shipping and billing address if quote is new
         */
        if (!$this->getId()) {
            $this->getShippingAddress();
            $this->getBillingAddress();
        }

        if ($quote->getCouponCode()) {
            $this->setCouponCode($quote->getCouponCode());
        }

        // The merged items change the totals and can change the shipping rates, so collect them again
        $this->setTotalsCollectedFlag(false);
        $this->getShippingAddress()->setCollectShippingRates(true);

        Mage::dispatchEvent(
            $this->_eventPrefix . '_merge_after',
            [
                $this->_eventObject => $this,
                'source' => $quote,
            ],
        );

        return $this;
    }

    protected function _validateCouponCode(): static
    {
        $code = $this->getCouponCode();
        if (strlen($code)) {
            $addressHasCoupon = false;
            $addresses = $this->getAllAddresses();
            if (count($addresses) > 0) {
                foreach ($addresses as $address) {
                    if ($address->hasCouponCode()) {
                        $addressHasCoupon = true;
                    }
                }
                if (!$addressHasCoupon) {
                    $this->setCouponCode('');
                }
            }
        }
        return $this;
    }

    /**
     * Trigger collect totals after loading, if required
     */
    #[\Override]
    protected function _afterLoad(): static
    {
        // collect totals and save me, if required
        if ($this->getData('trigger_recollect') == 1) {
            $this->setTriggerRecollect(false)->getResource()->save($this);
            // Collect in the quote's own store scope: an admin- or cross-store
            // caller would otherwise persist totals priced in its own scope, and
            // the totals-collected flag set here makes later reads trust them
            $storeId = (int) $this->getStoreId();
            if ($storeId) {
                Mage::app()->withStore($storeId, fn(): static => $this->collectTotals()->save());
            } else {
                $this->collectTotals()->save();
            }
        }
        return parent::_afterLoad();
    }

    /**
     * Return quote checkout method code
     *
     * @param bool $originalMethod if true return defined method from beginning
     */
    public function getCheckoutMethod(bool $originalMethod = false): ?string
    {
        if ($originalMethod) {
            return $this->_getData('checkout_method');
        }
        return Mage::helper('checkout')->getCheckoutMethod($this);
    }

    /**
     * Check is allow Guest Checkout
     */
    public function isAllowedGuestCheckout(): bool
    {
        return Mage::helper('checkout')->isAllowedGuestCheckout($this, $this->getStoreId());
    }

    /**
     * Prevent quote from saving
     */
    public function preventSaving(): static
    {
        $this->_preventSaving = true;
        return $this;
    }

    /**
     * Save quote with prevention checking
     */
    #[\Override]
    public function save(): static
    {
        if ($this->_preventSaving) {
            return $this;
        }
        return parent::save();
    }

    public function getCouponCode(): string
    {
        return (string) $this->_getData('coupon_code');
    }

    public function setCouponCode(?string $couponCode): static
    {
        return $this->setData('coupon_code', $couponCode);
    }

    public function getCanApplyMsrp(): ?bool
    {
        $value = $this->getData('can_apply_msrp');
        return $value === null ? null : (bool) $value;
    }

    public function getAppliedRuleIds(): ?string
    {
        $value = $this->getData('applied_rule_ids');
        return $value === null ? null : (string) $value;
    }

    public function setAppliedRuleIds(?string $value): static
    {
        return $this->setData('applied_rule_ids', $value);
    }

    public function getBaseCurrencyCode(): ?string
    {
        $value = $this->getData('base_currency_code');
        return $value === null ? null : (string) $value;
    }

    public function setBaseCurrencyCode(?string $value): static
    {
        return $this->setData('base_currency_code', $value);
    }

    public function getBaseGrandTotal(): ?float
    {
        $value = $this->getData('base_grand_total');
        return $value === null ? null : (float) $value;
    }

    public function setBaseGrandTotal(?float $value): static
    {
        return $this->setData('base_grand_total', $value);
    }

    public function getBaseSubtotal(): ?float
    {
        $value = $this->getData('base_subtotal');
        return $value === null ? null : (float) $value;
    }

    public function setBaseSubtotal(?float $value): static
    {
        return $this->setData('base_subtotal', $value);
    }

    public function getBaseSubtotalWithDiscount(): ?float
    {
        $value = $this->getData('base_subtotal_with_discount');
        return $value === null ? null : (float) $value;
    }

    public function setBaseSubtotalWithDiscount(?float $value): static
    {
        return $this->setData('base_subtotal_with_discount', $value);
    }

    public function getBaseToGlobalRate(): ?float
    {
        $value = $this->getData('base_to_global_rate');
        return $value === null ? null : (float) $value;
    }

    public function setBaseToGlobalRate(?float $value): static
    {
        return $this->setData('base_to_global_rate', $value);
    }

    public function getBaseToQuoteRate(): ?float
    {
        $value = $this->getData('base_to_quote_rate');
        return $value === null ? null : (float) $value;
    }

    public function setBaseToQuoteRate(?float $value): static
    {
        return $this->setData('base_to_quote_rate', $value);
    }

    public function getChangedFlag(): ?bool
    {
        $value = $this->getData('changed_flag');
        return $value === null ? null : (bool) $value;
    }

    public function setCheckoutMethod(?string $value): static
    {
        return $this->setData('checkout_method', $value);
    }

    public function getConvertedAt(): ?string
    {
        $value = $this->getData('converted_at');
        return $value === null ? null : (string) $value;
    }

    public function setConvertedAt(?string $value): static
    {
        return $this->setData('converted_at', $value);
    }

    public function getCustomerDob(): ?string
    {
        $value = $this->getData('customer_dob');
        return $value === null ? null : (string) $value;
    }

    public function setCustomerDob(?string $value): static
    {
        return $this->setData('customer_dob', $value);
    }

    public function getCustomerEmail(): ?string
    {
        $value = $this->getData('customer_email');
        return $value === null ? null : (string) $value;
    }

    public function setCustomerEmail(?string $value): static
    {
        return $this->setData('customer_email', $value);
    }

    public function getCustomerFirstname(): ?string
    {
        $value = $this->getData('customer_firstname');
        return $value === null ? null : (string) $value;
    }

    public function setCustomerFirstname(?string $value): static
    {
        return $this->setData('customer_firstname', $value);
    }

    public function getCustomerGender(): ?int
    {
        $value = $this->getData('customer_gender');
        return $value === null ? null : (int) $value;
    }

    public function setCustomerGender(?int $value): static
    {
        return $this->setData('customer_gender', $value);
    }

    public function setCustomerGroupId(?int $value): static
    {
        return $this->setData('customer_group_id', $value);
    }

    public function getCustomerId(): ?int
    {
        $value = $this->getData('customer_id');
        return $value === null ? null : (int) $value;
    }

    public function setCustomerId(?int $value): static
    {
        return $this->setData('customer_id', $value);
    }

    public function getCustomerIsNew(): ?bool
    {
        $value = $this->getData('customer_is_new');
        return $value === null ? null : (bool) $value;
    }

    public function setCustomerIsNew(?bool $value = true): static
    {
        return $this->setData('customer_is_new', $value);
    }

    public function getCustomerIsGuest(): ?bool
    {
        $value = $this->getData('customer_is_guest');
        return $value === null ? null : (bool) $value;
    }

    public function setCustomerIsGuest(?bool $value = true): static
    {
        return $this->setData('customer_is_guest', $value);
    }

    public function getCustomerLastname(): ?string
    {
        $value = $this->getData('customer_lastname');
        return $value === null ? null : (string) $value;
    }

    public function setCustomerLastname(?string $value): static
    {
        return $this->setData('customer_lastname', $value);
    }

    public function getCustomerMiddlename(): ?string
    {
        $value = $this->getData('customer_middlename');
        return $value === null ? null : (string) $value;
    }

    public function setCustomerMiddlename(?string $value): static
    {
        return $this->setData('customer_middlename', $value);
    }

    public function getCustomerNote(): ?string
    {
        $value = $this->getData('customer_note');
        return $value === null ? null : (string) $value;
    }

    public function setCustomerNote(?string $value): static
    {
        return $this->setData('customer_note', $value);
    }

    public function getCustomerNoteNotify(): ?bool
    {
        $value = $this->getData('customer_note_notify');
        return $value === null ? null : (bool) $value;
    }

    public function setCustomerNoteNotify(?bool $value = true): static
    {
        return $this->setData('customer_note_notify', $value);
    }

    public function getCustomerPrefix(): ?string
    {
        $value = $this->getData('customer_prefix');
        return $value === null ? null : (string) $value;
    }

    public function setCustomerPrefix(?string $value): static
    {
        return $this->setData('customer_prefix', $value);
    }

    public function getCustomerSuffix(): ?string
    {
        $value = $this->getData('customer_suffix');
        return $value === null ? null : (string) $value;
    }

    public function setCustomerSuffix(?string $value): static
    {
        return $this->setData('customer_suffix', $value);
    }

    public function setCustomerTaxClassId(?int $value): static
    {
        return $this->setData('customer_tax_class_id', $value);
    }

    public function getCustomerTaxvat(): ?string
    {
        $value = $this->getData('customer_taxvat');
        return $value === null ? null : (string) $value;
    }

    public function setCustomerTaxvat(?string $value): static
    {
        return $this->setData('customer_taxvat', $value);
    }

    public function getExtShippingInfo(): ?string
    {
        $value = $this->getData('ext_shipping_info');
        return $value === null ? null : (string) $value;
    }

    public function setExtShippingInfo(?string $value): static
    {
        return $this->setData('ext_shipping_info', $value);
    }

    public function getForcedCurrency(): ?Mage_Directory_Model_Currency
    {
        return $this->getData('forced_currency');
    }

    public function setGiftMessage(?string $value): static
    {
        return $this->setData('gift_message', $value);
    }

    public function getGiftMessageId(): ?int
    {
        $value = $this->getData('gift_message_id');
        return $value === null ? null : (int) $value;
    }

    public function setGiftMessageId(?int $value): static
    {
        return $this->setData('gift_message_id', $value);
    }

    public function getGlobalCurrencyCode(): ?string
    {
        $value = $this->getData('global_currency_code');
        return $value === null ? null : (string) $value;
    }

    public function setGlobalCurrencyCode(?string $value): static
    {
        return $this->setData('global_currency_code', $value);
    }

    public function getGrandTotal(): ?float
    {
        $value = $this->getData('grand_total');
        return $value === null ? null : (float) $value;
    }

    public function setGrandTotal(?float $value): static
    {
        return $this->setData('grand_total', $value);
    }

    public function getHasError(): ?bool
    {
        $value = $this->getData('has_error');
        return $value === null ? null : (bool) $value;
    }

    public function getIgnoreOldQty(): ?bool
    {
        $value = $this->getData('ignore_old_qty');
        return $value === null ? null : (bool) $value;
    }

    public function setIgnoreOldQty(?bool $value = true): static
    {
        return $this->setData('ignore_old_qty', $value);
    }

    public function getInventoryProcessed(): ?bool
    {
        $value = $this->getData('inventory_processed');
        return $value === null ? null : (bool) $value;
    }

    public function setInventoryProcessed(?bool $value = true): static
    {
        return $this->setData('inventory_processed', $value);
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

    public function getIsChanged(): ?bool
    {
        $value = $this->getData('is_changed');
        return $value === null ? null : (bool) $value;
    }

    public function setIsChanged(?bool $value = true): static
    {
        return $this->setData('is_changed', $value);
    }

    public function setIsCheckoutCart(?bool $value = true): static
    {
        return $this->setData('is_checkout_cart', $value);
    }

    public function getIsCheckoutCart(): ?bool
    {
        $value = $this->getData('is_checkout_cart');
        return $value === null ? null : (bool) $value;
    }

    public function getIsMultiPayment(): ?bool
    {
        $value = $this->getData('is_multi_payment');
        return $value === null ? null : (bool) $value;
    }

    public function getIsSuperMode(): ?bool
    {
        return $this->isSuperMode;
    }

    public function setIsSuperMode(?bool $value = true): static
    {
        $this->isSuperMode = $value;
        return $this;
    }

    public function setIsVirtual(?bool $value = true): static
    {
        return $this->setData('is_virtual', $value);
    }

    public function getItemsCount(): ?int
    {
        $value = $this->getData('items_count');
        return $value === null ? null : (int) $value;
    }

    public function setItemsCount(?int $value): static
    {
        return $this->setData('items_count', $value);
    }

    public function getItemsQty(): ?float
    {
        $value = $this->getData('items_qty');
        return $value === null ? null : (float) $value;
    }

    public function setItemsQty(?float $value): static
    {
        return $this->setData('items_qty', $value);
    }

    public function getMethod(): ?string
    {
        $value = $this->getData('method');
        return $value === null ? null : (string) $value;
    }

    public function setOrderId(?int $value): static
    {
        return $this->setData('order_id', $value);
    }

    public function getOrigOrderId(): ?int
    {
        $value = $this->getData('orig_order_id');
        return $value === null ? null : (int) $value;
    }

    public function setOrigOrderId(?int $value): static
    {
        return $this->setData('orig_order_id', $value);
    }

    public function getPasswordHash(): ?string
    {
        $value = $this->getData('password_hash');
        return $value === null ? null : (string) $value;
    }

    public function setPasswordHash(?string $value): static
    {
        return $this->setData('password_hash', $value);
    }

    public function getQuoteCurrencyCode(): ?string
    {
        $value = $this->getData('quote_currency_code');
        return $value === null ? null : (string) $value;
    }

    public function setQuoteCurrencyCode(?string $value): static
    {
        return $this->setData('quote_currency_code', $value);
    }

    /**
     * The user agent of the client that places the order. The quote does not save it: the order service copies it
     * to the log of the accepted agreements.
     */
    public function getRemoteUserAgent(): ?string
    {
        $value = $this->getData('remote_user_agent');
        return $value === null ? null : (string) $value;
    }

    public function setRemoteUserAgent(?string $value): static
    {
        return $this->setData('remote_user_agent', $value);
    }

    public function getRemoteIp(): ?string
    {
        $value = $this->getData('remote_ip');
        return $value === null ? null : (string) $value;
    }

    public function setRemoteIp(?string $value): static
    {
        return $this->setData('remote_ip', $value);
    }

    public function getReservedOrderId(): ?string
    {
        $value = $this->getData('reserved_order_id');
        return $value === null ? null : (string) $value;
    }

    public function setReservedOrderId(?string $value): static
    {
        return $this->setData('reserved_order_id', $value);
    }

    /**
     * @param array<int, int>|null $value the IDs of the store views that share the quote
     */
    public function setSharedStoreIds(?array $value): static
    {
        return $this->setData('shared_store_ids', $value);
    }

    public function getStoreCurrencyCode(): ?string
    {
        $value = $this->getData('store_currency_code');
        return $value === null ? null : (string) $value;
    }

    public function setStoreCurrencyCode(?string $value): static
    {
        return $this->setData('store_currency_code', $value);
    }

    public function setStoreId(?int $value): static
    {
        return $this->setData('store_id', $value);
    }

    public function getStoreToBaseRate(): ?float
    {
        $value = $this->getData('store_to_base_rate');
        return $value === null ? null : (float) $value;
    }

    public function setStoreToBaseRate(?float $value): static
    {
        return $this->setData('store_to_base_rate', $value);
    }

    public function getStoreToQuoteRate(): ?float
    {
        $value = $this->getData('store_to_quote_rate');
        return $value === null ? null : (float) $value;
    }

    public function setStoreToQuoteRate(?float $value): static
    {
        return $this->setData('store_to_quote_rate', $value);
    }

    public function getSubtotal(): ?float
    {
        $value = $this->getData('subtotal');
        return $value === null ? null : (float) $value;
    }

    public function setSubtotal(?float $value): static
    {
        return $this->setData('subtotal', $value);
    }

    public function getSubtotalWithDiscount(): ?float
    {
        $value = $this->getData('subtotal_with_discount');
        return $value === null ? null : (float) $value;
    }

    public function setSubtotalWithDiscount(?float $value): static
    {
        return $this->setData('subtotal_with_discount', $value);
    }

    /**
     * @return array<int|string, list<CalculationStep>>|null The tax steps of each quote item, by quote item ID, '' for an item that is not saved yet
     */
    public function getTaxesForItems(): ?array
    {
        return $this->getData('taxes_for_items');
    }

    /**
     * @param array<int|string, list<CalculationStep>>|null $value the tax steps of each quote item, by quote item ID, '' for an item that is not saved yet
     */
    public function setTaxesForItems(?array $value): static
    {
        return $this->setData('taxes_for_items', $value);
    }

    public function getTotalsCollectedFlag(): ?bool
    {
        $value = $this->getData('totals_collected_flag');
        return $value === null ? null : (bool) $value;
    }

    public function setTotalsCollectedFlag(?bool $value = true): static
    {
        return $this->setData('totals_collected_flag', $value);
    }

    public function getTriggerRecollect(): ?bool
    {
        $value = $this->getData('trigger_recollect');
        return $value === null ? null : (bool) $value;
    }

    public function setTriggerRecollect(?bool $value = true): static
    {
        return $this->setData('trigger_recollect', $value);
    }

    public function getUpdatedAt(): ?string
    {
        $value = $this->getData('updated_at');
        return $value === null ? null : (string) $value;
    }

    public function getVirtualItemsQty(): ?float
    {
        $value = $this->getData('virtual_items_qty');
        return $value === null ? null : (float) $value;
    }

    public function setVirtualItemsQty(?float $value): static
    {
        return $this->setData('virtual_items_qty', $value);
    }

    public function getWebsite(): ?Mage_Core_Model_Website
    {
        return $this->getData('website');
    }

    public function setWebsite(?Mage_Core_Model_Website $value): static
    {
        return $this->setData('website', $value);
    }

    public function setXForwardedFor(?string $value): static
    {
        return $this->setData('x_forwarded_for', $value);
    }
}
