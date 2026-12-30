<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Cms
 */

declare(strict_types=1);

class Mage_Cms_IndexController extends Mage_Core_Controller_Front_Action
{
    /**
     * An unknown URL gets its 404 with any method. The names are case-sensitive: the router uses
     * the noRoute of web/default/no_route, and the /cms routes use noroute.
     */
    #[\Override]
    protected ?array $_publicActions = ['noRoute', 'noroute', 'defaultNoRoute'];

    /**
     * Renders CMS Home page
     */
    #[Maho\Config\Route('/', name: 'cms.home', methods: ['GET'])]
    public function indexAction(?string $coreRoute = null): void
    {
        $pageId = Mage::getStoreConfig(Mage_Cms_Helper_Page::XML_PATH_HOME_PAGE);
        if (!Mage::helper('cms/page')->renderPage($this, $pageId)) {
            $this->_forward('defaultIndex');
        }
    }

    /**
     * Default index action (with 404 Not Found headers)
     * Used if default page don't configure or available
     */
    public function defaultIndexAction(): void
    {
        $this->getResponse()->setHttpResponseCode(404);

        $this->loadLayout();
        $this->renderLayout();
    }

    /**
     * Render CMS no-route page with 404 Not Found or 410 Gone status
     */
    #[\Override]
    #[Maho\Config\Route('/cms', name: 'cms.index')]
    #[Maho\Config\Route('/cms/index', name: 'cms.index_index')]
    #[Maho\Config\Route('/cms/index/noroute', name: 'cms.noroute')]
    public function norouteAction(?bool $coreRoute = null): void
    {
        $this->setNoRouteStatus();

        $pageId = Mage::getStoreConfig(Mage_Cms_Helper_Page::XML_PATH_NO_ROUTE_PAGE);
        if (!Mage::helper('cms/page')->renderPage($this, $pageId)) {
            $this->_forward('defaultNoRoute');
        }
    }

    /**
     * Default no route page action
     * Used if no route page don't configure or available
     */
    public function defaultNoRouteAction(): void
    {
        $this->setNoRouteStatus();

        $this->loadLayout();
        $this->renderLayout();
    }

    /**
     * 410 Gone when the requested URL belonged to a deleted entity, 404 Not Found otherwise
     */
    private function setNoRouteStatus(): void
    {
        $gone = Mage::helper('core/url')->isRequestPathGone($this->getRequest());
        $this->getResponse()->setHttpResponseCode($gone ? 410 : 404);
    }
}
