<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tag
 */

declare(strict_types=1);

class Mage_Tag_Helper_Data extends Mage_Core_Helper_Abstract
{
    public const string XML_PATH_ADDING_TAGS_ENABLED_ON_FRONTEND = 'catalog/tags/enable_adding_tags_in_frontend';

    #[\Override]
    protected ?string $_moduleName = 'Mage_Tag';

    /**
     * @return array<int, string>
     */
    public function getStatusesArray(): array
    {
        return [
            Mage_Tag_Model_Tag::STATUS_DISABLED => Mage::helper('tag')->__('Disabled'),
            Mage_Tag_Model_Tag::STATUS_PENDING  => Mage::helper('tag')->__('Pending'),
            Mage_Tag_Model_Tag::STATUS_APPROVED => Mage::helper('tag')->__('Approved'),
        ];
    }

    /**
     * @return list<array{label: string, value: int}>
     */
    public function getStatusesOptionsArray(): array
    {
        return [
            [
                'label' => Mage::helper('tag')->__('Disabled'),
                'value' => Mage_Tag_Model_Tag::STATUS_DISABLED,
            ],
            [
                'label' => Mage::helper('tag')->__('Pending'),
                'value' => Mage_Tag_Model_Tag::STATUS_PENDING,
            ],
            [
                'label' => Mage::helper('tag')->__('Approved'),
                'value' => Mage_Tag_Model_Tag::STATUS_APPROVED,
            ],
        ];
    }

    /**
     * Check tags on the correctness of symbols and split string to array of tags
     *
     * @return list<string>
     */
    public function extractTags(string $tagNamesInString): array
    {
        return explode("\n", (string) preg_replace("/(\'(.*?)\')|(\s+)/i", "$1\n", $tagNamesInString));
    }

    /**
     * Clear tag from the separating characters
     *
     * @param array<int, string> $tagNamesArr
     * @return array<int, string>
     */
    public function cleanTags(array $tagNamesArr): array
    {
        foreach (array_keys($tagNamesArr) as $key) {
            $tagNamesArr[$key] = trim($tagNamesArr[$key], '\'');
            $tagNamesArr[$key] = trim($tagNamesArr[$key]);
            if ($tagNamesArr[$key] == '') {
                unset($tagNamesArr[$key]);
            }
        }
        return $tagNamesArr;
    }

    public function isAddingTagsEnabledOnFrontend(): bool
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_ADDING_TAGS_ENABLED_ON_FRONTEND);
    }
}
