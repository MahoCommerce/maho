<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Downloadable
 */

/**
 * @phpstan-import-type ProductOptions from Mage_Sales_Model_Order_Item
 */
class Mage_Downloadable_Model_Product_Type extends Mage_Catalog_Model_Product_Type_Virtual
{
    public const string TYPE_DOWNLOADABLE = 'downloadable';

    /**
     * The fields of a posted link that save() writes. The ID, the type and the files have their own code. A sample
     * row in the 'sample' key of the link sets the sample fields again.
     */
    protected const array LINK_FIELDS = [
        'title', 'price', 'number_of_downloads', 'is_unlimited', 'is_shareable', 'link_url', 'sort_order',
        'use_default_title', 'use_default_price', 'sample_type', 'sample_url',
    ];

    /**
     * The fields of a posted sample that save() writes. The ID, the type and the files have their own code.
     */
    protected const array SAMPLE_FIELDS = ['title', 'sample_url', 'sort_order', 'use_default_title'];

    /**
     * Get downloadable product links
     *
     * @param Mage_Catalog_Model_Product $product
     * @return Mage_Downloadable_Model_Link[]
     */
    public function getLinks($product = null): ?array
    {
        $product = $this->getProduct($product);
        if (is_null($product->getDownloadableLinks())) {
            $_linkCollection = Mage::getModel('downloadable/link')->getCollection()
                ->addProductToFilter($product->getId())
                ->addTitleToResult($product->getStoreId())
                ->addPriceToResult(Mage::app()->getStore($product->getPriceStoreId())->getWebsiteId());
            $linksCollectionById = [];
            foreach ($_linkCollection as $link) {
                /** @var Mage_Downloadable_Model_Link $link */
                $link->setProduct($product);
                $linksCollectionById[$link->getId()] = $link;
            }
            $product->setDownloadableLinks($linksCollectionById);
        }
        return $product->getDownloadableLinks();
    }

    /**
     * Check if product has links
     *
     * @param Mage_Catalog_Model_Product $product
     * @return bool
     */
    public function hasLinks(?Mage_Catalog_Model_Product $product = null)
    {
        if ($this->getProduct($product)->hasData('links_exist')) {
            return $this->getProduct($product)->getData('links_exist');
        }
        return count($this->getLinks($product)) > 0;
    }

    /**
     * Check if product has options
     *
     * @param Mage_Catalog_Model_Product $product
     */
    #[\Override]
    public function hasOptions($product = null): bool
    {
        //return true;
        return $this->getProduct($product)->getLinksPurchasedSeparately()
            || parent::hasOptions($product);
    }

    /**
     * Check if product has required options
     *
     * @param Mage_Catalog_Model_Product $product
     */
    #[\Override]
    public function hasRequiredOptions($product = null): bool
    {
        if (parent::hasRequiredOptions($product) || $this->getProduct($product)->getLinksPurchasedSeparately()) {
            return true;
        }
        return false;
    }

    /**
     * Check if product cannot be purchased with no links selected
     *
     * @param Mage_Catalog_Model_Product $product
     */
    public function getLinkSelectionRequired(?Mage_Catalog_Model_Product $product = null): bool
    {
        return (bool) $this->getProduct($product)->getLinksPurchasedSeparately();
    }

    /**
     * Get downloadable product samples
     *
     * @param Mage_Catalog_Model_Product $product
     * @return Mage_Downloadable_Model_Resource_Sample_Collection
     */
    public function getSamples($product = null): ?\Mage_Downloadable_Model_Resource_Sample_Collection
    {
        $product = $this->getProduct($product);
        if (is_null($product->getDownloadableSamples())) {
            $_sampleCollection = Mage::getModel('downloadable/sample')->getCollection()
                ->addProductToFilter((int) $product->getId())
                ->addTitleToResult($product->getStoreId());
            $product->setDownloadableSamples($_sampleCollection);
        }

        return $product->getDownloadableSamples();
    }

    /**
     * Check if product has samples
     *
     * @param Mage_Catalog_Model_Product $product
     */
    public function hasSamples(?Mage_Catalog_Model_Product $product = null): bool
    {
        return count($this->getSamples($product)) > 0;
    }

