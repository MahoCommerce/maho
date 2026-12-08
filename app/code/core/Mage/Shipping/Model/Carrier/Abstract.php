<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Shipping
 */

declare(strict_types=1);

/**
 * Class Mage_Shipping_Model_Carrier_Abstract
 *
 * @package    Mage_Shipping
 *
 * @method array<int|string, string> getAllowedMethods()
 */
abstract class Mage_Shipping_Model_Carrier_Abstract extends \Maho\DataObject
{
    /**
     * Carrier's code
     */
    protected ?string $_code = null;

    /**
     * The rates that a carrier reads from the response of its service. Each rate has the code of the method and its
     * title and price.
     *
     * @var list<array{service: string, data: array{term: string|false, price_total: float|string}}>|null
     */
    protected ?array $_rates = null;

    /**
     * Number of boxes in package
     */
    protected int $_numBoxes = 1;

    /**
     * Free Method config path
     */
    protected string $_freeMethod = 'free_method';

    /**
     * Whether this carrier has fixed rates calculation
     */
    protected bool $_isFixed = false;

    /**
     * Container types that could be customized
     *
     * @var list<string>
     */
    protected array $_customizableContainerTypes = [];

    public const string USA_COUNTRY_ID = 'US';
    public const string CANADA_COUNTRY_ID = 'CA';
    public const string MEXICO_COUNTRY_ID = 'MX';

    public const string HANDLING_TYPE_PERCENT = 'P';
    public const string HANDLING_TYPE_FIXED = 'F';

    public const string HANDLING_ACTION_PERPACKAGE = 'P';
    public const string HANDLING_ACTION_PERORDER = 'O';

    /**
     * Fields that should be replaced in debug with '***'
     *
     * @var list<string>
     */
    protected array $_debugReplacePrivateDataKeys = [];

    /**
     * Raw rate request data
     */
    protected ?\Maho\DataObject $_rawRequest = null;

    /**
     * Rate result data
     */
    protected Mage_Shipping_Model_Rate_Result|Mage_Shipping_Model_Tracking_Result|null $_result = null;

    /**
     * Retrieve information from carrier configuration
     */
    public function getConfigData(string $field): ?string
    {
        if (empty($this->_code)) {
            return null;
        }
        $path = 'carriers/' . $this->_code . '/' . $field;
        return Mage::getStoreConfig($path, $this->getStore());
    }

    /**
     * Retrieve config flag for store by field
     */
    public function getConfigFlag(string $field): bool
    {
        if (empty($this->_code)) {
            return false;
        }
        $path = 'carriers/' . $this->_code . '/' . $field;
        return Mage::getStoreConfigFlag($path, $this->getStore());
    }

    /**
     * Collect and get rates
     */
    abstract public function collectRates(Mage_Shipping_Model_Rate_Request $request): Mage_Shipping_Model_Rate_Result|Mage_Shipping_Model_Rate_Result_Error|false|null;

    /**
     * Do request to shipment
     * Implementation must be in overridden method
     */
    public function requestToShipment(Mage_Shipping_Model_Shipment_Request $request): \Maho\DataObject
    {
        return new \Maho\DataObject();
    }

    /**
     * Do return of shipment
     * Implementation must be in overridden method
     */
    public function returnOfShipment(Mage_Shipping_Model_Shipment_Request $request): \Maho\DataObject
    {
        return new \Maho\DataObject();
    }

    /**
     * Return container types of carrier
     *
     * @return array<int|string, string> the labels of the container types, by container code
     */
    public function getContainerTypes(?\Maho\DataObject $params = null): array
    {
        return [];
    }

    /**
     * Return the label of each container type that the carrier allows for the method and the countries in $params
     *
     * @return array<int|string, string>
     */
    protected function _getAllowedContainers(?\Maho\DataObject $params = null): array
    {
        $containersAll = $this->getContainerTypesAll();
        if (empty($containersAll)) {
            return [];
        }
        if (empty($params)) {
            return $containersAll;
        }
        $containersFilter   = $this->getContainerTypesFilter();
        $containersFiltered = [];
        $method             = $params->getMethod();
        $countryShipper     = $params->getCountryShipper();
        $countryRecipient   = $params->getCountryRecipient();

        if (empty($containersFilter)) {
            return $containersAll;
        }
        if (!$method || !$countryShipper || !$countryRecipient) {
            return $containersAll;
        }

        if ($countryShipper == self::USA_COUNTRY_ID && $countryRecipient == self::USA_COUNTRY_ID) {
            $direction = 'within_us';
        } elseif ($countryShipper == self::USA_COUNTRY_ID && $countryRecipient != self::USA_COUNTRY_ID) {
            $direction = 'from_us';
        } else {
            return $containersAll;
        }

        foreach ($containersFilter as $dataItem) {
            $containers = $dataItem['containers'];
            $filters = $dataItem['filters'];
            if (!empty($filters[$direction]['method'])
                && in_array($method, $filters[$direction]['method'])
            ) {
                foreach ($containers as $container) {
                    if (!empty($containersAll[$container])) {
                        $containersFiltered[$container] = $containersAll[$container];
                    }
                }
            }
        }

        return empty($containersFiltered) ? $containersAll : $containersFiltered;
    }

