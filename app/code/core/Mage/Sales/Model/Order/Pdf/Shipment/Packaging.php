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
     */
    #[\Override]
    protected function _getLayoutHandle(): string
    {
        return 'sales_pdf_shipment_packaging';
    }

    /**
     * Get block name in layout
     */
    #[\Override]
    protected function _getBlockName(): string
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
     * @return $this
     */
    #[\Deprecated(message: 'No longer used with HTML/CSS approach')]
    protected function _drawHeaderBlock(mixed $page = null): self
    {
        // Legacy method - no longer used with HTML/CSS approach
        return $this;
    }

    /**
     * @return $this
     */
    #[\Deprecated(message: 'No longer used with HTML/CSS approach')]
    protected function _drawPackageBlock(mixed $page = null): self
    {
        // Legacy method - no longer used with HTML/CSS approach
        return $this;
    }

    /**
     * Set packaging block for custom packaging data
     *
     * @return $this
     */
    public function setPackageShippingBlock(Mage_Core_Block_Abstract $block): self
    {
        $this->setData('package_shipping_block', $block);
        return $this;
    }

    /**
     * Get packaging block
     */
    public function getPackageShippingBlock(): ?Mage_Core_Block_Abstract
    {
        $block = $this->getData('package_shipping_block');
        return $block instanceof Mage_Core_Block_Abstract ? $block : null;
    }
}
