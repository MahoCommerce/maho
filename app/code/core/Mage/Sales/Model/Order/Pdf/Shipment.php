<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

/**
 * @extends Mage_Sales_Model_Order_Pdf_Abstract<Mage_Sales_Model_Order_Shipment>
 */
class Mage_Sales_Model_Order_Pdf_Shipment extends Mage_Sales_Model_Order_Pdf_Abstract
{
    /**
     * Get layout handle for shipment PDF
     *
     * @return string
     */
    #[\Override]
    protected function _getLayoutHandle()
    {
        return 'sales_pdf_shipment';
    }

    /**
     * Get block name in layout
     *
     * @return string
     */
    #[\Override]
    protected function _getBlockName()
    {
        return 'sales.pdf.shipment';
    }

    /**
     * Get block class name for direct instantiation
     */
    #[\Override]
    protected function _getBlockClass(): string
    {
        return 'Mage_Sales_Block_Order_Pdf_Shipment';
    }

    /**
     * Return PDF document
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
}