    /**
     * Get Container Types, that could be customized
     *
     * @return array<int|string, string> the codes of the container types that the form shows with dimensions
     */
    public function getCustomizableContainerTypes(): array
    {
        return $this->_customizableContainerTypes;
    }

    /**
     * Return delivery confirmation types of carrier
     *
     * @return array<int|string, string> the labels of the delivery confirmation types, by type code
     */
    public function getDeliveryConfirmationTypes(?\Maho\DataObject $params = null): array
    {
        return [];
    }

    /**
     * @return $this|false|Mage_Shipping_Model_Rate_Result_Error
     */
    public function checkAvailableShipCountries(Mage_Shipping_Model_Rate_Request $request): Mage_Shipping_Model_Rate_Result_Error|false|static
    {
        $speCountriesAllow = $this->getConfigData('sallowspecific');
        /*
        * for specific countries, the flag will be 1
        */
        if ($speCountriesAllow && $speCountriesAllow == 1) {
            $showMethod = $this->getConfigData('showmethod');
            $availableCountries = [];
            if ($this->getConfigData('specificcountry')) {
                $availableCountries = explode(',', $this->getConfigData('specificcountry'));
            }
            if ($availableCountries && in_array($request->getDestCountryId(), $availableCountries)) {
                return $this;
            }
            if ($showMethod) {
                $error = Mage::getModel('shipping/rate_result_error');
                $error->setCarrier($this->_code);
                $error->setCarrierTitle($this->getConfigData('title'));
                $errorMsg = $this->getConfigData('specificerrmsg');
                $error->setErrorMessage($errorMsg ?: Mage::helper('shipping')->__('The shipping module is not available for selected delivery country.'));
                return $error;
            }
            /*
             * The admin set not to show the shipping module if the devliery country is not within specific countries
             */
            return false;
        }
        return $this;
    }

    /**
     * Processing additional validation to check is carrier applicable.
     *
     * @return $this|Mage_Shipping_Model_Rate_Result_Error|false
     */
    public function proccessAdditionalValidation(Mage_Shipping_Model_Rate_Request $request): false|Mage_Shipping_Model_Rate_Result_Error|static
    {
        return $this;
    }

    /**
     * Determine whether current carrier enabled for activity
     */
    public function isActive(): bool
    {
        $active = $this->getConfigData('active');
        return $active == 1 || $active == 'true';
    }

    /**
     * Whether this carrier has fixed rates calculation
     */
    public function isFixed(): bool
    {
        return $this->_isFixed;
    }

    /**
     * Check if carrier has shipping tracking option available
     */
    public function isTrackingAvailable(): bool
    {
        return false;
    }

    /**
     * Return the public tracking page for $number. Return null when the carrier has none.
     *
     * Build the URL from configuration only. Do not call the carrier API.
     * A carrier with a tracking page overrides this method.
     */
    public function getTrackingUrl(string $number): ?string
    {
        return null;
    }

    /**
     * Check if carrier has shipping label option available
     */
    public function isShippingLabelsAvailable(): bool
    {
        return false;
    }

    /**
     *  Retrieve sort order of current carrier
     */
    public function getSortOrder(): ?int
    {
        $value = $this->getConfigData('sort_order');
        return is_numeric($value) ? (int) $value : null;
    }

    protected function _updateFreeMethodQuote(Mage_Shipping_Model_Rate_Request $request): void
    {
        if ($request->getFreeMethodWeight() == $request->getPackageWeight() || !$request->hasFreeMethodWeight()) {
            return;
        }

        $freeMethod = $this->getConfigData($this->_freeMethod);
        if (!$freeMethod) {
            return;
        }
        $freeRate = null;

        if ($this->_result instanceof Mage_Shipping_Model_Rate_Result) {
            foreach ($this->_result->getAllRates() as $item) {
                if ($item instanceof Mage_Shipping_Model_Rate_Result_Method && $item->getMethod() == $freeMethod) {
                    $freeRate = $item;
                    break;
                }
            }
        }

        if ($freeRate === null) {
            return;
        }
        $originalResult = $this->_result;
        $price = null;
        if ($request->getFreeMethodWeight() > 0) {
            $this->_setFreeMethodRequest($freeMethod);

            try {
                $result = $this->_getQuotes();
            } finally {
                // A carrier may replace _result while quoting the reduced weight.
                $this->_result = $originalResult;
            }
            if ($result instanceof Mage_Shipping_Model_Rate_Result) {
                foreach ($result->getAllRates() as $rate) {
                    if ($rate instanceof Mage_Shipping_Model_Rate_Result_Method
                        && $rate->getMethod() == $freeMethod
                    ) {
                        $price = $rate->getPrice();
                    }
                }
            }
        } else {
            /**
             * if we can apply free shipping for all order we should force price
             * to $0.00 for shipping with out sending second request to carrier
             */
            $price = 0;
        }

        /**
         * if we did not get our free shipping method in response we must use its old price
         */
        if (!is_null($price)) {
            $freeRate->setPrice($price);
        }
    }

