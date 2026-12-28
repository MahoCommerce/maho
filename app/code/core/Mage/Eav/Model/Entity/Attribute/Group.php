<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

/**
 * @method Mage_Eav_Model_Resource_Entity_Attribute_Group _getResource()
 * @method Mage_Eav_Model_Resource_Entity_Attribute_Group getResource()
 * @method Mage_Eav_Model_Resource_Entity_Attribute_Group_Collection getCollection()
 * @method Mage_Eav_Model_Resource_Entity_Attribute_Group_Collection getResourceCollection()
 */
class Mage_Eav_Model_Entity_Attribute_Group extends Mage_Core_Model_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('eav/entity_attribute_group');
    }

    /**
     * Checks if current attribute group exists
     */
    public function itemExists(): bool
    {
        return $this->_getResource()->itemExists($this);
    }

    /**
     * Return the plain text $name as the database holds it: with &, < and > as HTML entities, as the set editor
     * posts it. A name that already has these entities does not change, and any other entity becomes its character.
     */
    public static function encodeName(string $name): string
    {
        return htmlspecialchars(self::decodeName($name), ENT_NOQUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Return the saved name $name as plain text.
     */
    public static function decodeName(string $name): string
    {
        return html_entity_decode($name, ENT_QUOTES | ENT_HTML5);
    }

    /**
     * Return the values that the database can hold for $name. An earlier version saved the name of some groups
     * without the HTML entities.
     *
     * @return list<string>
     */
    public static function getSavedNames(string $name): array
    {
        return array_values(array_unique([self::encodeName($name), self::decodeName($name)]));
    }

    public function getAttributeGroupName(): ?string
    {
        $value = $this->getData('attribute_group_name');
        return $value === null ? null : (string) $value;
    }

    public function setAttributeGroupName(?string $value): static
    {
        return $this->setData('attribute_group_name', $value);
    }

    public function getAttributeSetId(): ?int
    {
        $value = $this->getData('attribute_set_id');
        return $value === null ? null : (int) $value;
    }

    public function setAttributeSetId(?int $value): static
    {
        return $this->setData('attribute_set_id', $value);
    }

    /**
     * @return list<Mage_Eav_Model_Entity_Attribute>|null
     */
    public function getAttributes(): ?array
    {
        return $this->getData('attributes');
    }

    /**
     * @param list<Mage_Eav_Model_Entity_Attribute>|null $value
     */
    public function setAttributes(?array $value): static
    {
        return $this->setData('attributes', $value);
    }

    public function getDefaultId(): ?int
    {
        $value = $this->getData('default_id');
        return $value === null ? null : (int) $value;
    }

    public function setDefaultId(?int $value): static
    {
        return $this->setData('default_id', $value);
    }

    /**
     * Return the labels of the group for each store view, by store id. A store view with no label
     * uses the group name.
     *
     * @return array<int, string>
     */
    public function getStoreLabels(): array
    {
        if (!$this->hasData('store_labels')) {
            $this->setData('store_labels', $this->getId() ? $this->_getResource()->getStoreLabels((int) $this->getId()) : []);
        }
        return $this->getData('store_labels');
    }

    /**
     * Set the labels of the group for each store view, by store id. The save replaces all labels.
     *
     * @param array<int, string>|null $value
     */
    public function setStoreLabels(?array $value): static
    {
        return $this->setData('store_labels', $value);
    }

    /**
     * Return the label of the group in $storeId as plain text, or the group name when the store
     * view has no label.
     */
    public function getStoreLabel(?int $storeId = null): string
    {
        $storeId ??= (int) Mage::app()->getStore()->getId();
        $label = $this->hasData('store_label') ? $this->getData('store_label') : ($this->getStoreLabels()[$storeId] ?? null);
        if ($label !== null && $label !== '') {
            return (string) $label;
        }
        return self::decodeName((string) $this->getAttributeGroupName());
    }

    public function getSortOrder(): ?int
    {
        $value = $this->getData('sort_order');
        return $value === null ? null : (int) $value;
    }

    public function setSortOrder(?int $value): static
    {
        return $this->setData('sort_order', $value);
    }

}
