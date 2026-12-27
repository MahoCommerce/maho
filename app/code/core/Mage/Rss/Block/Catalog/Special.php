<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Rss
 */

declare(strict_types=1);

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Rss_Block_Catalog_Special extends Mage_Rss_Block_Catalog_Abstract
{
    /**
     * DateTime object for date comparisons
     */
    protected static ?DateTime $_currentDate = null;

    /**
     * @throws Mage_Core_Model_Store_Exception
     * @throws Exception
     */
    #[\Override]
    protected function _construct(): void
    {
        /*
        * setting cache to save the rss for 10 minutes
        */
        $this->setCacheKey('rss_catalog_special_' . $this->_getStoreId() . '_' . $this->_getCustomerGroupId());
        $this->setCacheLifetime(600);
    }

    /**
     * @throws Mage_Core_Model_Store_Exception
     * @throws Exception
     */
    #[\Override]
    protected function _toHtml(): string
    {
        //store id is store view id
        $storeId = $this->_getStoreId();
        $websiteId = Mage::app()->getStore($storeId)->getWebsiteId();

        //customer group id
        $customerGroupId = $this->_getCustomerGroupId();

        $product = Mage::getModel('catalog/product');

        $fields = [
            'final_price',
            'price',
        ];
        $specials = $product->setStoreId($storeId)->getResourceCollection()
            ->addPriceDataFieldFilter('%s < %s', $fields)
            ->addPriceData($customerGroupId, $websiteId)
            ->setVisibility(Mage_Catalog_Model_Product_Visibility::getVisibleInCatalogIds())
            ->addAttributeToSelect(
                [
                    'name', 'short_description', 'description', 'price', 'image',
                    'special_price', 'special_to_date',
                    'msrp_enabled', 'msrp_display_actual_price_type', 'msrp',
                ],
                'left',
            )
            ->addAttributeToSort('name', 'asc')
        ;

        Mage::dispatchEvent('rss_catalog_special_collection_prepare', [
            'collection' => $specials,
            'store_id' => $storeId,
            'customer_group_id' => $customerGroupId,
        ]);

        $newurl = Mage::getUrl('rss/catalog/special/store_id/' . $storeId);
        $title = Mage::helper('rss')->__('%s - Special Products', Mage::app()->getStore()->getFrontendName());
        $lang = Mage::getStoreConfig('general/locale/code');

        $rssObj = Mage::getModel('rss/rss');
        $data = ['title' => $title,
            'description' => $title,
            'link'        => $newurl,
            'charset'     => 'UTF-8',
            'language'    => $lang,
        ];
        $rssObj->_addHeader($data);

        $results = [];
        // The iterator loads one row at a time, so a large catalog does not fill the memory.
        Mage::getSingleton('core/resource_iterator')->walk(
            $specials->getSelect(),
            [function (array $args) use (&$results, $rssObj, $storeId, $customerGroupId): void {
                $row = $this->addSpecialXmlCallback([
                    'rssObj' => $rssObj,
                    'row' => $args['row'],
                    'idx' => $args['idx'],
                    'store_id' => $storeId,
                    'customer_group_id' => $customerGroupId,
                ]);
                if ($row !== null) {
                    $results[] = $row;
                }
            }],
        );

        if (count($results)) {
            /** @var Mage_Catalog_Helper_Image $imageHelper */
            $imageHelper = $this->helper('catalog/image');
            /** @var Mage_Catalog_Helper_Output $outputHelper */
            $outputHelper = $this->helper('catalog/output');

            foreach ($results as $result) {
                // render a row for RSS feed
                $product->setData($result);
                $html = sprintf(
                    '<table><tr>
                    <td><a href="%s"><img src="%s" alt="" border="0" align="left" width="75"></a></td>
                    <td style="text-decoration:none;">%s',
                    $this->escapeUrl($product->getProductUrl()),
                    $this->escapeUrl((string) $imageHelper->init($product, 'image')->resize(75, 75)),
                    $outputHelper->productAttribute(
                        $product,
                        $product->getDescription(),
                        'description',
                    ),
                );

                // add price data if needed
                if ($product->getAllowedPriceInRss()) {
                    if (Mage::helper('catalog')->canApplyMsrp($product)) {
                        $html .= '<br><a href="' . $this->escapeUrl($product->getProductUrl()) . '">'
                            . $this->__('Click for price') . '</a>';
                    } else {
                        $special = '';
                        if ($result['use_special']) {
                            $special = '<br>' . Mage::helper('catalog')->__('Special Expires On: %s', $this->formatDate($result['special_to_date'], Mage_Core_Model_Locale::FORMAT_TYPE_MEDIUM));
                        }
                        if ((float) $result['final_price'] < (float) $result['price']) {
                            $crossedOutPrice = Mage::helper('core')->currency($result['price']);
                            $html .= sprintf(
                                '<p>%s %s%s</p>',
                                $product->getCrossedOutPricePeriodDays() === null
                                    ? Mage::helper('catalog')->__('Price: %s', $crossedOutPrice)
                                    : Mage::helper('catalog/product')->getCrossedOutPriceLabel($product) . ' ' . $crossedOutPrice,
                                Mage::helper('catalog')->__('Special Price: %s', Mage::helper('core')->currency($result['final_price'])),
                                $special,
                            );
                        } else {
                            $html .= sprintf('<p>%s</p>', Mage::helper('catalog')->__('Price: %s', Mage::helper('core')->currency($result['final_price'])));
                        }
                    }
                }

                $html .= '</td></tr></table>';

                $rssObj->_addEntry([
                    'title'       => $product->getName(),
                    'link'        => $product->getProductUrl(),
                    'description' => $html,
                ]);
            }
        }
        return $rssObj->createRssXml();
    }

    /**
     * Return the row of a special price product for the feed, or null if an observer excludes the product.
     *
     * @param array{rssObj: Mage_Rss_Model_Rss, row: array<string, DbValue>, idx: int, store_id: int, customer_group_id: int} $args
     * @return array<string, DbValue>|null
     */
    public function addSpecialXmlCallback(array $args): ?array
    {
        self::$_currentDate ??= new DateTime();

        // dispatch event to determine whether the product will eventually get to the result
        $product = new \Maho\DataObject(['allowed_in_rss' => true, 'allowed_price_in_rss' => true]);
        $args['product'] = $product;
        Mage::dispatchEvent('rss_catalog_special_xml_callback', $args);
        if (!$product->getAllowedInRss()) {
            return null;
        }

        // add row to result and determine whether special price is active (less or equal to the final price)
        $row = $args['row'];
        $row['use_special'] = false;
        $row['allowed_price_in_rss'] = (bool) $product->getAllowedPriceInRss();
        // The price history sets the price that the store crosses out
        if ($product->getData('crossed_out_price') !== null) {
            $row['price'] = $product->getData('crossed_out_price');
            $row['crossed_out_price_period_days'] = $product->getData('crossed_out_price_period_days');
        }
        if (isset($row['special_to_date']) && $row['final_price'] <= $row['special_price']
            && $row['allowed_price_in_rss']
        ) {
            $specialToDate = DateTime::createFromFormat(Mage_Core_Model_Locale::DATE_FORMAT, $row['special_to_date']);
            if ($specialToDate && self::$_currentDate <= $specialToDate) {
                $row['use_special'] = true;
            }
        }
        if ($product->getData('reduced_price') !== null) {
            $row['final_price'] = $product->getData('reduced_price');
        }

        return $row;
    }

    /**
     * Function for comparing two items in collection
     */
    public function sortByStartDate(Maho\DataObject $a, Maho\DataObject $b): int
    {
        return $b['start_date'] <=> $a['start_date'];
    }
}
