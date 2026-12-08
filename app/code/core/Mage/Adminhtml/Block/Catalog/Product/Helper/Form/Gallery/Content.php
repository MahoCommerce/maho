<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Catalog_Product_Helper_Form_Gallery_Content extends Mage_Adminhtml_Block_Widget
{
    /**
     * Type of uploader block
     */
    protected string $_uploaderType = 'adminhtml/uploader_multiple';

    public function __construct()
    {
        parent::__construct();
        $this->setTemplate('catalog/product/helper/gallery.phtml');
    }

    #[\Override]
    protected function _prepareLayout(): static
    {
        $this->setChild(
            'uploader',
            $this->getLayout()->createBlock($this->_uploaderType),
        );

        $this->getUploader()->getUploaderConfig()
            ->setFileParameterName('image')
            ->setTarget(Mage::getModel('adminhtml/url')->getUrl(
                '*/catalog_product_gallery/upload',
                ['_query' => false],
            ));

        $maxDimension = Mage::getStoreConfig(Mage_Catalog_Helper_Image::XML_NODE_PRODUCT_MAX_DIMENSION);
        $this->getUploader()->getMiscConfig()
            ->setAutoUpload()
            ->setDropZoneNote(Mage::helper('catalog')->__('Max %s x %s pixels', $maxDimension, $maxDimension));

        $browseConfig = $this->getUploader()->getButtonConfig();
        $browseConfig
            ->setAttributes([
                'accept' => $browseConfig->getMimeTypesByExtensions(\Maho\Io\File::ALLOWED_IMAGES_EXTENSIONS),
            ]);

        Mage::dispatchEvent('catalog_product_gallery_prepare_layout', ['block' => $this]);

        return parent::_prepareLayout();
    }

    /**
     * Retrieve uploader block
     */
    public function getUploader(): Mage_Adminhtml_Block_Uploader_Abstract
    {
        $uploader = $this->getChild('uploader');
        if (!$uploader instanceof Mage_Adminhtml_Block_Uploader_Abstract) {
            throw new \RuntimeException('The gallery block has no uploader child block.');
        }
        return $uploader;
    }

    /**
     * Retrieve uploader block html
     */
    public function getUploaderHtml(): string
    {
        return $this->getChildHtml('uploader');
    }

    public function getJsObjectName(): string
    {
        return $this->getHtmlId() . 'JsObject';
    }

    public function getAddImagesButton(): string
    {
        return $this->getButtonHtml(
            Mage::helper('catalog')->__('Add New Images'),
            $this->getJsObjectName() . '.showUploader()',
            'add',
            $this->getHtmlId() . '_add_images_button',
        );
    }

    public function getImagesJson(): string
    {
        if (is_array($this->getElement()->getValue())) {
            $value = $this->getElement()->getValue();
            if (count($value['images']) > 0) {
                // The admin store has no resized files, so the thumbnail comes from a store view
                $product = $this->getElement()->getDataObject();
                $storeId = (int) ($product?->getStoreId() ?: Mage::app()->getDefaultStoreView()?->getId());
                foreach ($value['images'] as &$image) {
                    $image['url'] = Mage::getSingleton('catalog/product_media_config')
                                        ->getMediaUrl($image['file']);
                    // The smallest stored width for 64px at a scale factor of 2
                    $image['thumbnail_url'] = Mage::helper('core/image')
                        ->init(Mage_Catalog_Model_Product_Image_Provider::ENTITY, $image['file'], $storeId)
                        ?->getUrl(128);
                }
                return Mage::helper('core')->jsonEncode($value['images']);
            }
        }
        return '[]';
    }

    public function getImagesValuesJson(): string
    {
        $values = [];
        foreach ($this->getMediaAttributes() as $attribute) {
            $attributeCode = $attribute->getAttributeCode();
            $values[$attributeCode] = $this->getElement()->getDataObject()->getData($attributeCode);
        }
        return Mage::helper('core')->jsonEncode($values);
    }

    /**
     * @return array<string, array{label: string, name: string, scope: string, field: string}> the image roles of the product, such as image and thumbnail, by attribute code
     */
    public function getImageTypes(): array
    {
        $imageTypes = [];
        foreach ($this->getMediaAttributes() as $attribute) {
            $name = (string) $attribute->getFrontend()->getLabel();
            $scope = Mage::helper('catalog')->__($this->getElement()->getScopeLabel($attribute));
            $imageTypes[$attribute->getAttributeCode()] = [
                'label' => $name . ' ' . $scope,
                'name'  => $name,
                'scope' => trim(strip_tags($scope)),
                'field' => $this->getElement()->getAttributeFieldName($attribute),
            ];
        }
        return $imageTypes;
    }

    public function hasUseDefault(): bool
    {
        return array_any($this->getMediaAttributes(), fn(\Mage_Catalog_Model_Resource_Eav_Attribute $attribute): bool => $this->getElement()->canDisplayUseDefault($attribute));
    }

    /**
     * @return array<string, Mage_Catalog_Model_Resource_Eav_Attribute>
     */
    public function getMediaAttributes(): array
    {
        return $this->getElement()->getDataObject()->getMediaAttributes();
    }

    public function getImageTypesJson(): string
    {
        return Mage::helper('core')->jsonEncode($this->getImageTypes());
    }
}
