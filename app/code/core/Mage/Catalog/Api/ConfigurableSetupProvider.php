<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

namespace Mage\Catalog\Api;

use ApiPlatform\Metadata\Operation;
use Mage_Catalog_Model_Product;
use Mage_Catalog_Model_Product_Type;
use Maho\ApiPlatform\Trait\ProductLoaderTrait;

final class ConfigurableSetupProvider extends \Maho\ApiPlatform\Provider
{
    use ProductLoaderTrait;

    /**
     * @return ConfigurableSetup[]
     */
    #[\Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $productId = (int) ($uriVariables['productId'] ?? 0);
        $product = $this->loadProductForRead($productId, Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE);
        return [$this->getSetup($product)];
    }

    public function getSetup(Mage_Catalog_Model_Product $product): ConfigurableSetup
    {
        $dto = new ConfigurableSetup();
        $dto->id = (int) $product->getId();

        /** @var \Mage_Catalog_Model_Product_Type_Configurable $typeInstance */
        $typeInstance = $product->getTypeInstance(true);

        // Get super attributes
        $configurableAttributes = $typeInstance->getConfigurableAttributesAsArray($product);
        $dto->superAttributes = array_map(
            fn(array $attr): string => $attr['attribute_code'],
            $configurableAttributes,
        );

        // Get child IDs
        $dto->childProductIds = array_map(
            intval(...),
            $typeInstance->getUsedProductIds($product),
        );

        return $dto;
    }
}
