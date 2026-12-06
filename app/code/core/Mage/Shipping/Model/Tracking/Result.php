<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Shipping
 */

class Mage_Shipping_Model_Tracking_Result
{
    /**
     * @var list<Mage_Shipping_Model_Tracking_Result_Abstract>
     */
    protected array $_trackings = [];
    protected ?string $_error = null;

    /**
     * Reset tracking
     * @return $this
     */
    public function reset(): static
    {
        $this->_trackings = [];
        return $this;
    }

    /**
     * @param string $error
     */
    public function setError($error): void
    {
        $this->_error = $error;
    }

    /**
     * @return string
     */
    public function getError(): ?string
    {
        return $this->_error;
    }

    /**
     * Add a tracking to the result
     * @param Mage_Shipping_Model_Tracking_Result_Abstract|Mage_Shipping_Model_Tracking_Result $result
     * @return $this
     */
    public function append($result): static
    {
        if ($result instanceof Mage_Shipping_Model_Tracking_Result_Abstract) {
            $this->_trackings[] = $result;
        } elseif ($result instanceof Mage_Shipping_Model_Tracking_Result) {
            $trackings = $result->getAllTrackings();
            foreach ($trackings as $track) {
                $this->append($track);
            }
        }
        return $this;
    }

    /**
     * Return all trackings in the result
     *
     * @return list<Mage_Shipping_Model_Tracking_Result_Abstract>
     */
    public function getAllTrackings(): array
    {
        return $this->_trackings;
    }
}
