<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Downloadable
 */

declare(strict_types=1);

/**
 * Adminhtml catalog product downloadable items tab links section
 *
 * @package    Mage_Downloadable
 */
class Mage_Downloadable_Block_Adminhtml_Catalog_Product_Edit_Tab_Downloadable_Links extends Mage_Adminhtml_Block_Uploader_Single
{
    /**
     * Purchased Separately Attribute cache
     *
     * @var Mage_Catalog_Model_Resource_Eav_Attribute|null
     */
    protected $_purchasedSeparatelyAttribute = null;

    /**
     * Class constructor
     */
    public function __construct()
    {
        parent::__construct();
        $this->setTemplate('downloadable/product/edit/downloadable/links.phtml');
        $this->setCanEditPrice();
        $this->setCanReadPrice();
    }

    /**
     * Get product that is being edited
     *
     * @return Mage_Catalog_Model_Product
     */
    public function getProduct()
    {
        return Mage::registry('product');
    }

    /**
     * Retrieve Purchased Separately Attribute object
     *
     * @return Mage_Catalog_Model_Resource_Eav_Attribute
     */
    public function getPurchasedSeparatelyAttribute()
    {
        if ($this->_purchasedSeparatelyAttribute === null) {
            $attributeCode = 'links_purchased_separately';

            $attribute = Mage::getSingleton('eav/config')
                ->getAttribute(Mage_Catalog_Model_Product::ENTITY, $attributeCode);
            if (!($attribute instanceof Mage_Catalog_Model_Resource_Eav_Attribute)) {
                Mage::throwException('Attribute links_purchased_separately must be of type Mage_Catalog_Model_Resource_Eav_Attribute');
            }
            $this->_purchasedSeparatelyAttribute = $attribute;
        }

        return $this->_purchasedSeparatelyAttribute;
    }

    /**
     * Retrieve Purchased Separately HTML select
     *
     * @return string
     */
    public function getPurchasedSeparatelySelect()
    {
        $select = $this->getLayout()->createBlock('adminhtml/html_select')
            ->setName('product[links_purchased_separately]')
            ->setId('downloadable_link_purchase_type')
            ->setOptions(Mage::getSingleton('adminhtml/system_config_source_yesno')->toOptionArray())
            ->setValue($this->getProduct()->getLinksPurchasedSeparately());

        return $select->getHtml();
    }

    /**
     * Retrieve Add button HTML
     *
     * @return string
     */
    public function getAddButtonHtml()
    {
        $addButton = $this->getLayout()->createBlock('adminhtml/widget_button')
            ->setData([
                'label' => Mage::helper('downloadable')->__('Add'),
                'id'    => 'add_link_item',
                'aria_labelledby' => 'dt-links',
                'class' => 'add',
            ]);
        return $addButton->toHtml();
    }

    /**
     * Retrieve default links title
     *
     * @return string
     */
    public function getLinksTitle()
    {
        return Mage::getStoreConfig(Mage_Downloadable_Model_Link::XML_PATH_LINKS_TITLE);
    }

    /**
     * Check exists defined links title
     *
     * @return bool
     */
    public function getUsedDefault()
    {
        return $this->getProduct()->getAttributeDefaultValue('links_title') === false;
    }

