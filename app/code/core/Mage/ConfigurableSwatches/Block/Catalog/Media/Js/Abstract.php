<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_ConfigurableSwatches
 */

/**
 * @phpstan-import-type ImagesFallback from Mage_ConfigurableSwatches_Helper_Mediafallback
 */
abstract class Mage_ConfigurableSwatches_Block_Catalog_Media_Js_Abstract extends Mage_Core_Block_Template
{
    #[\Override]
    protected $_template = 'configurableswatches/catalog/media/js.phtml';

    /**
     * A list of blocks that contain products. Used to get the current display mode (grid/list).
     *
     * @var list<string>
     */
    protected array $_productListBlocks = ['product_list', 'search_result_list'];

    /**
     * Get target products
     *
     * @return iterable<Mage_Catalog_Model_Product>
     */
    abstract public function getProducts(): iterable;

    /**
     * json encode image fallback array
     *
     * @param ImagesFallback $imageFallback
     */
    protected function _getJsImageFallbackString(array $imageFallback): string
    {
        /** @var Mage_Core_Helper_Data $coreHelper */
        $coreHelper = Mage::helper('core');

        return $coreHelper->jsonEncode($imageFallback);
    }

    /**
     * Image size(s) to attach to children products as array
     *
     * @return list<string>
     */
    abstract protected function _getImageSizes(): array;

    /**
     * Get image fallbacks by product as
     * [product ID => [ product => product, image_fallback => image fallback ] ]
     *
     * @return array<int, array{product: Mage_Catalog_Model_Product, image_fallback: string}>
     */
    public function getProductImageFallbacks(?bool $keepFrame = null): array
    {
        /** @var Mage_ConfigurableSwatches_Helper_Mediafallback $helper */
        $helper = Mage::helper('configurableswatches/mediafallback');

        $fallbacks = [];

        $products = $this->getProducts();
        $keepFrame ??= $this->isKeepFrame();

        /** @var Mage_Catalog_Model_Product $product */
        foreach ($products as $product) {
            $imageFallback = $helper->getConfigurableImagesFallbackArray($product, $this->_getImageSizes(), $keepFrame);

            $fallbacks[(int) $product->getId()] = [
                'product' => $product,
                'image_fallback' => $this->_getJsImageFallbackString($imageFallback),
            ];
        }

        return $fallbacks;
    }

    /**
     * Is need keep frame
     *
     * @return bool
     */
    public function isKeepFrame()
    {
        $keepFrame = false;
        foreach ($this->_productListBlocks as $blockName) {
            $listBlock = $this->getLayout()->getBlock($blockName);

            if ($listBlock && $listBlock->getMode() == 'grid') {
                $keepFrame = true;
                break;
            }
        }
        return $keepFrame;
    }

    /**
     * Get image type to pass to configurable media image JS
     *
     * @return string
     */
    public function getImageType()
    {
        return parent::getImageType();
    }

    /**
     * Prevent actual block render if we are disabled, and i.e. via the module
     * config as opposed to the advanced module settings page
     *
     * @return string
     */
    #[\Override]
    protected function _toHtml()
    {
        if (!Mage::helper('configurableswatches')->isEnabled()) { // functionality disabled
            return ''; // do not render block
        }
        return parent::_toHtml();
    }
}
