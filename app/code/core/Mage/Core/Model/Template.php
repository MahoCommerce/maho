<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

abstract class Mage_Core_Model_Template extends Mage_Core_Model_Abstract
{
    /**
     * Types of template
     */
    public const int TYPE_TEXT = 1;
    public const int TYPE_HTML = 2;
    /** HTML that the page builder writes. The email renderer turns it into an email at send time. */
    public const int TYPE_BUILDER = 3;

    /**
     * Default design area for emulation
     */
    public const string DEFAULT_DESIGN_AREA = Mage_Core_Model_App_Area::AREA_FRONTEND;

    /**
     * Configuration of design package for template
     */
    protected ?\Maho\DataObject $_designConfig = null;

    /**
     * Configuration of emulated design package.
     */
    protected \Maho\DataObject|false $_emulatedDesignConfig = false;

    /**
     * The environment that emulateDesign() replaced.
     */
    private ?\Maho\DataObject $emulatedEnvironment = null;

    /**
     * Run $callback in the store of the design config. Then put back the environment of the caller.
     *
     * @template T
     * @param \Closure(): T $callback
     * @return T
     */
    protected function withDesignConfig(\Closure $callback): mixed
    {
        $storeId = $this->getDesignConfigStoreId();
        if ($storeId === null) {
            return $callback();
        }
        return Mage::app()->emulate($storeId, $callback);
    }

    protected function getDesignConfigStoreId(): ?int
    {
        $store = $this->getDesignConfig()->getStore();
        return $store === null || $store === '' ? null : (int) Mage::app()->getStore($store)->getId();
    }

    /**
     * Get design configuration data
     */
    protected function getDesignConfig(): \Maho\DataObject
    {
        if (is_null($this->_designConfig)) {
            $store = Mage::getDesign()->getStore();
            $storeId = is_object($store) ? $store->getId() : $store;
            $this->_designConfig = new \Maho\DataObject([
                'area' => Mage::getDesign()->getArea(),
                'store' => $storeId,
            ]);
        }
        return $this->_designConfig;
    }

    /**
     * Initialize design information for template processing
     *
     * @param array{area?: string, store?: int|null} $config the design area and the store ID
     */
    public function setDesignConfig(array $config): static
    {
        $this->getDesignConfig()->setData($config);
        return $this;
    }

    /**
     * Save current design config and replace with design config from specified store
     * Event is not dispatched.
     */
    #[\Deprecated(message: 'call setDesignConfig() and render in Mage_Core_Model_App::emulate()', since: '27.1')]
    public function emulateDesign(int|string $storeId, string $area = self::DEFAULT_DESIGN_AREA): void
    {
        if ($storeId) {
            // save current design settings
            $this->_emulatedDesignConfig = clone $this->getDesignConfig();
            if ($this->getDesignConfig()->getStore() != $storeId) {
                $this->setDesignConfig(['area' => $area, 'store' => (int) Mage::app()->getStore($storeId)->getId()]);
                if ((int) Mage::app()->getStore($storeId)->getId() !== (int) Mage::app()->getStore()->getId()) {
                    $this->emulatedEnvironment = Mage::getSingleton('core/app_emulation')->startEnvironmentEmulation($storeId, $area);
                }
            }
        } else {
            $this->_emulatedDesignConfig = false;
        }
    }

    /**
     * Revert to last design config, used before emulation
     */
    #[\Deprecated(message: 'call setDesignConfig() and render in Mage_Core_Model_App::emulate()', since: '27.1')]
    public function revertDesign(): void
    {
        if ($this->_emulatedDesignConfig) {
            $this->setDesignConfig($this->_emulatedDesignConfig->getData());
            if ($this->emulatedEnvironment !== null) {
                Mage::getSingleton('core/app_emulation')->stopEnvironmentEmulation($this->emulatedEnvironment);
                $this->emulatedEnvironment = null;
            }
            $this->_emulatedDesignConfig = false;
        }
    }

    /**
     * Return true if template type eq text
     */
    public function isPlain(): bool
    {
        return $this->getType() == self::TYPE_TEXT;
    }

    /**
     * Whether the page builder writes the content of this template.
     */
    public function isBuilder(): bool
    {
        return $this->getType() === self::TYPE_BUILDER;
    }

    /**
     * The template type of a `type` of a default template in the config: text, html or builder.
     */
    public static function typeFromConfig(string $type): int
    {
        return match ($type) {
            'html' => self::TYPE_HTML,
            'builder' => self::TYPE_BUILDER,
            default => self::TYPE_TEXT,
        };
    }

    /**
     * Getter for template type
     */
    abstract public function getType(): ?int;
}
