<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Cms
 */

declare(strict_types=1);

class Mage_Cms_Helper_Data extends Mage_Core_Helper_Abstract
{
    public const string XML_NODE_PAGE_TEMPLATE_FILTER     = 'global/cms/page/tempate_filter';
    public const string XML_NODE_BLOCK_TEMPLATE_FILTER    = 'global/cms/block/tempate_filter';
    public const string XML_NODE_ALLOWED_STREAM_WRAPPERS  = 'global/cms/allowed_stream_wrappers';

    #[\Override]
    protected ?string $_moduleName = 'Mage_Cms';

    /**
     * Retrieve Template processor for Page Content
     */
    public function getPageTemplateProcessor(): Mage_Cms_Model_Template_Filter
    {
        $model = (string) Mage::getConfig()->getNode(self::XML_NODE_PAGE_TEMPLATE_FILTER);
        $model = Mage::getModel($model);
        assert($model instanceof Mage_Cms_Model_Template_Filter);
        return $model;
    }

    /**
     * The url that reports what a save removes from a content field.
     *
     * A field must carry this url to get the warning. Only add it to a field that the save
     * path sanitizes. Use the scope 'catalog' for a product or a category attribute.
     */
    public function getSanitizePreviewUrl(string $scope = 'cms'): string
    {
        return Mage::getSingleton('adminhtml/url')->getUrl('*/cms_wysiwyg/sanitizePreview', ['scope' => $scope]);
    }

    /** Attach the warning to a plain textarea, which runs no editor setup of its own. */
    public function getSanitizePreviewHtml(string $htmlId, string $scope = 'cms'): string
    {
        $url = $this->getSanitizePreviewUrl($scope);
        return <<<HTML
            <script>
                mahoOnReady(() => {
                    new mahoSanitizePreview('$htmlId', '$url');
                });
            </script>
            HTML;
    }

    /**
     * Retrieve Template processor for Block Content
     */
    public function getBlockTemplateProcessor(): Mage_Cms_Model_Template_Filter
    {
        $model = (string) Mage::getConfig()->getNode(self::XML_NODE_BLOCK_TEMPLATE_FILTER);
        $model = Mage::getModel($model);
        assert($model instanceof Mage_Cms_Model_Template_Filter);
        return $model;
    }

    /**
     * Return list with allowed stream wrappers
     *
     * @return array<string, string>
     */
    public function getAllowedStreamWrappers(): array
    {
        $allowedStreamWrappers = Mage::getConfig()->getNode(self::XML_NODE_ALLOWED_STREAM_WRAPPERS);
        if ($allowedStreamWrappers instanceof Mage_Core_Model_Config_Element) {
            $allowedStreamWrappers = $allowedStreamWrappers->asArray();
        }

        return is_array($allowedStreamWrappers) ? $allowedStreamWrappers : [];
    }
}
