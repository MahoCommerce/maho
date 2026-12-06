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
 * @method array getAllowedMethods()
 */
abstract class Mage_Shipping_Model_Carrier_Abstract extends \Maho\DataObject
{
    /**
     * Carrier's code
     *
     * @var string
     */
    protected $_code;

    /**
     * Rates result
     *
     * @var array|null
     */
    protected $_rates;

    /**
     * Number of boxes in package
     *
     * @var int
     */
    protected $_numBoxes = 1;

    /**
     * Free Method config path
     *
     * @var string
     */
    protected $_freeMethod = 'free_method';

    /**
     * Whether this carrier has fixed rates calculation
     *
     * @var bool
     */
    protected $_isFixed = false;

    /**
     * Container types that could be customized
     *
     * @var array
     */
    protected $_customizableContainerTypes = [];

    public const USA_COUNTRY_ID = 'US';
    public const CANADA_COUNTRY_ID = 'CA';
    public const MEXICO_COUNTRY_ID = 'MX';

    public const HANDLING_TYPE_PERCENT = 'P';
    public const HANDLING_TYPE_FIXED = 'F';

    public const HANDLING_ACTION_PERPACKAGE = 'P';
    public const HANDLING_ACTION_PERORDER = 'O';

    /**
     * Fields that should be replaced in debug with '***'
     *
     * @var array
     */
    protected $_debugReplacePrivateDataKeys = [];

    /**
     * Raw rate request data
     *
     * @var \Maho\DataObject|null
     */
    protected $_rawRequest;

    /**
     * Rate result data
     *
     * @var Mage_Shipping_Model_Rate_Result|Mage_Shipping_Model_Tracking_Result|null
     */
    protected $_result;

    /**
     * Retrieve information from carrier configuration
     *
     * @param   string $field
     * @return  string|false
     */
    public function getConfigData($field)
    {
        if (empty($this->_code)) {
            return false;
        }
        $path = 'carriers/' . $this->_code . '/' . $field;
        return Mage::getStoreConfig($path, $this->getStore());
    }

    /**
     * Retrieve config flag for store by field
     *
     * @param string $field
     * @return bool
     */
    public function getConfigFlag($field)
    {
        if (empty($this->_code)) {
            return false;
        }
        $path = 'carriers/' . $this->_code . '/' . $field;
        return Mage::getStoreConfigFlag($path, $this->getStore());
    }

    /**
     * Collect and get rates
     *
     * @abstract
     * @return Mage_Shipping_Model_Rate_Result|bool|null
     */
    abstract public function collectRates(Mage_Shipping_Model_Rate_Request $request);

    /**
     * Do request to shipment
     * Implementation must be in overridden method
     *
     * @return \Maho\DataObject
     */
    public function requestToShipment(Mage_Shipping_Model_Shipment_Request $request)
    {
        return new \Maho\DataObject();
    }

    /**
     * Do return of shipment
     * Implementation must be in overridden method
     *
     * @param mixed $request
     * @return \Maho\DataObject
     */
    public function returnOfShipment($request)
    {
        return new \Maho\DataObject();
    }

    /**
     * Return container types of carrier
     *
     * @return array
     */
    public function getContainerTypes(?\Maho\DataObject $params = null)
    {
        return [];
    }

    /**
     * Get allowed containers of carrier
     *
     * @return array|bool
     */
    protected function _getAllowedContainers(?\Maho\DataObject $params = null)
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
     * @return array
     */
    public function getCustomizableContainerTypes()
    {
        return $this->_customizableContainerTypes;
    }

    /**
     * Return delivery confirmation types of carrier
     *
     * @return array
     */
    public function getDeliveryConfirmationTypes(?\Maho\DataObject $params = null)
    {
        return [];
    }

    /**
     * @return $this|false|Mage_Shipping_Model_Rate_Result_Error
     */
    public function checkAvailableShipCountries(Mage_Shipping_Model_Rate_Request $request)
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
     * @return $this
     */
    public function proccessAdditionalValidation(Mage_Shipping_Model_Rate_Request $request)
    {
        return $this;
    }

    /**
     * Determine whether current carrier enabled for activity
     *
     * @return bool
     */
    public function isActive()
    {
        $active = $this->getConfigData('active');
        return $active == 1 || $active == 'true';
    }

    /**
     * Whether this carrier has fixed rates calculation
     *
     * @return bool
     */
    public function isFixed()
    {
        return $this->_isFixed;
    }

    /**
     * Check if carrier has shipping tracking option available
     *
     * @return bool
     */
    public function isTrackingAvailable()
    {
        return false;
    }

