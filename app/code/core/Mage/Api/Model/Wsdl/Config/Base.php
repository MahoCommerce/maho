<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Api
 */

declare(strict_types=1);

/**
 * @deprecated since 26.7 Use Maho_ApiPlatform instead.
 */
class Mage_Api_Model_Wsdl_Config_Base extends \Maho\Simplexml\Config
{
    protected string $_handler = '';

    protected ?\Maho\DataObject $_wsdlVariables = null;

    protected mixed $_loadedFiles = [];

    public function __construct(Maho\Simplexml\Element|array|string|null $sourceData = null)
    {
        $this->_elementClass = 'Mage_Api_Model_Wsdl_Config_Element';

        // remove wsdl parameter from query
        $queryParams = Mage::app()->getRequest()->getQuery();
        unset($queryParams['wsdl']);

        // set up default WSDL template variables
        $this->_wsdlVariables = new \Maho\DataObject(
            [
                'name' => 'Maho',
                'url'  => Mage::helper('api')->getServiceUrl('*/*/*', ['_query' => $queryParams], true),
            ],
        );
        parent::__construct($sourceData);
    }

    /**
     * Set handler
     *
     * @return $this
     */
    public function setHandler(string $handler): static
    {
        $this->_handler = $handler;
        return $this;
    }

    /**
     * Get handler
     */
    public function getHandler(): string
    {
        return $this->_handler;
    }

    /**
     * Processing file data
     */
    #[\Override]
    public function processFileData(string $text): string
    {
        /** @var Mage_Core_Model_Email_Template_Filter $template */
        $template = Mage::getModel('core/email_template_filter');

        $this->_wsdlVariables->setHandler($this->getHandler());

        $template->setVariables(['wsdl' => $this->_wsdlVariables]);

        return $template->filter($text);
    }

    /**
     * @param string $file
     * @return $this
     */
    public function addLoadedFile(mixed $file): static
    {
        if (!in_array($file, $this->_loadedFiles)) {
            $this->_loadedFiles[] = $file;
        }
        return $this;
    }

    /**
     * @param string $file
     * @return $this|false
     */
    #[\Override]
    public function loadFile(string|false $file): false|static
    {
        if (in_array($file, $this->_loadedFiles)) {
            return false;
        }
        $res = parent::loadFile($file);
        if ($res) {
            $this->addLoadedFile($file);
        }
        return $this;
    }

    /**
     * Set variable to be used in WSDL template processing
     *
     * @param string $key Variable key
     * @param string $value Variable value
     * @return $this
     */
    public function setWsdlVariable(string $key, string $value): static
    {
        $this->_wsdlVariables->setData($key, $value);

        return $this;
    }
}
