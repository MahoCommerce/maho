<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Downloadable
 */

declare(strict_types=1);

class Mage_Downloadable_Block_Adminhtml_Catalog_Product_Edit_Tab_Downloadable_Samples extends Mage_Adminhtml_Block_Uploader_Single
{
    /**
     * Class constructor
     */
    public function __construct()
    {
        parent::__construct();
        $this->setTemplate('downloadable/product/edit/downloadable/samples.phtml');
    }

    /**
     * Get model of the product that is being edited
     *
     * @return Mage_Catalog_Model_Product
     */
    public function getProduct(): ?Mage_Catalog_Model_Product
    {
        return Mage::registry('current_product');
    }

    /**
     * Check block is readonly
     *
     * @return bool
     */
    public function isReadonly(): ?bool
    {
        return $this->getProduct()->getDownloadableReadonly();
    }

    /**
     * Retrieve Add Button HTML
     */
    public function getAddButtonHtml(): string
    {
        $addButton = $this->getLayout()->createBlock('adminhtml/widget_button')
            ->setData([
                'label' => Mage::helper('downloadable')->__('Add'),
                'id' => 'add_sample_item',
                'aria_labelledby' => 'dt-samples',
                'class' => 'add',
            ]);
        return $addButton->toHtml();
    }

    /**
     * Retrieve samples array
     *
     * @return list<\Maho\DataObject>
     */
    public function getSampleData(): array
    {
        $samplesArr = [];
        /** @var Mage_Downloadable_Model_Product_Type $productType */
        $productType = $this->getProduct()->getTypeInstance(true);
        $samples = $productType->getSamples($this->getProduct());
        foreach ($samples as $item) {
            $tmpSampleItem = [
                'sample_id' => (int) $item->getId(),
                'title' => $this->escapeHtml($item->getTitle()),
                'sample_url' => $this->escapeHtml($item->getSampleUrl()),
                'sample_type' => $item->getSampleType(),
                'sort_order' => $item->getSortOrder(),
            ];
            $size = Mage::helper('downloadable/file')->getStoredFileSize(
                Mage_Downloadable_Model_Sample::getBaseStoragePath(),
                $item->getSampleFile(),
            );
            if ($size !== null) {
                $url = $this->getUrl('*/downloadable_product_edit/link', [
                    'id' => $item->getId(),
                    'type' => 'samples',
                    'resource_type' => Mage_Downloadable_Helper_Download::LINK_TYPE_FILE,
                    '_secure' => true,
                ]);
                $path = Mage::helper('downloadable/file')->getFileFromPathFile($item->getSampleFile());
                $tmpSampleItem['file_save'] = [[
                    'file' => $item->getSampleFile(),
                    'name' => "<a href=\"$url\">$path</a>",
                    'size' => $size,
                    'status' => 'old',
                ]];
            }
            if ($this->getProduct() && $item->getStoreTitle()) {
                $tmpSampleItem['store_title'] = $item->getStoreTitle();
            }
            $samplesArr[] = new \Maho\DataObject($tmpSampleItem);
        }

        return $samplesArr;
    }

    /**
     * Check exists defined samples title
     */
    public function getUsedDefault(): bool
    {
        return $this->getProduct()->getAttributeDefaultValue('samples_title') === false;
    }

    /**
     * Retrieve Default samples title
     *
     * @return string
     */
    public function getSamplesTitle(): ?string
    {
        return Mage::getStoreConfig(Mage_Downloadable_Model_Sample::XML_PATH_SAMPLES_TITLE);
    }

    /**
     * Prepare layout
     */
    #[\Override]
    protected function _prepareLayout(): static
    {
        parent::_prepareLayout();
        $this->setChild(
            'upload_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->addData([
                    'id'      => '',
                    'label'   => Mage::helper('adminhtml')->__('Upload Files'),
                    'type'    => 'button',
                    'onclick' => 'Downloadable.massUploadByType(\'samples\')',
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

    public function getConfigJson(): string
    {
        $this->getUploaderConfig()
            ->setFileParameterName('samples')
            ->setTarget(
                Mage::getModel('adminhtml/url')
                    ->getUrl('*/downloadable_file/upload', ['type' => 'samples', '_secure' => true]),
            );
        $this->getMiscConfig()
            ->setReplaceBrowseWithRemove();

        return Mage::helper('core')->jsonEncode(parent::getJsonConfig());
    }

    #[\Override]
    public function getBrowseButtonHtml(): string
    {
        return $this->getChild('browse_button')
            ->setId('downloadable_sample_{{id}}_file-browse')
            ->toHtml();
    }

    #[\Override]
    public function getDeleteButtonHtml(): string
    {
        return $this->getChild('delete_button')
            ->setLabel('&times;')
            ->setId('downloadable_sample_{{id}}_file-delete')
            ->setStyle('display:none')
            ->toHtml();
    }
}