    /**
     * Save Product downloadable information (links and samples)
     *
     * @param Mage_Catalog_Model_Product $product
     * @return $this
     */
    #[\Override]
    public function save($product = null): static
    {
        parent::save($product);

        $product = $this->getProduct($product);
        if ($data = $product->getDownloadableData()) {
            if (isset($data['sample'])) {
                // An ID that is not a sample of this product makes a new sample, so a save never changes another product
                $ownIds = array_map(intval(...), Mage::getResourceModel('downloadable/sample_collection')
                    ->addProductToFilter((int) $product->getId())
                    ->getAllIds());
                $_deleteItems = [];
                foreach ($data['sample'] as $sampleItem) {
                    $sampleId = (int) ($sampleItem['sample_id'] ?? 0);
                    $sampleId = in_array($sampleId, $ownIds, true) ? $sampleId : null;
                    if (($sampleItem['is_delete'] ?? '') == '1') {
                        if ($sampleId) {
                            $_deleteItems[] = $sampleId;
                        }
                    } else {
                        $fields = array_intersect_key($sampleItem, array_flip(static::SAMPLE_FIELDS));
                        if ($sampleId) {
                            $fields['sample_id'] = $sampleId;
                        }
                        $sampleModel = Mage::getModel('downloadable/sample');
                        $files = [];
                        if (isset($sampleItem['file'])) {
                            $decoded = Mage::helper('core')->jsonDecode($sampleItem['file']);
                            $files = is_array($decoded) ? $decoded : [];
                        }

                        if (isset($fields['sample_url'])) {
                            $fields['sample_url'] = Mage::helper('core')->escapeUrl($fields['sample_url']);
                        }

                        $sampleModel->setData($fields)
                            ->setSampleType($sampleItem['type'])
                            ->setProductId($product->getId())
                            ->setStoreId($product->getStoreId());

                        if ($sampleModel->getSampleType() == Mage_Downloadable_Helper_Download::LINK_TYPE_FILE) {
                            $sampleFileName = Mage::helper('downloadable/file')->moveFileFromTmp(
                                Mage_Downloadable_Model_Sample::getBaseTmpStoragePath(),
                                Mage_Downloadable_Model_Sample::getBaseStoragePath(),
                                $files,
                            );
                            $sampleModel->setSampleFile($sampleFileName);
                        }
                        $sampleModel->save();
                    }
                }
                if ($_deleteItems) {
                    Mage::getResourceModel('downloadable/sample')->deleteItems($_deleteItems);
                }
            }
            if (isset($data['link'])) {
                $ownIds = array_map(intval(...), Mage::getResourceModel('downloadable/link_collection')
                    ->addProductToFilter($product->getId())
                    ->getAllIds());
                $_deleteItems = [];
                foreach ($data['link'] as $linkItem) {
                    $linkId = (int) ($linkItem['link_id'] ?? 0);
                    $linkId = in_array($linkId, $ownIds, true) ? $linkId : null;
                    if (($linkItem['is_delete'] ?? '') == '1') {
                        if ($linkId) {
                            $_deleteItems[] = $linkId;
                        }
                    } else {
                        $fields = array_intersect_key($linkItem, array_flip(static::LINK_FIELDS));
                        if ($linkId) {
                            $fields['link_id'] = $linkId;
                        }
                        $files = [];
                        if (isset($linkItem['file'])) {
                            $decoded = Mage::helper('core')->jsonDecode($linkItem['file']);
                            $files = is_array($decoded) ? $decoded : [];
                        }
                        $sample = $linkItem['sample'] ?? [];
                        foreach (['link_url', 'sample_url'] as $urlField) {
                            if (isset($fields[$urlField])) {
                                $fields[$urlField] = Mage::helper('core')->escapeUrl($fields[$urlField]);
                            }
                        }
                        $linkModel = Mage::getModel('downloadable/link')
                            ->setData($fields)
                            ->setLinkType($linkItem['type'])
                            ->setProductId($product->getId())
                            ->setStoreId($product->getStoreId())
                            ->setWebsiteId($product->getStore()->getWebsiteId())
                            ->setProductWebsiteIds(array_map(intval(...), $product->getWebsiteIds()));
                        if ($linkModel->getPrice() === null) {
                            $linkModel->setPrice(0);
                        }
                        if ($linkModel->getIsUnlimited()) {
                            $linkModel->setNumberOfDownloads(0);
                        }
                        $sampleFile = [];
                        if ($sample && isset($sample['type'])) {
                            if ($sample['type'] == 'url' && $sample['url'] != '') {
                                $linkModel->setSampleUrl(Mage::helper('core')->escapeUrl($sample['url']));
                            }
                            $linkModel->setSampleType($sample['type']);
                            $decoded = Mage::helper('core')->jsonDecode($sample['file']);
                            $sampleFile = is_array($decoded) ? $decoded : [];
                        }
                        if ($linkModel->getLinkType() == Mage_Downloadable_Helper_Download::LINK_TYPE_FILE) {
                            $linkFileName = Mage::helper('downloadable/file')->moveFileFromTmp(
                                Mage_Downloadable_Model_Link::getBaseTmpStoragePath(),
                                Mage_Downloadable_Model_Link::getBaseStoragePath(),
                                $files,
                            );
                            $linkModel->setLinkFile($linkFileName);
                        }
                        if ($linkModel->getSampleType() == Mage_Downloadable_Helper_Download::LINK_TYPE_FILE) {
                            $linkSampleFileName = Mage::helper('downloadable/file')->moveFileFromTmp(
                                Mage_Downloadable_Model_Link::getBaseSampleTmpStoragePath(),
                                Mage_Downloadable_Model_Link::getBaseSampleStoragePath(),
                                $sampleFile,
                            );
                            $linkModel->setSampleFile($linkSampleFileName);
                        }
                        $linkModel->save();
                    }
                }
                if ($_deleteItems) {
                    Mage::getResourceModel('downloadable/link')->deleteItems($_deleteItems);
                }
                if ($this->getProduct($product)->getLinksPurchasedSeparately()) {
                    $this->getProduct($product)->setIsCustomOptionChanged();
                }
            }
        }

        return $this;
    }

