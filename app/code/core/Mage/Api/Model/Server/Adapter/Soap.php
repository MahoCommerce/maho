<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Api
 */

declare(strict_types=1);

use Laminas\Soap\Server as LaminasSoapServer;
use Laminas\Soap\Exception\ExceptionInterface as LaminasSoapException;

/**
 * @deprecated since 26.7 Use Maho_ApiPlatform instead.
 */
class Mage_Api_Model_Server_Adapter_Soap extends \Maho\DataObject implements Mage_Api_Model_Server_Adapter_Interface
{
    /**
     * Wsdl config
     */
    protected \Maho\DataObject|Mage_Api_Model_Wsdl_Config|null $wsdlConfig = null;

    /**
     * Soap server
     */
    protected ?LaminasSoapServer $_soap = null;

    /**
     * Internal constructor
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->wsdlConfig = $this->_getWsdlConfig();
    }

    /**
     * Get wsdl config
     */
    protected function _getWsdlConfig(): \Maho\DataObject|Mage_Api_Model_Wsdl_Config
    {
        $wsdlConfig = new \Maho\DataObject();
        $queryParams = $this->getController()->getRequest()->getQuery();
        if (isset($queryParams['wsdl'])) {
            unset($queryParams['wsdl']);
        }

        $wsdlConfig->setUrl(Mage::helper('api')->getServiceUrl('*/*/*', ['_query' => $queryParams], true));
        $wsdlConfig->setName('Magento');
        $wsdlConfig->setHandler($this->getHandler());
        return $wsdlConfig;
    }

    /**
     * Set handler class name for webservice
     *
     * @return $this
     */
    #[\Override]
    public function setHandler(string $handler): static
    {
        $this->setData('handler', $handler);
        return $this;
    }

    /**
     * Retrieve handler class name for webservice
     *
     * @return string
     */
    #[\Override]
    public function getHandler(): mixed
    {
        return $this->getData('handler');
    }

    /**
     * Set webservice api controller
     *
     * @return $this
     */
    #[\Override]
    public function setController(Mage_Api_Controller_Action $controller): static
    {
        $this->setData('controller', $controller);
        return $this;
    }

    /**
     * Retrieve webservice api controller. If no controller have been set - emulate it by the use of \Maho\DataObject
     */
    #[\Override]
    public function getController(): Mage_Api_Controller_Action|\Maho\DataObject
    {
        $controller = $this->getData('controller');

        if ($controller === null) {
            $controller = new \Maho\DataObject(
                ['request' => Mage::app()->getRequest(), 'response' => Mage::app()->getResponse()],
            );

            $this->setData('controller', $controller);
        }
        return $controller;
    }

    /**
     * Run webservice
     *
     * @return $this
     * @throws SoapFault
     */
    #[\Override]
    public function run(): static
    {
        $apiConfigCharset = Mage::getStoreConfig('api/config/charset');

        if ($this->getController()->getRequest()->getParam('wsdl') !== null) {
            // Generating wsdl content from template
            $wsdlFile = Maho::findFile(Mage::getModuleDir('etc', 'Mage_Api') . DS . 'wsdl.xml');
            $io = new \Maho\Io\File();
            $io->open(['path' => dirname($wsdlFile)]);
            $wsdlContent = $io->read($wsdlFile);

            $template = Mage::getModel('core/email_template_filter');

            $template->setVariables(['wsdl' => $this->wsdlConfig]);

            $this->getController()->getResponse()
                ->clearHeaders()
                ->setHeader('Content-Type', 'text/xml; charset=' . $apiConfigCharset)
                ->setBody(
                    preg_replace(
                        '/<\?xml version="([^\"]+)"([^\>]+)>/i',
                        '<?xml version="$1" encoding="' . $apiConfigCharset . '"?>',
                        $template->filter($wsdlContent),
                    ),
                );
        } else {
            try {
                $this->_instantiateServer();

                $this->getController()->getResponse()
                    ->clearHeaders()
                    ->setHeader('Content-Type', 'text/xml; charset=' . $apiConfigCharset)
                    ->setBody(
                        preg_replace(
                            '/<\?xml version="([^\"]+)"([^\>]+)>/i',
                            '<?xml version="$1" encoding="' . $apiConfigCharset . '"?>',
                            $this->_soap->handle(),
                        ),
                    );
            } catch (LaminasSoapException|Exception $e) {
                $this->fault($e->getCode(), $e->getMessage());
            }
        }

        return $this;
    }

    /**
     * Dispatch webservice fault
     *
     * @param int $code
     * @param string $message
     */
    #[\Override]
    public function fault(mixed $code, mixed $message): void
    {
        if ($this->_extensionLoaded()) {
            throw new SoapFault($code, $message);
        }
        die('<SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/">
                <SOAP-ENV:Body>
                <SOAP-ENV:Fault>
                <faultcode>' . $code . '</faultcode>
                <faultstring>' . $message . '</faultstring>
                </SOAP-ENV:Fault>
                </SOAP-ENV:Body>
                </SOAP-ENV:Envelope>');
    }

    /**
     * Check whether Soap extension is loaded
     */
    protected function _extensionLoaded(): bool
    {
        return class_exists('SoapServer', false);
    }

    /**
     * Transform wsdl url if $_SERVER["PHP_AUTH_USER"] is set
     *
     * @param array $params
     */
    protected function getWsdlUrl(mixed $params = null, bool $withAuth = true): string
    {
        $urlModel = Mage::getModel('core/url')
            ->setUseSession(false);

        $wsdlUrl = $params !== null
            ? Mage::helper('api')->getServiceUrl('*/*/*', ['_current' => true, '_query' => $params])
            : Mage::helper('api')->getServiceUrl('*/*/*');

        if ($withAuth) {
            $phpAuthUser = rawurlencode((string) $this->getController()->getRequest()->getServer('PHP_AUTH_USER', ''));
            $phpAuthPw = rawurlencode((string) $this->getController()->getRequest()->getServer('PHP_AUTH_PW', ''));
            $scheme = rawurlencode($this->getController()->getRequest()->getScheme());

            if ($phpAuthUser && $phpAuthPw) {
                $wsdlUrl = sprintf(
                    '%s://%s:%s@%s',
                    $scheme,
                    $phpAuthUser,
                    $phpAuthPw,
                    str_replace($scheme . '://', '', $wsdlUrl),
                );
            }
        }

        return $wsdlUrl;
    }

    /**
     * Try to instantiate Laminas Soap Server
     * If schema import error is caught, it will retry in 1 second.
     *
     * @throws SoapFault
     */
    protected function _instantiateServer(): void
    {
        $apiConfigCharset = Mage::getStoreConfig('api/config/charset');
        $wsdlCacheEnabled = Mage::getStoreConfigFlag('api/config/wsdl_cache_enabled');

        if ($wsdlCacheEnabled) {
            ini_set('soap.wsdl_cache_enabled', '1');
        } else {
            ini_set('soap.wsdl_cache_enabled', '0');
        }

        // Disable external schema imports to prevent requests to schemas.xmlsoap.org
        ini_set('soap.wsdl_cache_import', '0');
        libxml_use_internal_errors(true);

        $this->_soap = new LaminasSoapServer(
            $this->getWsdlUrl(['wsdl' => 1]),
            ['encoding' => $apiConfigCharset],
        );
        use_soap_error_handler(false);
        $this->_soap
            ->setReturnResponse(true)
            ->setClass($this->getHandler());
    }
}
