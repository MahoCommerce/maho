<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Dataflow
 */

declare(strict_types=1);

abstract class Mage_Dataflow_Model_Batch_Abstract extends Mage_Core_Model_Abstract
{
    /**
     * @throws \RuntimeException
     */
    #[\Override]
    public function getResource(): Mage_Dataflow_Model_Resource_Batch_Abstract
    {
        $resource = parent::getResource();
        if (!$resource instanceof Mage_Dataflow_Model_Resource_Batch_Abstract) {
            throw new \RuntimeException('The resource model of a batch must extend Mage_Dataflow_Model_Resource_Batch_Abstract.');
        }
        return $resource;
    }

    /**
     * Set batch data
     * automatic convert to serialize data
     *
     * @param array<string, mixed> $data
     */
    public function setBatchData(array $data): static
    {
        if ('"libiconv"' == ICONV_IMPL) {
            foreach ($data as &$value) {
                if (is_scalar($value) || $value === null) {
                    $value = iconv('utf-8', 'utf-8//IGNORE', (string) $value);
                }
            }
        }

        $this->setData('batch_data', serialize($data));

        return $this;
    }

    /**
     * Retrieve batch data
     * return unserialize data
     *
     * @return array<string, mixed>
     */
    public function getBatchData(): array
    {
        $data = unserialize((string) $this->_data['batch_data'], ['allowed_classes' => false]);
        return is_array($data) ? $data : [];
    }

    /**
     * @return list<int>
     */
    public function getIdCollection(?int $batchId = null): array
    {
        if (!is_null($batchId)) {
            $this->setBatchId($batchId);
        }
        return $this->getResource()->getIdCollection($this);
    }

    public function deleteCollection(?int $batchId = null): Mage_Dataflow_Model_Resource_Batch_Abstract
    {
        if (!is_null($batchId)) {
            $this->setBatchId($batchId);
        }
        return $this->getResource()->deleteCollection($this);
    }
}