    /**
     * Return array of links
     *
     * @return list<\Maho\DataObject>
     */
    public function getLinkData(): array
    {
        $linkArr = [];
        /** @var Mage_Downloadable_Model_Product_Type $productType */
        $productType = $this->getProduct()->getTypeInstance(true);
        /** @var Mage_Downloadable_Model_Link[] $links */
        $links = $productType->getLinks($this->getProduct());
        $priceWebsiteScope = Mage::helper('downloadable')->getIsPriceWebsiteScope();
        foreach ($links as $item) {
            $tmpLinkItem = [
                'link_id' => (int) $item->getId(),
                'title' => $this->escapeHtml($item->getTitle()),
                'price' => $this->getCanReadPrice() ? $this->getPriceValue($item->getPrice()) : '',
                'number_of_downloads' => $item->getNumberOfDownloads(),
                'is_shareable' => $item->getIsShareable(),
                'link_url' => $this->escapeHtml($item->getLinkUrl()),
                'link_type' => $item->getLinkType(),
                'sample_file' => $item->getSampleFile(),
                'sample_url' => $this->escapeHtml($item->getSampleUrl()),
                'sample_type' => $item->getSampleType(),
                'sort_order' => $item->getSortOrder(),
            ];

            if ($item->getLinkFile()) {
                $size = Mage::helper('downloadable/file')->getStoredFileSize(
                    Mage_Downloadable_Model_Link::getBaseStoragePath(),
                    $item->getLinkFile(),
                );
                if ($size !== null) {
                    $url = $this->getUrl('*/downloadable_product_edit/link', [
                        'id' => $item->getId(),
                        'resource_type' => Mage_Downloadable_Helper_Download::LINK_TYPE_FILE,
                        '_secure' => true,
                    ]);
                    $path = Mage::helper('downloadable/file')->getFileFromPathFile($item->getLinkFile());
                    $tmpLinkItem['file_save'] = [[
                        'file' => $item->getLinkFile(),
                        'name' => "<a href=\"$url\">$path</a>",
                        'size' => $size,
                        'status' => 'old',
                    ]];
                }
            }
            if ($item->getSampleFile()) {
                $sampleSize = Mage::helper('downloadable/file')->getStoredFileSize(
                    Mage_Downloadable_Model_Link::getBaseSampleStoragePath(),
                    $item->getSampleFile(),
                );
                if ($sampleSize !== null) {
                    $url = $this->getUrl('*/downloadable_product_edit/link', [
                        'id' => $item->getId(),
                        'type' => 'link_samples',
                        'resource_type' => Mage_Downloadable_Helper_Download::LINK_TYPE_FILE,
                        '_secure' => true,
                    ]);
                    $path = Mage::helper('downloadable/file')->getFileFromPathFile($item->getSampleFile());
                    $tmpLinkItem['sample_file_save'] = [[
                        'file' => $item->getSampleFile(),
                        'name' => "<a href=\"$url\">$path</a>",
                        'size' => $sampleSize,
                        'status' => 'old',
                    ]];
                }
            }
            if ($item->getNumberOfDownloads() == '0') {
                $tmpLinkItem['is_unlimited'] = ' checked="checked"';
            }
            if ($this->getProduct()->getStoreId() && $item->getStoreTitle()) {
                $tmpLinkItem['store_title'] = $item->getStoreTitle();
            }
            if ($this->getProduct()->getStoreId() && $priceWebsiteScope) {
                $tmpLinkItem['website_price'] = $item->getWebsitePrice();
            }
            $linkArr[] = new \Maho\DataObject($tmpLinkItem);
        }
        return $linkArr;
    }

    /**
     * Return formatted price with two digits after decimal point
     *
     * @param float $value
     * @return string
     */
    public function getPriceValue($value)
    {
        return number_format($value ?? 0, 2, null, '');
    }

    /**
     * Retrieve max downloads value from config
     *
     * @return int
     */
    public function getConfigMaxDownloads()
    {
        return Mage::getStoreConfigAsInt(Mage_Downloadable_Model_Link::XML_PATH_DEFAULT_DOWNLOADS_NUMBER);
    }

    /**
     * Prepare block Layout
     */
    #[\Override]
    protected function _prepareLayout()
    {
        parent::_prepareLayout();
        $this->setChild(
            'upload_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')->addData([
                'id'      => '',
                'label'   => Mage::helper('adminhtml')->__('Upload Files'),
                'type'    => 'button',
                'onclick' => 'Downloadable.massUploadByType(\'links\');Downloadable.massUploadByType(\'linkssample\')',
            ]),
        );
        $this->_addElementIdsMapping([
            'container' => $this->getHtmlId() . '-new',
            'delete'    => $this->getHtmlId() . '-delete',
        ]);
        return $this;
    }

    public function getUploadButtonHtml(): string
    {
        return $this->getChild('upload_button')->toHtml();
    }

    public function getConfigJson(string $type = 'links'): string
    {
        $this->getUploaderConfig()
            ->setFileParameterName($type)
            ->setTarget(
                Mage::getModel('adminhtml/url')
                    ->getUrl('*/downloadable_file/upload', ['type' => $type, '_secure' => true]),
            );
        $this->getMiscConfig()
            ->setReplaceBrowseWithRemove();

        return Mage::helper('core')->jsonEncode(parent::getJsonConfig());
    }

    #[\Override]
    public function getBrowseButtonHtml(string $type = ''): string
    {
        return $this->getChild('browse_button')
            ->setId("downloadable_link_{{id}}_{$type}file-browse")
            ->toHtml();
    }

    #[\Override]
    public function getDeleteButtonHtml(string $type = ''): string
    {
        return $this->getChild('delete_button')
            ->setLabel('&times;')
            ->setId("downloadable_link_{{id}}_{$type}file-delete")
            ->setStyle('display:none')
            ->toHtml();
    }

    public function setCanEditPrice(?bool $value = true): static
    {
        return $this->setData('can_edit_price', $value);
    }

    public function getCanReadPrice(): ?bool
    {
        $value = $this->getData('can_read_price');
        return $value === null ? null : (bool) $value;
    }

    public function setCanReadPrice(?bool $value = true): static
    {
        return $this->setData('can_read_price', $value);
    }
}