    /**
     * Change the raw request so that the next _getQuotes() call quotes $freeMethod for the free method weight.
     * A carrier that quotes a reduced weight for its free method overrides this method and _getQuotes().
     */
    protected function _setFreeMethodRequest(string $freeMethod): void {}

    /**
     * Request the rates from the carrier. The default returns null, so _updateFreeMethodQuote() keeps the old price.
     */
    protected function _getQuotes(): ?Mage_Shipping_Model_Rate_Result
    {
        return null;
    }

    /**
     * Calculate price considering free shipping and handling fee
     */
    public function getMethodPrice(float $cost, string $method = ''): float
    {
        return $method == $this->getConfigData($this->_freeMethod)
            && $this->getConfigFlag('free_shipping_enable')
            && $this->getConfigData('free_shipping_subtotal') <= $this->_rawRequest->getBaseSubtotalInclTax()
            ? 0.0
            : $this->getFinalPriceWithHandlingFee($cost);
    }

    /**
     * Get the handling fee for the shipping + cost
     *
     * @return float final price for shipping method
     */
    public function getFinalPriceWithHandlingFee(float $cost): float
    {
        $handlingFee = (float) $this->getConfigData('handling_fee');
        $handlingType = $this->getConfigData('handling_type');
        if (!$handlingType) {
            $handlingType = self::HANDLING_TYPE_FIXED;
        }
        $handlingAction = $this->getConfigData('handling_action');
        if (!$handlingAction) {
            $handlingAction = self::HANDLING_ACTION_PERORDER;
        }

        return $handlingAction == self::HANDLING_ACTION_PERPACKAGE
            ? $this->_getPerpackagePrice($cost, $handlingType, $handlingFee)
            : $this->_getPerorderPrice($cost, $handlingType, $handlingFee);
    }

    /**
     * Get final price for shipping method with handling fee per package
     */
    protected function _getPerpackagePrice(float $cost, string $handlingType, float $handlingFee): float
    {
        if ($handlingType == self::HANDLING_TYPE_PERCENT) {
            return ($cost + ($cost * $handlingFee / 100)) * $this->_numBoxes;
        }

        return ($cost + $handlingFee) * $this->_numBoxes;
    }

    /**
     * Get final price for shipping method with handling fee per order
     */
    protected function _getPerorderPrice(float $cost, string $handlingType, float $handlingFee): float
    {
        if ($handlingType == self::HANDLING_TYPE_PERCENT) {
            return ($cost * $this->_numBoxes) + ($cost * $this->_numBoxes * $handlingFee / 100);
        }

        return ($cost * $this->_numBoxes) + $handlingFee;
    }

    /**
     *  Return weight in pounds
     *
     *  @param float|null $weight Weight in someone measure
     *  @return float Weight in pounds
     */
    public function convertWeightToLbs(?float $weight): ?float
    {
        return $weight;
    }

    /**
     * Set the number of boxes for the weight, and return the weight of one box in pounds.
     */
    public function getTotalNumOfBoxes(?float $weight): float
    {
        /*
        reset num box first before retrieve again
        */
        $this->_numBoxes = 1;
        $weight = (float) $this->convertWeightToLbs($weight);
        $maxPackageWeight = (float) $this->getConfigData('max_package_weight');
        if ($maxPackageWeight > 0.0 && $weight > $maxPackageWeight) {
            $boxes = $weight / $maxPackageWeight;
            $this->_numBoxes = (int) ceil($boxes - 2 * PHP_FLOAT_EPSILON * $boxes);
            $weight = min($weight / $this->_numBoxes, $maxPackageWeight);
        }
        return $weight;
    }

    /**
     * Return the quantity increment that the item ships in, or null when the item does not ship in whole increments.
     */
    public function getShippingQtyIncrement(Mage_Sales_Model_Quote_Item_Abstract $item): ?float
    {
        $qtyIncrement = (float) $item->getProduct()->getStockItem()->getQtyIncrements();
        if ($qtyIncrement <= 0.0) {
            return null;
        }
        $incrementCount = $item->getTotalQty() / $qtyIncrement;
        // Bundle selections can be ordered outside the product's quantity increments.
        if ($item->getParentItem()
            && abs($incrementCount - round($incrementCount)) > 2 * PHP_FLOAT_EPSILON * abs($incrementCount)
        ) {
            return null;
        }
        return $qtyIncrement;
    }

