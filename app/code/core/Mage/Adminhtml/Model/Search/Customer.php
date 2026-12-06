<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * Search Customer Model
 *
 * @package    Mage_Adminhtml
 *
 * @method bool hasLimit()
 * @method bool hasQuery()
 * @method bool hasStart()
 */
class Mage_Adminhtml_Model_Search_Customer extends \Maho\DataObject
{
    /**
     * Load search results
     *
     * @return $this
     */
    public function load(): static
    {
        $arr = [];

        if (!$this->hasStart() || !$this->hasLimit() || !$this->hasQuery()) {
            $this->setResults($arr);
            return $this;
        }
        $like = Mage::getResourceHelper('core')->addLikeEscape($this->getQuery(), ['position' => 'any']);
        $collection = Mage::getResourceModel('customer/customer_collection')
            ->addNameToSelect()
            ->joinAttribute('company', 'customer_address/company', 'default_billing', null, 'left')
            ->addAttributeToFilter([
                ['attribute' => 'firstname', 'like' => $like],
                ['attribute' => 'lastname', 'like' => $like],
                ['attribute' => 'email', 'like' => $like],
                ['attribute' => 'company', 'like' => $like],
            ])
            ->setPage($this->getStart(), $this->getLimit())
            ->load();

        foreach ($collection->getItems() as $customer) {
            $arr[] = [
                'id'            => 'customer/1/' . $customer->getId(),
                'type'          => Mage::helper('adminhtml')->__('Customer'),
                'name'          => $customer->getName(),
                'description'   => $customer->getCompany(),
                'url' => Mage::helper('adminhtml')->getUrl('*/customer/edit', ['id' => $customer->getId()]),
            ];
        }

        $this->setResults($arr);

        return $this;
    }

    public function getStart(): ?int
    {
        $value = $this->getData('start');
        return $value === null ? null : (int) $value;
    }

    public function getLimit(): ?int
    {
        $value = $this->getData('limit');
        return $value === null ? null : (int) $value;
    }

    public function getQuery(): ?string
    {
        $value = $this->getData('query');
        return $value === null ? null : (string) $value;
    }

    /**
     * @param list<array{id: string, type: string, name: string, description: ?string, url: string}>|null $value
     */
    public function setResults(?array $value): static
    {
        return $this->setData('results', $value);
    }

}
