<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

/**
 * @phpstan-import-type DownloadContent from Mage_Core_Controller_Varien_Action
 */
class Mage_Core_Controller_Front_Action extends Mage_Core_Controller_Varien_Action
{
    /**
     * Session constants to refer in other places
     *
     * Max lifetime is set to 400 days, as chromium based browsers will not allow anything higher
     * https://httpwg.org/http-extensions/draft-ietf-httpbis-rfc6265bis.html#name-cookie-lifetime-limits
     */
    public const string SESSION_NAMESPACE = 'maho_session';
    public const array SESSION_LEGACY_NAMESPACES = ['om_frontend', 'frontend'];
    public const int SESSION_MIN_LIFETIME = 60 * 60;
    public const int SESSION_DEFAULT_LIFETIME = 60 * 60 * 24 * 7;
    public const int SESSION_REMEMBER_DEFAULT_LIFETIME = 60 * 60 * 24 * 30;
    public const int SESSION_MAX_LIFETIME = 60 * 60 * 24 * 400;

    /**
     * Actions of this controller that run without a form key check.
     *
     * Put an action here only when a third party must reach it: a payment webhook, an OAuth
     * endpoint, an unsubscribe link. A POST-only action that changes no state can also go here,
     * when a page that the browser restores calls it with the form key of an ended session.
     * The no-route page is here too: it changes no state, and an unknown URL must get a 404.
     * Every other action that changes state keeps the check.
     *
     * @var string[]
     */
    protected ?array $_publicActions = [];

    /**
     * Currently used area
     */
    #[\Override]
    protected ?string $_currentArea = Mage_Core_Model_App_Area::AREA_FRONTEND;

    /**
     * Namespace for session.
     */
    #[\Override]
    protected ?string $_sessionNamespace = self::SESSION_NAMESPACE;

    /**
     * Predispatch: should set layout area
     */
    #[\Override]
    public function preDispatch(): static
    {
        $this->getLayout()->setArea($this->_currentArea);

        parent::preDispatch();

        if ($this->getRequest()->isDispatched()
            && !$this->getFlag('', self::FLAG_NO_DISPATCH)
            && $this->_isFormKeyRequired()
            && !$this->_validateFormKey()
        ) {
            $this->_rejectInvalidFormKey();
        }

        return $this;
    }

    /**
     * Tell if the current request must carry a valid form key.
     */
    protected function _isFormKeyRequired(): bool
    {
        // A safe method needs no form key, unless the route of the action refuses GET
        $request = $this->getRequest();
        if (in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            $route = \Maho\Routing\RouteCollectionBuilder::resolveRoute(
                (string) $request->getModuleName(),
                (string) $request->getControllerName(),
                (string) $request->getActionName(),
            );
            if ($route === null || $route['methods'] === [] || !$this instanceof $route['class']
                || in_array('GET', $route['methods'], true)
            ) {
                return false;
            }
        }

        // Without a session there is no form key to compare with
        if ($this->getFlag('', self::FLAG_NO_START_SESSION)) {
            return false;
        }

        return !in_array($this->getRequest()->getActionName(), $this->_publicActions, true);
    }

    /**
     * Stop the action and answer that the form key is wrong.
     */
    protected function _rejectInvalidFormKey(): void
    {
        $this->setFlag('', self::FLAG_NO_DISPATCH, true);
        $this->setFlag('', self::FLAG_NO_POST_DISPATCH, true);

        $request = $this->getRequest();
        $reason = $request->getParam('form_key') === null ? 'no form key' : 'a wrong form key';
        Mage::log("Refused {$request->getMethod()} {$this->getFullActionName()}: {$reason}", Mage::LOG_WARNING);

        $message = Mage::helper('core')->__('Invalid form key. Please refresh the page.');

        if ($request->isAjax()) {
            $this->getResponse()
                ->setHttpResponseCode(403)
                ->setBodyJson(['error' => true, 'message' => $message]);
            return;
        }

        Mage::getSingleton('core/session')->addError($message);

        // Only the header, never a referer request parameter: an attacker controls the body
        $refererUrl = (string) $request->getServer('HTTP_REFERER');
        if ($refererUrl === '' || !$this->_isUrlInternal($refererUrl)) {
            $refererUrl = Mage::getBaseUrl();
        }
        $this->getResponse()->setRedirect($refererUrl);
    }

    /**
     * Postdispatch: should set last visited url
     */
    #[\Override]
    public function postDispatch(): static
    {
        parent::postDispatch();
        if (!$this->getFlag('', self::FLAG_NO_START_SESSION)) {
            Mage::getSingleton('core/session')->setLastUrl(Mage::getUrl('*/*/*', ['_current' => true]));
        }
        return $this;
    }

    /**
     * Translate a phrase
     */
    public function __(): string
    {
        $args = func_get_args();
        $expr = new Mage_Core_Model_Translate_Expr((string) array_shift($args), $this->_getRealModuleName());
        array_unshift($args, $expr);
        return Mage::app()->getTranslator()->translate($args);
    }

    /**
     * Declare headers and content file in response for file download
     *
     * @param array{type: 'filename', value: string, rm?: bool}|array{type: 'stream', value: resource}|string|null $content
     * @param int|null $contentLength    explicit content length, if strlen($content) isn't applicable
     */
    #[\Override]
    protected function _prepareDownloadResponse(
        string $fileName,
        array|string|null $content,
        string|true $contentType = 'application/octet-stream',
        ?int $contentLength = null,
    ): static {
        $session = Mage::getSingleton('admin/session');
        if ($session->isFirstPageAfterLogin()) {
            $this->_redirect($session->getUser()->getStartupPageUrl());
            return $this;
        }

        $isFile = false;
        $file   = null;
        if (is_array($content)) {
            if (!isset($content['type']) || !isset($content['value'])) {
                return $this;
            }
            if ($content['type'] == 'stream') {
                return parent::_prepareDownloadResponse($fileName, $content, $contentType, $contentLength);
            }
            if ($content['type'] == 'filename') {
                $isFile         = true;
                $file           = $content['value'];
                $contentLength  = filesize($file);
            }
        }

        $this->getResponse()
            ->setHttpResponseCode(200)
            ->setHeader('Pragma', 'public', true)
            ->setHeader('Cache-Control', 'must-revalidate, post-check=0, pre-check=0', true)
            ->setHeader('Content-type', (string) $contentType, true)
            ->setHeader('Content-Length', (string) ($contentLength ?? strlen($content)))
            ->setHeader('Content-Disposition', 'attachment; filename="' . $fileName . '"')
            ->setHeader('Last-Modified', date('r'));

        if (!is_null($content)) {
            if ($isFile) {
                $this->getResponse()->clearBody();
                $this->getResponse()->sendHeaders();

                $ioAdapter = new \Maho\Io\File();
                if (!$ioAdapter->fileExists($file)) {
                    Mage::throwException(Mage::helper('core')->__('File not found'));
                }
                $ioAdapter->open(['path' => $ioAdapter->dirname($file)]);
                $ioAdapter->streamOpen($file, 'r');
                while ($buffer = $ioAdapter->streamRead()) {
                    print $buffer;
                }
                $ioAdapter->streamClose();
                if (!empty($content['rm'])) {
                    $ioAdapter->rm($file);
                }

                exit(0);
            }
            $this->getResponse()->setBody($content);
        }
        return $this;
    }

    /**
     * Check if form key validation is enabled.
     */
    #[\Deprecated(message: 'since 25.5.0')]
    protected function _isFormKeyEnabled(): bool
    {
        return true;
    }
}