    /**
     * Put the item weights into packages, so that each package is as heavy as possible.
     *
     * @param list<float|int|null> $items The weight of each item, in ascending order
     * @return list<float> The weight of each package, in packing order
     */
    public static function packItemWeights(array $items, float $maxWeight): array
    {
        $pieces = [];
        $sumWeight = 0;
        $roundingTolerance = 2 * PHP_FLOAT_EPSILON * abs($maxWeight);

        $reverseOrderItems = $items;
        arsort($reverseOrderItems);

        foreach ($reverseOrderItems as $key => $weight) {
            if (!isset($items[$key])) {
                continue;
            }
            unset($items[$key]);
            $sumWeight = $weight;
            $weightCorrection = 0.0;
            foreach ($items as $keyItem => $weightItem) {
                $weightToAdd = $weightItem - $weightCorrection;
                $weightWithItem = $sumWeight + $weightToAdd;
                if ($weightWithItem < $maxWeight - $roundingTolerance) {
                    unset($items[$keyItem]);
                    // Keep the float error of the last sum, and subtract it from the next item.
                    $weightCorrection = ($weightWithItem - $sumWeight) - $weightToAdd;
                    $sumWeight = $weightWithItem;
                } elseif ($weightWithItem > $maxWeight + $roundingTolerance) {
                    $pieces[] = (float) $sumWeight;
                    break;
                } else {
                    unset($items[$keyItem]);
                    $pieces[] = $maxWeight;
                    $sumWeight = 0;
                    break;
                }
            }
        }
        if ($sumWeight > 0) {
            $pieces[] = (float) $sumWeight;
        }

        return $pieces;
    }

    /**
     * Is state province required
     */
    public function isStateProvinceRequired(): bool
    {
        return false;
    }

    /**
     * Check if city option required
     */
    public function isCityRequired(): bool
    {
        return false;
    }

    /**
     * Determine whether zip-code is required for the country of destination
     */
    public function isZipCodeRequired(?string $countryId = null): bool
    {
        return false;
    }

    /**
     * Log debug data to file
     *
     * @param array<mixed>|string $debugData
     */
    protected function _debug(array|string $debugData): void
    {
        if ($this->getDebugFlag()) {
            Mage::getModel('core/log_adapter', 'shipping_' . $this->getCarrierCode() . '.log')
               ->setFilterDataKeys($this->_debugReplacePrivateDataKeys)
               ->log($debugData);
        }
    }

    /**
     * Define if debugging is enabled
     */
    public function getDebugFlag(): bool
    {
        return $this->getConfigFlag('debug');
    }

    /**
     * Used to call debug method from not Payment Method context
     * @param array<mixed>|string $debugData
     */
    public function debugData(array|string $debugData): void
    {
        $this->_debug($debugData);
    }

    /**
     * Getter for carrier code
     *
     * @return string
     */
    public function getCarrierCode(): ?string
    {
        return $this->_code;
    }

    /**
     * Return content types of package
     *
     * @return array<string, string> the labels of the content types, by content type code
     */
    public function getContentTypes(\Maho\DataObject $params): array
    {
        return [];
    }

    /**
     * Return the codes of one type, such as 'method', with the value of each code.
     *
     * Most values are labels. Some types hold a code of the carrier API or a nested array.
     * An unknown type returns an empty array.
     *
     * @return array<int|string, mixed>
     */
    public function getCodes(string $type): array
    {
        return [];
    }

    /**
     * Return the value of one code of a type, or null when the type has no string value for the code.
     */
    public function getCodeValue(string $type, string $code): ?string
    {
        $value = $this->getCodes($type)[$code] ?? null;
        return is_string($value) ? $value : null;
    }

    public function setActiveFlag(string $value): static
    {
        return $this->setData('active_flag', $value);
    }

    /**
     * @return array<int|string, string>|null
     */
    public function getContainerTypesAll(): ?array
    {
        return $this->getData('container_types_all');
    }

    /**
     * @return array<int|string, array{containers: list<string>, filters: array<string, array{method: list<string>}>}>|null
     */
    public function getContainerTypesFilter(): ?array
    {
        return $this->getData('container_types_filter');
    }

    public function getStore(): Mage_Core_Model_Store|int|string|null
    {
        return $this->getData('store');
    }

    public function setStore(Mage_Core_Model_Store|int|string|null $value): static
    {
        return $this->setData('store', $value);
    }
}
