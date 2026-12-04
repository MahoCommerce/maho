<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Cms
 */

declare(strict_types=1);

/**
 * @method Mage_Cms_Model_Resource_Page _getResource()
 * @method Mage_Cms_Model_Resource_Page getResource()
 * @method Mage_Cms_Model_Resource_Page_Collection getCollection()
 *
 * @method bool hasCreationTime()
 * @method bool hasStores()
 */
class Mage_Cms_Model_Page extends Mage_Core_Model_Abstract
{
    public const string NOROUTE_PAGE_ID = 'no-route';

    /** The EAV entity type that holds the custom attributes of CMS pages. */
    public const string ENTITY = 'cms_page';

    /**
     * Page's Statuses
     */
    public const int STATUS_ENABLED = 1;
    public const int STATUS_DISABLED = 0;

    public const string CACHE_TAG              = 'cms_page';
    #[\Override]
    protected $_cacheTag         = 'cms_page';

    /**
     * Prefix of model events names
     *
     * @var string
     */
    #[\Override]
    protected $_eventPrefix = 'cms_page';

    #[\Override]
    protected function _construct()
    {
        $this->_init('cms/page');
    }

    /**
     * Return the custom attributes of CMS pages, keyed by code, in the order of the attribute set.
     *
     * @return array<string, Mage_Eav_Model_Entity_Attribute_Abstract>
     */
    public function getAttributes(): array
    {
        return $this->getResource()->getCustomAttributes();
    }

    /**
     * Return the attribute set of the custom attributes. Every page uses the default set of the
     * cms_page entity type, so the groups of the set split the storefront table.
     */
    public function getAttributeSetId(): ?int
    {
        try {
            return (int) Mage::getSingleton('eav/config')->getEntityType(self::ENTITY)->getDefaultAttributeSetId() ?: null;
        } catch (Mage_Core_Exception) {
            return null;
        }
    }

    #[\Override]
    public function load(int|string|null $id, ?string $field = null): static
    {
        if (is_null($id)) {
            return $this->noRoutePage();
        }
        return parent::load($id, $field);
    }

    /**
     * Load No-Route Page
     */
    public function noRoutePage(): static
    {
        return $this->load(self::NOROUTE_PAGE_ID, $this->getIdFieldName());
    }

    /**
     * Check if page identifier exist for specific store
     * return page id if page exists
     *
     * @param string $identifier
     * @param int $storeId
     * @return string
     */
    public function checkIdentifier($identifier, $storeId)
    {
        return $this->_getResource()->checkIdentifier($identifier, $storeId);
    }

    /**
     * Prepare page's statuses.
     * Available event cms_page_get_available_statuses to customize statuses.
     *
     * @return array<int, string>
     */
    public function getAvailableStatuses(): array
    {
        $statuses = new \Maho\DataObject([
            self::STATUS_ENABLED => Mage::helper('cms')->__('Enabled'),
            self::STATUS_DISABLED => Mage::helper('cms')->__('Disabled'),
        ]);

        Mage::dispatchEvent('cms_page_get_available_statuses', ['statuses' => $statuses]);

        return $statuses->getData();
    }

    /**
     * @param list<string>|null $paths
     */
    public function getUsedInStoreConfigCollection(?array $paths = []): Mage_Core_Model_Resource_Db_Collection_Abstract
    {
        return $this->_getResource()->getUsedInStoreConfigCollection($this, $paths);
    }

    /**
     * @param list<string>|null $paths
     */
    public function isUsedInStoreConfig(?array $paths = []): bool
    {
        return $this->_getResource()->isUsedInStoreConfig($this, $paths);
    }

    public function getContent(): ?string
    {
        $value = $this->getData('content');
        return $value === null ? null : (string) $value;
    }

    public function setContent(?string $value): static
    {
        return $this->setData('content', $value);
    }

    public function getContentHeading(): ?string
    {
        $value = $this->getData('content_heading');
        return $value === null ? null : (string) $value;
    }

    public function setContentHeading(?string $value): static
    {
        return $this->setData('content_heading', $value);
    }

    public function getCreationTime(): ?string
    {
        $value = $this->getData('creation_time');
        return $value === null ? null : (string) $value;
    }

    public function setCreationTime(?string $value): static
    {
        return $this->setData('creation_time', $value);
    }

    public function getCustomLayoutUpdateXml(): ?string
    {
        $value = $this->getData('custom_layout_update_xml');
        return $value === null ? null : (string) $value;
    }

