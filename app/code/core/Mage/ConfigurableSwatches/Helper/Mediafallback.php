<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_ConfigurableSwatches
 */

declare(strict_types=1);

/**
 * The images that the swatches of a configurable product swap in, with these keys. An empty array when the product
 * has no media gallery.
 * - option_labels: by option label, the images of the configurable product for the label and the IDs of the children
 *   that have the label. The IDs keep the type of getId(), see LabelMapping of Mage_Catalog_Model_Product.
 * - option_products: the IDs of the children of each option, by option ID
 * - small_image, base_image: the image of each child and of the configurable product, by product ID
 * @phpstan-type ImagesFallback array{}|array{option_labels: array<int|string, array{configurable_product: array{small_image: string|false|null, base_image: string|false|null}, products: list<int|string>}>, option_products: array<int, list<int>>, small_image: array<int, string>, base_image: array<int, string>}
 */
class Mage_ConfigurableSwatches_Helper_Mediafallback extends Mage_Core_Helper_Abstract
{
    public const string MEDIA_GALLERY_ATTRIBUTE_CODE = 'media_gallery';

    #[\Override]
    protected ?string $_moduleName = 'Mage_ConfigurableSwatches';

    /**
     * Set child_attribute_label_mapping on products with attribute label -> product mapping,
     * and child_option_product_mapping with option ID -> product mapping
     * Depends on following product data:
     * - product must have children products attached
     *
     * @param array<int, Mage_Catalog_Model_Product> $parentProducts
     */
    public function attachProductChildrenAttributeMapping(array $parentProducts, int $storeId, bool $onlyListAttributes = false): void
    {
        $listAttributeIds = Mage::helper('configurableswatches/productlist')->getSwatchAttributeIds();
        $swatchAttributeIds = $listAttributeIds;
        if (!$onlyListAttributes) {
            $swatchAttributeIds = array_merge(Mage::helper('configurableswatches')->getSwatchAttributeIds(), $swatchAttributeIds);
        }
        if (empty($swatchAttributeIds)) {
            return;
        }

        $parentProductIds = [];
        /** @var Mage_Catalog_Model_Product $parentProduct */
        foreach ($parentProducts as $parentProduct) {
            $parentProductIds[] = (int) $parentProduct->getId();
        }

        $configAttributes = Mage::getResourceModel('configurableswatches/catalog_product_attribute_super_collection')
            ->addParentProductsFilter($parentProductIds)
            ->attachEavAttributes()
            ->addFieldToFilter('eav_attributes.attribute_id', ['in' => $swatchAttributeIds])
            ->setStoreId($storeId)
            ->setOrder('main_table.position', Maho\Data\Collection::SORT_ORDER_ASC)
            ->setOrder('main_table.product_super_attribute_id', Maho\Data\Collection::SORT_ORDER_ASC)
        ;

        $optionLabels = [];
        $productListAttributes = [];
        foreach ($configAttributes as $attribute) {
            $optionLabels += $attribute->getOptionLabels();
            if (in_array((int) $attribute->getAttributeId(), $listAttributeIds, true)) {
                $productListAttributes[(int) $attribute->getProductId()][(int) $attribute->getAttributeId()] = true;
            }
        }

        // normalize to all lower case before we start using them
        $optionLabels = array_map(fn(array $value): array => array_map(Mage_ConfigurableSwatches_Helper_Data::normalizeKey(...), $value), $optionLabels);

        foreach ($parentProducts as $parentProduct) {
            $mapping = [];
            $optionProducts = [];
            $listSwatchValues = [];
            $listSwatchStockValues = [];

            /** @var Mage_Catalog_Model_Product_Type_Configurable_Attribute $attribute */
            foreach ($configAttributes as $attribute) {
                /** @var Mage_Catalog_Model_Product $childProduct */
                if (!is_array($parentProduct->getChildrenProducts())) {
                    continue;
                }

                foreach ($parentProduct->getChildrenProducts() as $childProduct) {
                    // product has no value for attribute or not available, we can't process it
                    $isInStock = $childProduct->getStockItem()->getIsInStock();
                    if (!$isInStock && !Mage::helper('cataloginventory')->isShowOutOfStock()) {
                        continue;
                    }
                    $optionId = $childProduct->getData($attribute->getAttributeCode());

                    // if we don't have a default label, skip it
                    if (!is_scalar($optionId) || !isset($optionLabels[$optionId][0])) {
                        continue;
                    }

                    // using default value as key unless store-specific label is present
                    $optionLabel = $optionLabels[$optionId][$storeId] ?? $optionLabels[$optionId][0];

                    // initialize arrays if not present
                    $mapping[$optionLabel] ??= [
                        'product_ids' => [],
                    ];
                    $mapping[$optionLabel]['product_ids'][] = $childProduct->getId();
                    $mapping[$optionLabel]['label'] = $optionLabel;
                    $mapping[$optionLabel]['default_label'] = $optionLabels[$optionId][0];
                    $mapping[$optionLabel]['labels'] = $optionLabels[$optionId];
                    $optionProducts[(int) $optionId][] = (int) $childProduct->getId();

                    $attributeId = (int) $attribute->getAttributeId();
                    if (isset($productListAttributes[(int) $parentProduct->getId()][$attributeId])
                        && !in_array($mapping[$optionLabel]['label'], $listSwatchValues[$attributeId] ?? [], true)
                    ) {
                        $listSwatchValues[$attributeId][$optionId]      = $mapping[$optionLabel]['label'];
                        $listSwatchStockValues[$attributeId][$optionId] = $isInStock;
                    }
                } // end looping child products
            } // end looping attributes

            foreach (array_keys($mapping) as $key) {
                $mapping[$key]['product_ids'] = array_values(array_unique($mapping[$key]['product_ids']));
            }
            $optionProducts = array_map(fn(array $ids): array => array_values(array_unique($ids)), $optionProducts);

            $listAttributeId = $this->_getListSwatchAttributeId(
                array_keys($productListAttributes[(int) $parentProduct->getId()] ?? []),
                $listSwatchValues,
            );
            $listValues = [];
            $listStockValues = [];
            if ($listAttributeId !== null) {
                $listValues = array_replace(
                    array_intersect_key($optionLabels, $listSwatchValues[$listAttributeId]),
                    $listSwatchValues[$listAttributeId],
                );
                $listStockValues = $listSwatchStockValues[$listAttributeId];
            }
            $parentProduct->setChildAttributeLabelMapping($mapping)
                ->setChildOptionProductMapping($optionProducts)
                ->setListSwatchAttrId($listAttributeId)
                ->setListSwatchAttrValues($listValues)
                ->setListSwatchAttrStockValues($listStockValues);
        } // end looping parent products
    }

