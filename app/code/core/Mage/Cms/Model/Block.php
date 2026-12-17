<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Cms
 */

declare(strict_types=1);

/**
 * @method Mage_Cms_Model_Resource_Block _getResource()
 * @method Mage_Cms_Model_Resource_Block getResource()
 * @method Mage_Cms_Model_Resource_Block_Collection getCollection()
 */
class Mage_Cms_Model_Block extends Mage_Core_Model_Abstract
{
    public const string CACHE_TAG     = 'cms_block';

    /** The identifier of the block that an email of the email builder shows above its content. */
    public const string EMAIL_HEADER = 'email_header';

    /** The identifier of the block that an email of the email builder shows below its content. */
    public const string EMAIL_FOOTER = 'email_footer';

    /** The identifier of the block that a newsletter of the email builder shows below its content, in place of the email footer. */
    public const string NEWSLETTER_FOOTER = 'newsletter_footer';

    #[\Override]
    protected string|bool|array $_cacheTag = 'cms_block';
    #[\Override]
    protected string $_eventPrefix = 'cms_block';

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('cms/block');
    }

    /**
     * Prevent blocks recursion
     *
     * @throws Mage_Core_Exception_Input
     */
    #[\Override]
    protected function _beforeSave(): static
    {
        $needle = 'block_id="' . $this->getBlockId() . '"';
        if (!str_contains((string) $this->getContent(), $needle)) {
            return parent::_beforeSave();
        }
        throw new Mage_Core_Exception_Input()->addError(
            'content',
            Mage::helper('cms')->__('The static block content cannot contain  directive with its self.'),
        );
    }

    public function getBlockId(): ?int
    {
        $value = $this->getData('block_id');
        return $value === null ? null : (int) $value;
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

    public function getCreationTime(): ?string
    {
        $value = $this->getData('creation_time');
        return $value === null ? null : (string) $value;
    }

    public function setCreationTime(?string $value): static
    {
        return $this->setData('creation_time', $value);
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
     * Tell whether a visitor of the store view $storeId can read the block: it is enabled, and it is in that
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

    /**
     * Return the store view ids of the block after a load, or the store view id that a caller set before a load.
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
    public function setStoreId(array|int|null $value): static
    {
        return $this->setData('store_id', $value);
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