    /**
     * Prepare product and its configuration to be added to some products list.
     * Perform standard preparation process and then prepare options for downloadable links.
     *
     * @return list<Mage_Catalog_Model_Product>|string The products to add, or an error message
     */
    #[\Override]
    protected function _prepareProduct(\Maho\DataObject $buyRequest, ?Mage_Catalog_Model_Product $product, string $processMode): array|string
    {
        $result = parent::_prepareProduct($buyRequest, $product, $processMode);

        if (is_string($result)) {
            return $result;
        }
        // if adding product from admin area we add all links to product
        $originalLinksPurchasedSeparately = null;
        if ($this->getProduct($product)->getSkipCheckRequiredOption()) {
            $originalLinksPurchasedSeparately = $this->getProduct($product)
                ->getLinksPurchasedSeparately();
            $this->getProduct($product)->setLinksPurchasedSeparately(0);
        }
        $preparedLinks = [];
        if ($this->getProduct($product)->getLinksPurchasedSeparately()) {
            if ($links = $buyRequest->getLinks()) {
                foreach ($this->getLinks($product) as $link) {
                    if (in_array($link->getId(), $links)) {
                        $preparedLinks[] = $link->getId();
                    }
                }
            }
        } else {
            foreach ($this->getLinks($product) as $link) {
                $preparedLinks[] = $link->getId();
            }
        }
        if ($originalLinksPurchasedSeparately !== null) {
            $this->getProduct($product)
                ->setLinksPurchasedSeparately($originalLinksPurchasedSeparately);
        }
        if ($preparedLinks) {
            $this->getProduct($product)->addCustomOption('downloadable_link_ids', implode(',', $preparedLinks));
            return $result;
        }
        if ($this->getLinkSelectionRequired($product) && $this->_isStrictProcessMode($processMode)) {
            return Mage::helper('downloadable')->__('Please specify product link(s).');
        }
        return $result;
    }