    /**
     * Get the attribute that gives the swatches of one product in the listing: the first one on
     * the Associated Products tab with two values or more, else the first one with a value.
     *
     * @param list<int> $attributeIds listing attributes of the product, in the order of the Associated Products tab
     * @param array<int, array<int|string, string>> $values swatch values of each listing attribute
     */
    protected function _getListSwatchAttributeId(array $attributeIds, array $values): ?int
    {
        $fallback = null;
        foreach ($attributeIds as $attributeId) {
            $count = count($values[$attributeId] ?? []);
            if ($count > 1) {
                return $attributeId;
            }
            if ($count === 1) {
                $fallback ??= $attributeId;
            }
        }
        return $fallback;
    }

    /**
     * For given product, get configurable images fallback array
     * Depends on following data available on product:
     * - product must have child attribute label mapping attached
     * - product must have media gallery attached which attaches and differentiates local images and child images
     * - product must have child products attached
     *
     * @param list<string> $imageTypes - image types to select for child products
     * @param bool $keepFrame not used since 26.11, the theme sets the fit
     * @return ImagesFallback
     */
    public function getConfigurableImagesFallbackArray(
        Mage_Catalog_Model_Product $product,
        array $imageTypes,
        bool $keepFrame = false,
    ): array {
        if (!$product->hasConfigurableImagesFallbackArray()) {
            $mapping = $product->getChildAttributeLabelMapping() ?? [];
            $mediaGallery = $product->getMediaGallery();
            if (!isset($mediaGallery['images'])) {
                return []; //nothing to do here
            }

            // ensure we only attempt to process valid image types we know about
            $imageTypes = array_intersect(['image', Mage_ConfigurableSwatches_Helper_Productimg::MEDIA_IMAGE_TYPE_SMALL], $imageTypes);

            $imagesByLabel = [];
            $imageHaystack = array_map(fn(array $value): string => Mage_ConfigurableSwatches_Helper_Data::normalizeKey($value['label']), $mediaGallery['images']);

            // load images from the configurable product for swapping
            foreach ($mapping as $map) {
                $imagePath = null;

                //search by store-specific label and then default label if nothing is found
                $imageKey = array_search($map['label'], $imageHaystack, true);
                if ($imageKey === false) {
                    $imageKey = array_search($map['default_label'], $imageHaystack, true);
                }

                //assign proper image file if found
                if ($imageKey !== false) {
                    $imagePath = $mediaGallery['images'][$imageKey]['file'];
                }

                $imagesByLabel[$map['label']] = [
                    'configurable_product' => [
                        Mage_ConfigurableSwatches_Helper_Productimg::MEDIA_IMAGE_TYPE_SMALL => null,
                        Mage_ConfigurableSwatches_Helper_Productimg::MEDIA_IMAGE_TYPE_BASE => null,
                    ],
                    'products' => $map['product_ids'],
                ];

                if ($imagePath) {
                    $imagesByLabel[$map['label']]['configurable_product']
                        [Mage_ConfigurableSwatches_Helper_Productimg::MEDIA_IMAGE_TYPE_SMALL]
                            = $this->_resizeProductImage($product, Mage_ConfigurableSwatches_Helper_Productimg::MEDIA_IMAGE_TYPE_SMALL, $keepFrame, $imagePath);

                    $imagesByLabel[$map['label']]['configurable_product']
                        [Mage_ConfigurableSwatches_Helper_Productimg::MEDIA_IMAGE_TYPE_BASE]
                            = $this->_resizeProductImage($product, 'image', $keepFrame, $imagePath);
                }
            }

            $imagesByType = [
                'image' => [],
                Mage_ConfigurableSwatches_Helper_Productimg::MEDIA_IMAGE_TYPE_SMALL => [],
            ];

            // iterate image types to build image array, normally one type is passed in at a time, but could be two
            foreach ($imageTypes as $imageType) {
                // load image from the configurable product's children for swapping
                /** @var Mage_Catalog_Model_Product $childProduct */
                if ($product->hasChildrenProducts()) {
                    foreach ($product->getChildrenProducts() as $childProduct) {
                        $image = $this->_resizeProductImage($childProduct, $imageType, $keepFrame);
                        if (!$image) {
                            $image = $this->_resizeProductImage($childProduct, 'image', $keepFrame);
                        }

                        if ($image) {
                            $imagesByType[$imageType][$childProduct->getId()] = $image;
                        }
                    }
                }

                // load image from configurable product for swapping fallback
                if ($image = $this->_resizeProductImage($product, $imageType, $keepFrame, null, true)) {
                    $imagesByType[$imageType][$product->getId()] = $image;
                }
            }

            $array = [
                'option_labels' => $imagesByLabel,
                'option_products' => $product->getChildOptionProductMapping() ?? [],
                Mage_ConfigurableSwatches_Helper_Productimg::MEDIA_IMAGE_TYPE_SMALL => $imagesByType[Mage_ConfigurableSwatches_Helper_Productimg::MEDIA_IMAGE_TYPE_SMALL],
                Mage_ConfigurableSwatches_Helper_Productimg::MEDIA_IMAGE_TYPE_BASE => $imagesByType['image'],
            ];

            $product->setConfigurableImagesFallbackArray($array);
        }

        return $product->getConfigurableImagesFallbackArray() ?? [];
    }

