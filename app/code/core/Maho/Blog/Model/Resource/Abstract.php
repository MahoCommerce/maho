<?php

/**
 * Base class of the resource models of the blog entities.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Blog
 */

declare(strict_types=1);

abstract class Maho_Blog_Model_Resource_Abstract extends Mage_Eav_Model_Entity_Abstract
{
    /**
     * Only a new record takes the default value of an attribute. In a stored one, an attribute without a value is empty.
     *
     * @param list<\Maho\DataObject> $args
     */
    #[\Override]
    protected function _isCallableAttributeInstance(Mage_Eav_Model_Entity_Attribute_Abstract|Mage_Eav_Model_Entity_Attribute_Backend_Abstract|Mage_Eav_Model_Entity_Attribute_Frontend_Abstract|Mage_Eav_Model_Entity_Attribute_Source_Abstract $instance, string $method, array $args): bool
    {
        if ($method === 'beforeSave'
            && $instance instanceof Mage_Eav_Model_Entity_Attribute_Backend_Abstract
            && ($args[0] ?? null) instanceof \Maho\DataObject
            && $args[0]->getId()
            && !$args[0]->hasData($instance->getAttribute()->getAttributeCode())
        ) {
            return false;
        }
        return parent::_isCallableAttributeInstance($instance, $method, $args);
    }

    /**
     * The value tables have a unique key on (entity_id, attribute_id, store_id). Without store_id
     * in the row, SQLite and PostgreSQL do not find that key, so the update of a value fails.
     */
    #[\Override]
    protected function _saveAttribute(\Maho\DataObject $object, Mage_Eav_Model_Entity_Attribute_Abstract $attribute, mixed $value): static
    {
        parent::_saveAttribute($object, $attribute, $value);

        $table = $attribute->getBackend()->getTable();
        $row = array_key_last($this->_attributeValuesToSave[$table]);
        $this->_attributeValuesToSave[$table][$row]['store_id'] = Mage_Core_Model_App::ADMIN_STORE_ID;

        return $this;
    }
}