    /**
     * Check if carrier has shipping label option available
     *
     * @return bool
     */
    public function isShippingLabelsAvailable()
    {
        return false;
    }

    /**
     *  Retrieve sort order of current carrier
     *
     * @return mixed
     */
    public function getSortOrder()
    {
        return $this->getConfigData('sort_order');
    }

    /**
     * @param Mage_Shipping_Model_Rate_Request $request
     */
    protected function _updateFreeMethodQuote($request)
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
     * Calculate price considering free shipping and handling fee
     *
     * @param float $cost
     * @param string $method
     * @return float|string
     */
    public function getMethodPrice($cost, $method = '')
    {
        return $method == $this->getConfigData($this->_freeMethod)
            && $this->getConfigFlag('free_shipping_enable')
            && $this->getConfigData('free_shipping_subtotal') <= $this->_rawRequest->getBaseSubtotalInclTax()
            ? '0.00'
            : $this->getFinalPriceWithHandlingFee($cost);
    }

    /**
     * Get the handling fee for the shipping + cost
     *
     * @param float $cost
     * @return float final price for shipping method
     */
    public function getFinalPriceWithHandlingFee($cost)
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
     *
     * @param float $cost
     * @param string $handlingType
     * @param float $handlingFee
     * @return float
     */
    protected function _getPerpackagePrice($cost, $handlingType, $handlingFee)
    {
        if ($handlingType == self::HANDLING_TYPE_PERCENT) {
            return ($cost + ($cost * $handlingFee / 100)) * $this->_numBoxes;
        }

        return ($cost + $handlingFee) * $this->_numBoxes;
    }

    /**
     * Get final price for shipping method with handling fee per order
     *
     * @param float $cost
     * @param string $handlingType
     * @param float $handlingFee
     * @return float
     */
    protected function _getPerorderPrice($cost, $handlingType, $handlingFee)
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
    public function convertWeightToLbs($weight)
    {
        return $weight;
    }

    /**
     * set the number of boxes for shipping
     *
     * @param float|null $weight
     * @return float
     */
    public function getTotalNumOfBoxes($weight)
    {
        /*
        reset num box first before retrieve again
        */
        $this->_numBoxes = 1;
        $weight = $this->convertWeightToLbs($weight);
        $maxPackageWeight = (float) $this->getConfigData('max_package_weight');
<<<<<<< HEAD
        if ($weight > $maxPackageWeight && $maxPackageWeight != 0) {
            $this->_numBoxes = ceil($weight / $maxPackageWeight);
            $weight = $weight / $this->_numBoxes;
=======
        if ($maxPackageWeight > 0.0 && $weight > $maxPackageWeight) {
            $boxes = $weight / $maxPackageWeight;
            $this->_numBoxes = (int) ceil($boxes - 2 * PHP_FLOAT_EPSILON * $boxes);
            $weight = min($weight / $this->_numBoxes, $maxPackageWeight);
>>>>>>> a3474408 (Fixed checkout shipping estimates for fractional quantities and split shipments (#2005))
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
     *
     * @return bool
     */
    public function isStateProvinceRequired()
    {
        return false;
    }

    /**
     * Check if city option required
     *
     * @return bool
     */
    public function isCityRequired()
    {
        return false;
    }

    /**
     * Determine whether zip-code is required for the country of destination
     *
     * @param string|null $countryId
     * @return false
     */
    public function isZipCodeRequired($countryId = null)
    {
        return false;
    }

    /**
     * Log debug data to file
     *
     * @param mixed $debugData
     */
    protected function _debug($debugData)
    {
        if ($this->getDebugFlag()) {
            Mage::getModel('core/log_adapter', 'shipping_' . $this->getCarrierCode() . '.log')
               ->setFilterDataKeys($this->_debugReplacePrivateDataKeys)
               ->log($debugData);
        }
    }

    /**
     * Define if debugging is enabled
     *
     * @return bool
     */
    public function getDebugFlag()
    {
        return $this->getConfigData('debug');
    }

    /**
     * Used to call debug method from not Payment Method context
     *
     * @param mixed $debugData
     */
    public function debugData($debugData)
    {
        $this->_debug($debugData);
    }

    /**
     * Getter for carrier code
     *
     * @return string
     */
    public function getCarrierCode()
    {
        return $this->_code;
    }

    /**
     * Return content types of package
     *
     * @return array
     */
    public function getContentTypes(\Maho\DataObject $params)
    {
        return [];
    }

    public function setActiveFlag(string $value): static
    {
        return $this->setData('active_flag', $value);
    }

    public function getContainerTypesAll(): ?array
    {
        return $this->getData('container_types_all');
    }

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