    /**
     * The URL of the image of the product, or of $image when it is given, for the fallback. The
     * small type is the 2x file of the listing slot, any other type the 2x file of the gallery slot.
     *
     * @param string $type MEDIA_IMAGE_TYPE_SMALL, or image
     * @param bool $keepFrame not used since 26.11, the theme sets the fit
     */
    protected function _resizeProductImage(Mage_Catalog_Model_Product $product, string $type, bool $keepFrame, ?string $image = null, bool $placeholder = false): string|false
    {
        $hasImage = $product->getImage() && $product->getImage() !== 'no_selection';
        if ($image == 'no_selection') {
            $image = null;
        }
        if ($hasImage || $placeholder || $image) {
            $slot = $type === Mage_ConfigurableSwatches_Helper_Productimg::MEDIA_IMAGE_TYPE_SMALL ? 'listing' : 'gallery';
            $width = Mage::getSingleton('core/image_config')->getSlotWidth($slot, (int) Mage::app()->getStore()->getId(), Mage_Catalog_Model_Product_Image_Provider::ENTITY) ?? 0;
            return (string) Mage::helper('catalog/image')->init($product, 'image', $image)->resize(2 * $width);
        }
        return false;
    }

    /**
     * Groups media gallery images by local images and child images
     */
    public function groupMediaGalleryImages(Mage_Catalog_Model_Product $product): void
    {
        $mediaGallery = $product->getMediaGallery();

        if (empty($mediaGallery['images'])) {
            return; //nothing to do here
        }

        $newMediaGalleryImages = [];
        $configurableImages = [];
        $productId = $product->getId();

        foreach ($mediaGallery['images'] as $mediaGalleryImage) {
            if ($mediaGalleryImage['product_id'] == $productId) {
                $newMediaGalleryImages[] = $mediaGalleryImage;
            } else {
                $configurableImages[] = $mediaGalleryImage;
            }
        }

        $mediaGallery['images'] = $newMediaGalleryImages;
        $mediaGallery['configurable_images'] = $configurableImages;

        $product->setMediaGallery($mediaGallery); //reset product media images based on new grouping
    }