    /**
     * Check if product can be bought
     *
     * @param Mage_Catalog_Model_Product $product
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function checkProductBuyState(?Mage_Catalog_Model_Product $product = null): static
    {
        parent::checkProductBuyState($product);
        $product = $this->getProduct($product);
        $option = $product->getCustomOption('info_buyRequest');
        if ($option instanceof Mage_Sales_Model_Quote_Item_Option) {
            $buyRequest = new \Maho\DataObject(
                Mage::helper('core/string')->unserialize($option->getValue()),
            );
            if (!$buyRequest->hasLinks()) {
                if (!$product->getLinksPurchasedSeparately()) {
                    $allLinksIds = Mage::getModel('downloadable/link')
                        ->getCollection()
                        ->addProductToFilter($product->getId())
                        ->getAllIds();
                    $buyRequest->setLinks($allLinksIds);
                    $product->addCustomOption('info_buyRequest', Mage::helper('core')->jsonEncode($buyRequest->getData()));
                } else {
                    Mage::throwException(
                        Mage::helper('downloadable')->__('Please specify product link(s).'),
                    );
                }
            }
        }
        return $this;
    }

    /**
     * Prepare additional options/information for order item which will be
     * created from this product
     *
     * @return ProductOptions
     */
    #[\Override]
    public function getOrderOptions(?Mage_Catalog_Model_Product $product = null): array
    {
        $options = parent::getOrderOptions($product);
        if ($linkIds = $this->getProduct($product)->getCustomOption('downloadable_link_ids')) {
            $linkOptions = [];
            $links = $this->getLinks($product);
            foreach (explode(',', $linkIds->getValue()) as $linkId) {
                if (isset($links[$linkId])) {
                    $linkOptions[] = $linkId;
                }
            }
            $options = array_merge($options, ['links' => $linkOptions]);
        }
        $options = array_merge($options, [
            'is_downloadable' => true,
            'real_product_type' => self::TYPE_DOWNLOADABLE,
        ]);
        return $options;
    }

    /**
     * Setting flag if dowenloadable product can be or not in complex product
     * based on link can be purchased separately or not
     *
     * @param Mage_Catalog_Model_Product $product
     * @return $this
     */
    #[\Override]
    public function beforeSave($product = null): static
    {
        parent::beforeSave($product);
        if ($this->getLinkSelectionRequired($product)) {
            $this->getProduct($product)->setTypeHasRequiredOptions();
        } else {
            $this->getProduct($product)->setTypeHasRequiredOptions(false);
        }

        // Update links_exist attribute value
        $linksExist = false;
        if ($data = $product->getDownloadableData()) {
            if (isset($data['link'])) {
                foreach ($data['link'] as $linkItem) {
                    if (!isset($linkItem['is_delete']) || !$linkItem['is_delete']) {
                        $linksExist = true;
                        break;
                    }
                }
            }
        }

        $this->getProduct($product)->setTypeHasOptions($linksExist);
        $this->getProduct($product)->setLinksExist($linksExist);
        return $this;
    }

    /**
     * Retrieve additional searchable data from type instance
     * Using based on product id and store_id data
     *
     * @param Mage_Catalog_Model_Product $product
     * @return list<string>
     */
    #[\Override]
    public function getSearchableData(?Mage_Catalog_Model_Product $product = null): array
    {
        $searchData = parent::getSearchableData($product);
        $product = $this->getProduct($product);

        $linkSearchData = Mage::getSingleton('downloadable/link')
            ->getSearchableData($product->getId(), $product->getStoreId());
        if ($linkSearchData) {
            $searchData = array_merge($searchData, $linkSearchData);
        }

        $sampleSearchData = Mage::getSingleton('downloadable/sample')
            ->getSearchableData($product->getId(), $product->getStoreId());
        if ($sampleSearchData) {
            $searchData = array_merge($searchData, $sampleSearchData);
        }

        return $searchData;
    }

    /**
     * Check is product available for sale
     *
     * @param Mage_Catalog_Model_Product $product
     */
    #[\Override]
    public function isSalable($product = null): bool
    {
        return $this->hasLinks($product) && parent::isSalable($product);
    }

    /**
     * Prepare selected options for downloadable product
     *
     * @return array{links: list<int>}
     */
    #[\Override]
    public function processBuyRequest(Mage_Catalog_Model_Product $product, Maho\DataObject $buyRequest): array
    {
        $links = $buyRequest->getLinks();
        $links = is_array($links) ? array_values(array_filter(array_map(intval(...), $links), fn(int $id) => $id !== 0)) : [];

        return ['links' => $links];
    }

    /**
     * Check if downloadable product has links and they can be purchased separately
     *
     * @param Mage_Catalog_Model_Product $product
     */
    #[\Override]
    public function canConfigure($product = null): bool
    {
        return $this->hasLinks($product) && $this->getProduct($product)->getLinksPurchasedSeparately();
    }
}
