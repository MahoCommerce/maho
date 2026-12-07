<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 */

namespace Maho;

use Maho\Event\Observer;
use Maho\Event\Observer\Collection as ObserverCollection;

class Event extends DataObject
{
    /**
     * Observers collection
     */
    protected ?ObserverCollection $_observers = null;

    /**
     * Constructor
     *
     * Initializes observers collection
     *
     * @param array<string, mixed> $data
     */
    public function __construct(array $data = [])
    {
        $this->_observers = new ObserverCollection();
        parent::__construct($data);
    }

    /**
     * Returns all the registered observers for the event
     *
     * @return ObserverCollection
     */
    public function getObservers(): ?ObserverCollection
    {
        return $this->_observers;
    }

    /**
     * Register an observer for the event
     */
    public function addObserver(Observer $observer): static
    {
        $this->getObservers()->addObserver($observer);
        return $this;
    }

    /**
     * Removes an observer by its name
     */
    public function removeObserverByName(string $observerName): static
    {
        $this->getObservers()->removeObserverByName($observerName);
        return $this;
    }

    /**
     * Dispatches the event to registered observers
     */
    public function dispatch(): static
    {
        $this->getObservers()->dispatch($this);
        return $this;
    }

    /**
     * Retrieve event name
     *
     * @return string
     */
    public function getName(): false|string|null
    {
        return $this->_data['name'] ?? null;
    }

    public function setName(string $data): self
    {
        $this->_data['name'] = $data;
        return $this;
    }

    public function getBlock(): mixed
    {
        return $this->_getData('block');
    }
}
