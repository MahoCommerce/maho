<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * @phpstan-type ItemOption array{label: string, value: string|list<string>, print_value?: string, option_id?: int|string, option_type?: string, option_value?: string, custom_view?: bool}
 */
class Mage_Catalog_Helper_Product_Configuration extends Mage_Core_Helper_Abstract implements Mage_Catalog_Helper_Product_Configuration_Interface
{
    public const string XML_PATH_CONFIGURABLE_ALLOWED_TYPES = 'global/catalog/product/type/configurable/allow_product_types';

    #[\Override]
    protected ?string $_moduleName = 'Mage_Catalog';

    /**
     * Retrieves product configuration options
     *
     * @return list<ItemOption>
     */
    public function getCustomOptions(Mage_Catalog_Model_Product_Configuration_Item_Interface $item): array
    {
        $product = $item->getProduct();
        $options = [];
        $optionIds = $item->getOptionByCode('option_ids');
        if ($optionIds) {
            foreach (explode(',', (string) $optionIds->getValue()) as $optionId) {
                $option = $product->getOptionById($optionId);
                if ($option) {
                    $itemOption = $item->getOptionByCode('option_' . $option->getId());
                    $group = $option->groupFactory($option->getType())
                        ->setOption($option)
                        ->setConfigurationItem($item)
                        ->setConfigurationItemOption($itemOption);

                    if ($option->getType() == 'file') {
                        $downloadParams = $item->getFileDownloadParams();
                        if ($downloadParams) {
                            $url = $downloadParams->getUrl();
                            if ($url) {
                                $group->setCustomOptionDownloadUrl($url);
                            }
                            $urlParams = $downloadParams->getUrlParams();
                            if ($urlParams) {
                                $group->setCustomOptionUrlParams($urlParams);
                            }
                        }
                    }

                    $options[] = [
                        'label' => $option->getTitle(),
                        'value' => $group->getFormattedOptionValue($itemOption->getValue()),
                        'print_value' => $group->getPrintableOptionValue($itemOption->getValue()),
                        'option_id' => $option->getId(),
                        'option_type' => $option->getType(),
                        'custom_view' => $group->isCustomizedView(),
                    ];
                }
            }
        }

        $addOptions = $item->getOptionByCode('additional_options');
        if ($addOptions) {
            $options = array_merge($options, $this->escapeOptionValues(Mage::helper('core/string')->unserialize($addOptions->getValue())));
        }

        return $options;
    }

    /**
     * Retrieves configuration options for configurable product
     *
     * The option values are HTML, as the custom option values that their option type formats.
     *
     * @return list<ItemOption>
     */
    public function getConfigurableOptions(Mage_Catalog_Model_Product_Configuration_Item_Interface $item): array
    {
        $product = $item->getProduct();
        $typeId = $product->getTypeId();
        if ($typeId != Mage_Catalog_Model_Product_Type_Configurable::TYPE_CODE) {
            Mage::throwException($this->__('Wrong product type to extract configurable options.'));
        }
        /** @var Mage_Catalog_Model_Product_Type_Configurable $productType */
        $productType = $product->getTypeInstance(true);
        $attributes = $this->escapeAttributesInfo($productType->getSelectedAttributesInfo($product));
        return array_merge($attributes, $this->getCustomOptions($item));
    }

    /**
     * Escape the option values of configurable attributes for the HTML output.
     *
     * Mage_Catalog_Model_Product_Type_Configurable::getSelectedAttributesInfo() returns the option labels raw, and
     * an order keeps them raw in its "attributes_info" product option.
     *
     * @param array<array-key, mixed> $attributesInfo
     * @return array<array-key, mixed>
     */
    public function escapeAttributesInfo(array $attributesInfo): array
    {
        return $this->escapeOptionValues($attributesInfo);
    }

    /**
     * Escape the value of each option in $options for the HTML output.
     *
     * Use it for options that hold text, such as configurable attributes and the "additional_options" of an item:
     * a module can put the text that the customer entered there, for example the message of a gift card.
     *
     * @param array<array-key, mixed> $options
     * @return array<array-key, mixed>
     */
    public function escapeOptionValues(array $options): array
    {
        foreach ($options as $key => $option) {
            if (is_array($option) && isset($option['value'])) {
                $options[$key]['value'] = $this->escapeHtml(is_array($option['value']) ? $option['value'] : (string) $option['value']);
            }
        }

        return $options;
    }

    /**
     * Cut an HTML option value to $length characters, without a part of an HTML entity at the end.
     */
    public function truncateOptionValue(string $value, int $length): string
    {
        $truncated = Mage::helper('core/string')->truncate($value, $length, '');
        if ($truncated === $value) {
            return $truncated;
        }
        return (string) preg_replace('/&#?[a-z0-9]*$/iD', '', $truncated);
    }