    public function setCustomLayoutUpdateXml(?string $value): static
    {
        return $this->setData('custom_layout_update_xml', $value);
    }

    public function getCustomRootTemplate(): ?string
    {
        $value = $this->getData('custom_root_template');
        return $value === null ? null : (string) $value;
    }

    public function setCustomRootTemplate(?string $value): static
    {
        return $this->setData('custom_root_template', $value);
    }

    public function getCustomTheme(): ?string
    {
        $value = $this->getData('custom_theme');
        return $value === null ? null : (string) $value;
    }

    public function setCustomTheme(?string $value): static
    {
        return $this->setData('custom_theme', $value);
    }

    public function getCustomThemeFrom(): ?string
    {
        $value = $this->getData('custom_theme_from');
        return $value === null ? null : (string) $value;
    }

    public function setCustomThemeFrom(?string $value): static
    {
        return $this->setData('custom_theme_from', $value);
    }

    public function getCustomThemeTo(): ?string
    {
        $value = $this->getData('custom_theme_to');
        return $value === null ? null : (string) $value;
    }

    public function setCustomThemeTo(?string $value): static
    {
        return $this->setData('custom_theme_to', $value);
    }

    public function getIdentifier(): ?string
    {
        $value = $this->getData('identifier');
        return $value === null ? null : (string) $value;
    }

    public function setIdentifier(?string $value): static
    {
        return $this->setData('identifier', $value);
    }

    /**
     * Tell whether a visitor of the store view $storeId can read the page: it is enabled, and it is in that
     * store view or in all store views.
     */
    public function isVisibleInStore(int $storeId): bool
    {
        return $this->getIsActive()
            && array_intersect([Mage_Core_Model_App::ADMIN_STORE_ID, $storeId], array_map(intval(...), (array) $this->getStoreId())) !== [];
    }

    public function getIsActive(): ?bool
    {
        $value = $this->getData('is_active');
        return $value === null ? null : (bool) $value;
    }

    public function setIsActive(?bool $value = true): static
    {
        return $this->setData('is_active', $value);
    }

    public function getLayoutUpdateXml(): ?string
    {
        $value = $this->getData('layout_update_xml');
        return $value === null ? null : (string) $value;
    }

    public function setLayoutUpdateXml(?string $value): static
    {
        return $this->setData('layout_update_xml', $value);
    }

    public function getMetaDescription(): ?string
    {
        $value = $this->getData('meta_description');
        return $value === null ? null : (string) $value;
    }

    public function setMetaDescription(?string $value): static
    {
        return $this->setData('meta_description', $value);
    }

    public function getMetaKeywords(): ?string
    {
        $value = $this->getData('meta_keywords');
        return $value === null ? null : (string) $value;
    }

    public function setMetaKeywords(?string $value): static
    {
        return $this->setData('meta_keywords', $value);
    }

    public function getPreviewUrl(): ?string
    {
        $value = $this->getData('preview_url');
        return $value === null ? null : (string) $value;
    }

    public function getRootTemplate(): ?string
    {
        $value = $this->getData('root_template');
        return $value === null ? null : (string) $value;
    }

    public function setRootTemplate(?string $value): static
    {
        return $this->setData('root_template', $value);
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

    public function getStoreCode(): ?string
    {
        $value = $this->getData('store_code');
        return $value === null ? null : (string) $value;
    }

    /**
     * Return the store view ids of the page after a load, or the store view id that a caller set before a load.
     *
     * @return list<int>|int|null
     */
    public function getStoreId(): array|int|null
    {
        $value = $this->getData('store_id');
        return match (true) {
            $value === null => null,
            is_array($value) => array_values(array_map(intval(...), $value)),
            default => (int) $value,
        };
    }

    /**
     * @param list<int>|int|null $value
     */
    public function setStoreId(array|int|string|null $value): static
    {
        return $this->setData('store_id', $value);
    }

    /**
     * @return list<int>|null
     */
    public function getStores(): ?array
    {
        $value = $this->getData('stores');
        return $value === null ? null : array_values(array_map(intval(...), $value));
    }

    public function getTitle(): ?string
    {
        $value = $this->getData('title');
        return $value === null ? null : (string) $value;
    }

    public function setTitle(?string $value): static
    {
        return $this->setData('title', $value);
    }

    public function getUpdateTime(): ?string
    {
        $value = $this->getData('update_time');
        return $value === null ? null : (string) $value;
    }

    public function setUpdateTime(?string $value): static
    {
        return $this->setData('update_time', $value);
    }

}
