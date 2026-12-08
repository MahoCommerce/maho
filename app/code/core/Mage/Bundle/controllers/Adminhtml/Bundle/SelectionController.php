<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Bundle
 */

declare(strict_types=1);

class Mage_Bundle_Adminhtml_Bundle_SelectionController extends Mage_Adminhtml_Controller_Action
{
    public const string ADMIN_RESOURCE = 'catalog/products';

    #[\Override]
    protected function _construct(): void
    {
        $this->setUsedModuleName('Mage_Bundle');
    }

    #[Maho\Config\Route('/admin/bundle_selection/search')]
    public function searchAction(): \Mage_Core_Controller_Response_Http
    {
        return $this->getResponse()->setBody(
            $this->getLayout()
                ->createBlock('bundle/adminhtml_catalog_product_edit_tab_bundle_option_search')
                ->setIndex(is_string($index = $this->getRequest()->getParam('index')) ? $index : null)
                ->setFirstShow()
                ->toHtml(),
        );
    }

    #[Maho\Config\Route('/admin/bundle_selection/grid')]
    public function gridAction(): \Mage_Core_Controller_Response_Http
    {
        return $this->getResponse()->setBody(
            $this->getLayout()
                ->createBlock(
                    'bundle/adminhtml_catalog_product_edit_tab_bundle_option_search_grid',
                    'adminhtml.catalog.product.edit.tab.bundle.option.search.grid',
                )
                ->setIndex(is_string($index = $this->getRequest()->getParam('index')) ? $index : null)
                ->toHtml(),
        );
    }
}