    /**
     * For given product set, attach media_gallery attribute values.
     *
     * @param array<int, Mage_Catalog_Model_Product> $products
     */
    public function attachGallerySetToCollection(array $products, int $storeId): void
    {
        $productIds = [];
        /** @var Mage_Catalog_Model_Product $product */
        foreach ($products as $product) {
            $productIds[] = $product->getId();
            if (!is_array($product->getChildrenProducts())) {
                continue;
            }
            foreach ($product->getChildrenProducts() as $childProduct) {
                $productIds[] = $childProduct->getId();
            }
        }

        $attrCode = self::MEDIA_GALLERY_ATTRIBUTE_CODE;

        /** @var Mage_Catalog_Model_Resource_Product_Attribute_Backend_Media $resourceModel */
        $resourceModel = Mage::getResourceModel('catalog/product_attribute_backend_media');

        $images = $resourceModel->loadGallerySet($productIds, $storeId);

        $relationship = [];
        foreach ($products as $product) {
            $productId = $product->getId();
            $relationship[$productId] = $productId;

            if (!is_array($product->getChildrenProducts())) {
                continue;
            }

            foreach ($product->getChildrenProducts() as $childProduct) {
                $relationship[$childProduct->getId()] = $productId;
            }
        }

        foreach ($images as $image) {
            $realProductId = $relationship[$image['product_id']];
            $product = $products[$realProductId];

            $image['label'] ??= $image['label_default'];
            $image['position'] ??= $image['position_default'];
            $image['disabled'] ??= $image['disabled_default'];

            $value = $product->getData($attrCode);
            if (!$value) {
                $value = [
                    'images' => [],
                    'value' => [],
                ];
            }

            $value['images'][] = $image;

            $product->setData($attrCode, $value);
        }
    }

    /**
     * Determines which product attributes should be selected
     * when children products are attached to parent products
     *
     * @return list<string>
     */
    protected function _getChildrenProductsAttributes(): array
    {
        $attributes = ['image', 'image_label'];
        foreach (Mage::helper('configurableswatches/productlist')->getSwatchAttributeIds() as $attributeId) {
            $attribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, $attributeId);
            if ($attribute && $attribute->getAttributeCode()) {
                $attributes[] = $attribute->getAttributeCode();
            }
        }
        return $attributes;
    }

    /**
     * Attaches children product to each product via
     * ->setChildrenProducts()
     *
     * @param array<int, Mage_Catalog_Model_Product> $products
     */
    public function attachChildrenProducts(array $products, int $storeId): void
    {
        $productIds = [];
        foreach ($products as $product) {
            $productIds[] = (int) $product->getId();
        }

        $collection = Mage::getResourceModel(
            'configurableswatches/catalog_product_type_configurable_product_collection',
        );

        $collection->setFlag('product_children', true)
            ->setFlag('require_stock_items', true)
            ->addStoreFilter($storeId)
            ->addAttributeToSelect($this->_getChildrenProductsAttributes());
        $collection->addProductSetFilter($productIds);

        $collection->load();

        $mapping = [];
        /** @var Mage_Catalog_Model_Product $childProduct */
        foreach ($collection as $childProduct) {
            foreach ($childProduct->getParentIds() as $parentId) {
                $mapping[$parentId] ??= [];
                $mapping[$parentId][] = $childProduct;
            }
        }

        foreach ($mapping as $parentId => $childrenProducts) {
            $products[$parentId]->setChildrenProducts($childrenProducts);
        }
    }
}
