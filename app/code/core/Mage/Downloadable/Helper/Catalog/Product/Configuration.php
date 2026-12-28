<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Downloadable
 */

declare(strict_types=1);

/**
 * @phpstan-import-type ItemOption from Mage_Catalog_Helper_Product_Configuration
 */
class Mage_Downloadable_Helper_Catalog_Product_Configuration extends Mage_Core_Helper_Abstract implements Mage_Catalog_Helper_Product_Configuration_Interface
{
    #[\Override]
    protected ?string $_moduleName = 'Mage_Downloadable';

    /**
     * Retrieves item links options
     *
     * @return list<Mage_Downloadable_Model_Link>
     */
    public function getLinks(Mage_Catalog_Model_Product_Configuration_Item_Interface $item): array
    {
        $product = $item->getProduct();
        $itemLinks = [];
        $linkIds = $item->getOptionByCode('downloadable_link_ids');
        if ($linkIds) {
            /** @var Mage_Downloadable_Model_Product_Type $productType */
            $productType = $product->getTypeInstance(true);
            $productLinks = $productType->getLinks($product);
            foreach (explode(',', (string) $linkIds->getValue()) as $linkId) {
                if (isset($productLinks[$linkId])) {
                    $itemLinks[] = $productLinks[$linkId];
                }
            }
        }
        return $itemLinks;
    }

    /**
     * Retrieves product links section title
     */
    public function getLinksTitle(Mage_Catalog_Model_Product $product): string
    {
        $title = $product->getLinksTitle();
        if (strlen($title)) {
            return $title;
        }

        return (string) Mage::getStoreConfig(Mage_Downloadable_Model_Link::XML_PATH_LINKS_TITLE);
    }

    /**
     * Retrieves product options
     *
     * The option values are HTML, as the custom option values that their option type formats.
     *
     * @return list<ItemOption>
     */
    #[\Override]
    public function getOptions(Mage_Catalog_Model_Product_Configuration_Item_Interface $item): array
    {
        $options = Mage::helper('catalog/product_configuration')->getOptions($item);

        $links = $this->getLinks($item);
        if ($links !== []) {
            $linksOption = [
                'label' => $this->getLinksTitle($item->getProduct()),
                'value' => [],
            ];
            foreach ($links as $link) {
                $linksOption['value'][] = $this->escapeHtml($link->getTitle());
            }
            $options[] = $linksOption;
        }

        return $options;
    }
}
