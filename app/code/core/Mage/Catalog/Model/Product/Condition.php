<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * Class Mage_Catalog_Model_Product_Condition
 *
 * @package    Mage_Catalog
 */
class Mage_Catalog_Model_Product_Condition extends \Maho\DataObject implements Mage_Catalog_Model_Product_Condition_Interface
{
    /**
     * @param Mage_Catalog_Model_Resource_Product_Collection $collection
     * @return $this
     */
    #[\Override]
    public function applyToCollection($collection): static
    {
        if ($this->getTable() && $this->getPkFieldName()) {
            $collection->joinTable(
                $this->getTable(),
                $this->getPkFieldName() . '=entity_id',
                ['affected_product_id' => $this->getPkFieldName()],
            );
        }
        return $this;
    }

    /**
     * @param Maho\Db\Adapter\AdapterInterface|false $dbAdapter
     */
    #[\Override]
    public function getIdsSelect($dbAdapter): \Maho\Db\Select|string
    {
        if ($this->getTable() && $this->getPkFieldName()) {
            return $dbAdapter->select()
                ->from($this->getTable(), $this->getPkFieldName());
        }
        return '';
    }

    public function getPkFieldName(): ?string
    {
        $value = $this->getData('pk_field_name');
        return $value === null ? null : (string) $value;
    }

    public function setPkFieldName(?string $value): static
    {
        return $this->setData('pk_field_name', $value);
    }

    public function getTable(): ?string
    {
        $value = $this->getData('table');
        return $value === null ? null : (string) $value;
    }

    public function setTable(?string $value): static
    {
        return $this->setData('table', $value);
    }

}
