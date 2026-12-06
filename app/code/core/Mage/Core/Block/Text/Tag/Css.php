<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

class Mage_Core_Block_Text_Tag_Css extends Mage_Core_Block_Text_Tag
{
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setTagName('link');
        $this->setTagParams(['rel' => 'stylesheet', 'type' => 'text/css', 'media' => 'all']);
    }

    /**
     * @param string $href
     * @param string|null $type
     * @return Mage_Core_Block_Text_Tag_Css
     */
    public function setHref($href, $type = null): \Mage_Core_Block_Text_Tag
    {
        $type = (string) $type;
        if (empty($type)) {
            $type = 'skin';
        }
        $url = Mage::getBaseUrl($type) . $href;

        return $this->setTagParam('href', $url);
    }

    public function setTagName(?string $value): static
    {
        return $this->setData('tag_name', $value);
    }
}