    /**
     * Retrieves configuration options for grouped product
     *
     * @return list<ItemOption>
     */
    public function getGroupedOptions(Mage_Catalog_Model_Product_Configuration_Item_Interface $item): array
    {
        $product = $item->getProduct();
        $typeId = $product->getTypeId();
        if ($typeId != Mage_Catalog_Model_Product_Type_Grouped::TYPE_CODE) {
            Mage::throwException($this->__('Wrong product type to extract configurable options.'));
        }

        $options = [];
        /** @var Mage_Catalog_Model_Product_Type_Grouped $typeInstance */
        $typeInstance = $product->getTypeInstance(true);
        $associatedProducts = $typeInstance->getAssociatedProducts($product);

        if ($associatedProducts) {
            foreach ($associatedProducts as $associatedProduct) {
                $qty = $item->getOptionByCode('associated_product_' . $associatedProduct->getId());
                $option = [
                    'label' => $associatedProduct->getName(),
                    'value' => ($qty && $qty->getValue()) ? $qty->getValue() : '0',
                ];

                $options[] = $option;
            }
        }

        $options = array_merge($options, $this->getCustomOptions($item));
        $isUnConfigured = array_all($options, fn(array $option): bool => !$option['value']);
        return $isUnConfigured ? [] : $options;
    }

    /**
     * Retrieves product options list
     *
     * @return list<ItemOption>
     */
    #[\Override]
    public function getOptions(Mage_Catalog_Model_Product_Configuration_Item_Interface $item): array
    {
        $typeId = $item->getProduct()->getTypeId();
        return match ($typeId) {
            Mage_Catalog_Model_Product_Type_Configurable::TYPE_CODE => $this->getConfigurableOptions($item),
            Mage_Catalog_Model_Product_Type_Grouped::TYPE_CODE => $this->getGroupedOptions($item),
            default => $this->getCustomOptions($item),
        };
    }

    /**
     * Accept option value and return its formatted view
     *
     * @param string|list<string>|ItemOption $optionValue a value, a list of values, or an option with its value
     * @param array{max_length?: int, cut_replacer?: string}|null $params max_length is the length at which the value
     *     is cut, with no cut when it is not set. cut_replacer is the text after a cut value.
     * @return array{value: string|list<string>, full_view?: string}
     */
    public function getFormattedOptionValue(array|string $optionValue, ?array $params = null): array
    {
        // Init params
        if (!$params) {
            $params = [];
        }
        $maxLength = $params['max_length'] ?? null;
        $cutReplacer = $params['cut_replacer'] ?? '...';

        // Proceed with option
        $optionInfo = [];

        // Define input data format
        if (is_array($optionValue)) {
            if (isset($optionValue['option_id'])) {
                $optionInfo = $optionValue;
                if (isset($optionInfo['value'])) {
                    $optionValue = $optionInfo['value'];
                }
            } elseif (isset($optionValue['value'])) {
                $optionValue = $optionValue['value'];
            }
        }

        // Render customized option view
        if (isset($optionInfo['custom_view']) && $optionInfo['custom_view']) {
            $_default = ['value' => $optionValue];
            if (isset($optionInfo['option_type'])) {
                try {
                    $group = Mage::getModel('catalog/product_option')->groupFactory((string) $optionInfo['option_type']);
                    return ['value' => $group->getCustomizedView($optionInfo)];
                } catch (Exception) {
                    return $_default;
                }
            }
            return $_default;
        }

        // Truncate standard view
        if (is_array($optionValue)) {
            $truncatedValue = implode("\n", $optionValue);
            $truncatedValue = nl2br($truncatedValue);
            return ['value' => $truncatedValue];
        }
        if ($maxLength) {
            $truncatedValue = $this->truncateOptionValue((string) $optionValue, (int) $maxLength);
        } else {
            $truncatedValue = $optionValue;
        }
        $truncatedValue = nl2br((string) $truncatedValue);

        $result = ['value' => $truncatedValue];

        if ($maxLength && (Mage::helper('core/string')->strlen($optionValue) > $maxLength)) {
            $result['value'] = $result['value'] . $cutReplacer;
            $optionValue = nl2br((string) $optionValue);
            $result['full_view'] = $optionValue;
        }

        return $result;
    }

    /**
     * Get allowed product types for configurable product
     */
    public function getConfigurableAllowedTypes(): SimpleXMLElement
    {
        return Mage::getConfig()
                ->getNode(self::XML_PATH_CONFIGURABLE_ALLOWED_TYPES)
                ->children();
    }
}
