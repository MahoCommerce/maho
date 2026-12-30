<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

namespace Mage\Catalog\Api;

/**
 * Finds the value that a field without a value gets in an API write of a product or a category: the value of a new
 * record, or, in a store view, the value of all store views.
 */
final class StoreScopeWrite
{
    /**
     * Give each attribute of $codes the value of a new record. In a store view, an attribute that can have a value for
     * each store view shows the default value again. Each other attribute gets its value of $defaults, or the default
     * value of the attribute.
     *
     * @param list<string> $codes
     * @param array<string, mixed> $defaults
     * @return array{array<string, mixed>, list<string>} the values to write by code, and the codes for useDefault()
     */
    public static function resetValues(\Mage_Catalog_Model_Abstract $model, array $codes, array $defaults): array
    {
        $values = [];
        $useDefault = [];
        foreach ($codes as $code) {
            $attribute = self::attribute($model, $code);
            if ($attribute === null) {
                continue;
            }
            if (self::hasStoreViewValue($model, $attribute)) {
                $useDefault[] = $code;
                continue;
            }
            $default = (string) $attribute->getDefaultValue();
            $values[$code] = $defaults[$code] ?? ($default === '' ? null : $default);
        }
        return [$values, $useDefault];
    }

    /**
     * Return the entries of $values that are null and whose attribute has a value to go back to: a default value, or
     * the value of all store views in a store view. Another null is an empty value, which a required attribute refuses.
     *
     * @param array<string, mixed> $values
     * @return array<string, null>
     */
    public static function resettableNulls(\Mage_Catalog_Model_Abstract $model, array $values): array
    {
        return array_filter($values, static function (mixed $value, string $code) use ($model): bool {
            $attribute = $value === null ? self::attribute($model, $code) : null;
            return $attribute !== null && (self::hasStoreViewValue($model, $attribute) || (string) $attribute->getDefaultValue() !== '');
        }, ARRAY_FILTER_USE_BOTH);
    }

    private static function attribute(\Mage_Catalog_Model_Abstract $model, string $code): ?\Mage_Catalog_Model_Resource_Eav_Attribute
    {
        $resource = $model->getResource();
        assert($resource instanceof \Mage_Catalog_Model_Resource_Abstract);
        $attribute = $resource->getAttribute($code);
        return $attribute instanceof \Mage_Catalog_Model_Resource_Eav_Attribute && $attribute->getId() ? $attribute : null;
    }

    /** Whether $model has a store view and $attribute can have a value for each store view. */
    private static function hasStoreViewValue(\Mage_Catalog_Model_Abstract $model, \Mage_Catalog_Model_Resource_Eav_Attribute $attribute): bool
    {
        return (int) $model->getStoreId() !== \Mage_Core_Model_App::ADMIN_STORE_ID
            && !$attribute->isScopeGlobal()
            && !$attribute->getBackend()->isStatic();
    }
}
