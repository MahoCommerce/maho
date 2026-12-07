<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Wishlist
 */

declare(strict_types=1);

/**
 * Wishlist block customer items
 *
 * @package    Mage_Wishlist
 * @phpstan-import-type ItemOption from Mage_Catalog_Helper_Product_Configuration
 */
class Mage_Wishlist_Block_Customer_Wishlist_Item_Options extends Mage_Wishlist_Block_Abstract
{
    /**
     * List of product options rendering configurations by product type
     *
     * @var array<string, array{helper: string, template: ?string}>
     */
    protected array $_optionsCfg = ['default' => [
        'helper' => 'catalog/product_configuration',
        'template' => 'wishlist/options_list.phtml',
    ]];

    /**
     * Initialize block
     */
    public function __construct()
    {
        parent::__construct();
        Mage::dispatchEvent('product_option_renderer_init', ['block' => $this]);
    }

    /**
     * Adds config for rendering product type options
     */
    public function addOptionsRenderCfg(string $productType, string $helperName, ?string $template = null): static
    {
        $this->_optionsCfg[$productType] = ['helper' => $helperName, 'template' => $template];
        return $this;
    }

    /**
     * Get item options renderer config
     *
     * @return array{helper: string, template: ?string}|null
     */
    public function getOptionsRenderCfg(string $productType): ?array
    {
        return $this->_optionsCfg[$productType] ?? $this->_optionsCfg['default'] ?? null;
    }

    /**
     * Retrieve product configured options
     *
     * @return list<ItemOption>
     */
    public function getConfiguredOptions(): array
    {
        $item = $this->getItem();
        $data = $this->getOptionsRenderCfg($item->getProduct()->getTypeId());
        if (empty($data['helper'])
            || !$this->helper($data['helper']) instanceof Mage_Catalog_Helper_Product_Configuration_Interface
        ) {
            Mage::throwException($this->__("Helper for wishlist options rendering doesn't implement required interface."));
        }

        return $this->helper($data['helper'])->getOptions($item);
    }

    /**
     * Retrieve block template
     *
     * @return string
     */
    #[\Override]
    public function getTemplate()
    {
        $template = parent::getTemplate();
        if ($template) {
            return $template;
        }

        $item = $this->getItem();

        if ($item instanceof Mage_Wishlist_Model_Item) {
            $data = $this->getOptionsRenderCfg($item->getProduct()->getTypeId());
            if (empty($data['template'])) {
                $data = $this->getOptionsRenderCfg('default');
            }
        }

        return empty($data['template']) ? '' : $data['template'];
    }

    /**
     * Render block html
     *
     * @return string
     */
    #[\Override]
    protected function _toHtml()
    {
        $this->setOptionList($this->getConfiguredOptions());

        return parent::_toHtml();
    }

    public function getItem(): ?Mage_Wishlist_Model_Item
    {
        return $this->getData('item');
    }

    /**
     * @param list<ItemOption>|null $value
     */
    public function setOptionList(?array $value): static
    {
        return $this->setData('option_list', $value);
    }
}
