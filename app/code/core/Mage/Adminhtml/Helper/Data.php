<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2021-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @phpstan-import-type RouteParams from Mage_Core_Model_Url
 */
class Mage_Adminhtml_Helper_Data extends Mage_Core_Helper_Abstract
{
    public const string XML_PATH_ADMINHTML_ROUTER_FRONTNAME   = 'admin/base_path';
    public const string XML_PATH_USE_CUSTOM_ADMIN_URL         = 'default/admin/url/use_custom';
    public const string XML_PATH_USE_CUSTOM_ADMIN_PATH        = 'default/admin/url/use_custom_path';
    public const string XML_PATH_CUSTOM_ADMIN_PATH            = 'default/admin/url/custom_path';

    #[\Override]
    protected ?string $_moduleName = 'Mage_Adminhtml';

    /**
     * List of adminhtml front names, by default only "admin"
     *
     * @var list<string>
     */
    protected ?array $adminFrontNames = null;

    /**
     * @param RouteParams $params
     */
    public static function getUrl(string $route = '', array $params = []): string
    {
        return Mage::getModel('adminhtml/url')->getUrl($route, $params);
    }

    /**
     * Format a stored price for an admin form input: full 4-decimal storage
     * precision, trailing zeros trimmed, never fewer than 2 decimals.
     */
    public function formatPriceForInput(float|string $value): string
    {
        $formatted = number_format((float) $value, 4, '.', '');
        return str_pad(rtrim($formatted, '0'), strpos($formatted, '.') + 3, '0');
    }

    public function getCurrentUserId(): ?int
    {
        return Mage::getSingleton('admin/session')->getUser()?->getId();
    }

    /**
     * Return the label of each scope of a catalog attribute, by scope value.
     *
     * @return array<int, string>
     */
    public function getAttributeScopeOptions(): array
    {
        return [
            Mage_Catalog_Model_Resource_Eav_Attribute::SCOPE_STORE => $this->__('Store View'),
            Mage_Catalog_Model_Resource_Eav_Attribute::SCOPE_WEBSITE => $this->__('Website'),
            Mage_Catalog_Model_Resource_Eav_Attribute::SCOPE_GLOBAL => $this->__('Global'),
        ];
    }

    /**
     * Return the label of the scope of $attribute: Global, Website or Store View.
     */
    public function getAttributeScopeLabel(Mage_Catalog_Model_Resource_Eav_Attribute $attribute): string
    {
        return $this->getAttributeScopeOptions()[match (true) {
            $attribute->isScopeGlobal() => Mage_Catalog_Model_Resource_Eav_Attribute::SCOPE_GLOBAL,
            $attribute->isScopeWebsite() => Mage_Catalog_Model_Resource_Eav_Attribute::SCOPE_WEBSITE,
            default => Mage_Catalog_Model_Resource_Eav_Attribute::SCOPE_STORE,
        }];
    }

    /**
     * Render the scope pill: the checkbox $checkboxHtml in a label, a divider, and the scope label.
     * The label text is $checkboxLabel, or "Use Default" when it is null. Give $checkboxId when the checkbox has an id.
     */
    public function getScopePillHtml(
        string $checkboxHtml = '',
        string $scopeLabel = '',
        string $checkboxId = '',
        ?string $checkboxLabel = null,
        string $title = '',
    ): string {
        $parts = [];
        if ($checkboxHtml !== '') {
            $parts[] = '<label class="scope-pill-inherit"'
                . ($checkboxId !== '' ? ' for="' . $this->escapeHtml($checkboxId) . '"' : '')
                . ($title !== '' ? ' title="' . $this->escapeHtml($title) . '"' : '') . '>'
                . $checkboxHtml
                . '<span>' . $this->escapeHtml($checkboxLabel ?? $this->__('Use Default')) . '</span></label>';
        }
        if ($scopeLabel !== '') {
            $parts[] = '<span class="scope-pill-scope">' . $this->escapeHtml($scopeLabel) . '</span>';
        }

        return $parts === []
            ? ''
            : '<span class="scope-pill">' . implode('<span class="scope-pill-divider"></span>', $parts) . '</span>';
    }

    /**
     * Decode the base64 query string $filterString of a grid or a report filter. Keep a value only when it is
     * a string or an array of strings, as the filter forms post them.
     *
     * @return array<int|string, string|array<int|string, string>> the filter values, by field name
     */
    public function prepareFilterString(string $filterString): array
    {
        $data = [];
        parse_str(base64_decode($filterString), $data);
        array_walk_recursive($data, $this->decodeFilter(...));
        $filter = [];
        foreach ($data as $key => $value) {
            $filter[$key] = is_array($value) ? array_filter($value, is_string(...)) : $value;
        }
        return $filter;
    }

    /**
     * Decode URL encoded filter value recursive callback method
     */
    public function decodeFilter(string &$value): void
    {
        $value = trim(rawurldecode($value));
    }

    /**
     * Check if url starts with one of the admin front names
     */
    public function isAdminFrontNameMatched(string $url): bool
    {
        if ($this->adminFrontNames === null) {
            $useCustomAdminPath = (bool) (string) Mage::getConfig()->getNode(self::XML_PATH_USE_CUSTOM_ADMIN_PATH);
            $customAdminPath = (string) Mage::getConfig()->getNode(self::XML_PATH_CUSTOM_ADMIN_PATH);
            $adminPath = ($useCustomAdminPath) ? $customAdminPath : null;

            if (!$adminPath) {
                $adminPath = (string) Mage::getConfig()
                    ->getNode(self::XML_PATH_ADMINHTML_ROUTER_FRONTNAME);
            }
            $this->adminFrontNames = [$adminPath];

            // Check for other modules that can use admin router (a lot of Magento extensions do that).
            // The <admin><routers> node may be absent on fresh installs that only declare <admin><base_path>.
            $adminRoutersNode = Mage::getConfig()->getNode('admin/routers');
            if ($adminRoutersNode) {
                $adminFrontNameNodes = $adminRoutersNode->xpath(
                    '*[not(self::adminhtml) and use = "admin"]/args/frontName',
                );
                if (is_array($adminFrontNameNodes)) {
                    foreach ($adminFrontNameNodes as $frontNameNode) {
                        $this->adminFrontNames[] = (string) $frontNameNode;
                    }
                }
            }
        }

        $baseUrl = Mage::app()->getRequest()->getBaseUrl();

        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '/');

        if (str_starts_with($path, $baseUrl)) {
            $path = substr($path, strlen($baseUrl));
        }

        $frontName = strtok(ltrim($path, '/'), '/');

        return in_array($frontName, $this->adminFrontNames);
    }
}
