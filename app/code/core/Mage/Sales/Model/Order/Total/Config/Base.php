<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

/**
 * @template TTotal of Mage_Sales_Model_Order_Total_Abstract = Mage_Sales_Model_Order_Total_Abstract
 * @extends Mage_Sales_Model_Config_Ordered<TTotal>
 */
class Mage_Sales_Model_Order_Total_Config_Base extends Mage_Sales_Model_Config_Ordered
{
    /**
     * Cache key for collectors
     *
     * @var string
     */
    #[\Override]
    protected $_collectorsCacheKey = 'sorted_collectors';

    /**
     * Total models list
     *
     * @var array<string, TTotal>
     */
    protected array $_totalModels = [];

    /**
     * Class that each total model must extend
     *
     * @var class-string<TTotal>
     */
    protected string $_totalModelClass = Mage_Sales_Model_Order_Total_Abstract::class;

    /**
     * Configuration path where to collect registered totals
     *
     * @var string
     */
    #[\Override]
    protected $_totalsConfigNode = 'totals';

    /**
     * Init model class by configuration
     *
     * @throws Mage_Core_Exception
     */
    #[\Override]
    protected function _initModelInstance(string $class, string $totalCode, Mage_Core_Model_Config_Element $totalConfig): Mage_Sales_Model_Order_Total_Abstract
    {
        $model = Mage::getModel($class);
        if (!$model instanceof Mage_Sales_Model_Order_Total_Abstract) {
            Mage::throwException(Mage::helper('sales')->__('Total model should be extended from Mage_Sales_Model_Order_Total_Abstract.'));
        }
        if (!$model instanceof $this->_totalModelClass) {
            throw new LogicException(sprintf('The total model %s must extend %s.', $class, $this->_totalModelClass));
        }

        $model->setCode($totalCode);
        $model->setTotalConfigNode($totalConfig);
        $this->_modelsConfig[$totalCode] = $this->_prepareConfigArray($totalCode, $totalConfig);
        $this->_modelsConfig[$totalCode] = $model->processConfigArray($this->_modelsConfig[$totalCode]);
        return $model;
    }

    /**
     * Retrieve total calculation models
     *
     * @return array<string, TTotal>
     */
    public function getTotalModels(): array
    {
        if (empty($this->_totalModels)) {
            $this->_initModels();
            $this->_initCollectors();
            $this->_totalModels = $this->_collectors;
        }
        return $this->_totalModels;
    }
}
