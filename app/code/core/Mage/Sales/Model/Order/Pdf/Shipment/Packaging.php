<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2018-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

/**
 * @extends Mage_Sales_Model_Order_Pdf_Abstract<Mage_Sales_Model_Order_Shipment>
 */
class Mage_Sales_Model_Order_Pdf_Shipment_Packaging extends Mage_Sales_Model_Order_Pdf_Abstract
{
    protected int $y = 800;

    /**
     * Get layout handle for this PDF type
     *
     * @return string
     */
    #[\Override]
    protected function _getLayoutHandle()
    {
        return 'sales_pdf_shipment_packaging';
    }

    /**
     * Get block name in layout
     *
     * @return string
     */
    #[\Override]
    protected function _getBlockName()
    {
        return 'sales.pdf.shipment.packaging';
    }

    /**
     * Get block class name for direct instantiation
     */
    #[\Override]
    protected function _getBlockClass(): string
    {
        return 'Mage_Sales_Block_Order_Pdf_Shipment_Packaging';
    }

    /**
     * Format pdf file
     *
     * @param array<Mage_Sales_Model_Order_Shipment>|\Maho\Data\Collection<Mage_Sales_Model_Order_Shipment> $shipments Array or collection of shipments
     */
    #[\Override]
    public function getPdf(array|\Maho\Data\Collection $shipments = []): string
    {
        // Handle collections
        if ($shipments instanceof \Maho\Data\Collection) {
            $shipments = $shipments->getItems();
        }

        if (empty($shipments)) {
            return '';
        }

        $html = $this->_renderDocumentsHtml($shipments);
        $pdf = $this->generatePdf($html);
        return $pdf;
    }

    /**
     * @param mixed $page
     * @return $this
     */
    #[\Deprecated(message: 'No longer used with HTML/CSS approach')]
    protected function _drawHeaderBlock($page = null): self
    {
        // Legacy method - no longer used with HTML/CSS approach
        return $this;
    }

    /**
     * @param mixed $page
     * @return $this
     */
    #[\Deprecated(message: 'No longer used with HTML/CSS approach')]
    protected function _drawPackageBlock($page = null): self
    {
        // Legacy method - no longer used with HTML/CSS approach
        return $this;
    }

    /**
     * Set packaging block for custom packaging data
     *
     * @return $this
     */
    public function setPackageShippingBlock(mixed $block): self
    {
        $this->setData('package_shipping_block', $block);
        return $this;
    }

    /**
     * Get packaging block
     */
    public function getPackageShippingBlock(): mixed
    {
        return $this->getData('package_shipping_block');
    }
}
