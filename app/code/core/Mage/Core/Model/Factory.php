<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

class Mage_Core_Model_Factory
{
    /**
     * Xml path to url rewrite model class alias
     */
    public const string XML_PATH_URL_REWRITE_MODEL = 'global/url_rewrite/model';

    public const string XML_PATH_INDEX_INDEX_MODEL = 'global/index/index_model';

    /**
     * Config instance
     *
     * @var Mage_Core_Model_Config
     */
    protected $_config;

    /**
     * Initialize factory
     *
     * @param array{config?: Mage_Core_Model_Config} $arguments
     */
    public function __construct(array $arguments = [])
    {
        $this->_config = empty($arguments['config']) ? Mage::getConfig() : $arguments['config'];
    }

    /**
     * Retrieve model object
     *
     * @param array<mixed>|object|string $arguments The one argument of the model constructor.
     * @return bool|Mage_Core_Model_Abstract
     */
    public function getModel(string $modelClass = '', array|object|string $arguments = [])
    {
        return Mage::getModel($modelClass, $arguments);
    }

    /**
     * Retrieve model object singleton
     *
     * @param array<mixed> $arguments The one argument of the model constructor.
     * @return Mage_Core_Model_Abstract
     */
    public function getSingleton(string $modelClass = '', array $arguments = [])
    {
        return Mage::getSingleton($modelClass, $arguments);
    }

    /**
     * Retrieve object of resource model
     *
     * @param array<mixed>|object|string $arguments The one argument of the resource model constructor.
     * @return Object
     */
    public function getResourceModel(string $modelClass, array|object|string $arguments = [])
    {
        return Mage::getResourceModel($modelClass, $arguments);
    }

    /**
     * Retrieve helper instance
     *
     * @param string $helperClass
     * @return Mage_Core_Helper_Abstract
     */
    public function getHelper($helperClass)
    {
        return Mage::helper($helperClass);
    }

    /**
     * Get config instance
     *
     * @return Mage_Core_Model_Config
     */
    public function getConfig()
    {
        return $this->_config;
    }

    /**
     * Retrieve url_rewrite instance
     *
     * @return Mage_Core_Model_Url_Rewrite
     */
    public function getUrlRewriteInstance()
    {
        /** @var Mage_Core_Model_Url_Rewrite $model */
        $model = $this->getModel($this->getUrlRewriteClassAlias());
        return $model;
    }

    /**
     * Retrieve alias for url_rewrite model
     *
     * @return string
     */
    public function getUrlRewriteClassAlias()
    {
        return (string) $this->_config->getNode(self::XML_PATH_URL_REWRITE_MODEL);
    }

    /**
     * @return string
     */
    public function getIndexClassAlias()
    {
        return (string) $this->_config->getNode(self::XML_PATH_INDEX_INDEX_MODEL);
    }
}
