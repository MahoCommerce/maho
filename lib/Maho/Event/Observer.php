<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Event;

use Maho\Event;
use Maho\Profiler;

class Observer extends \Maho\DataObject
{
    /**
     * Checks the observer's event_regex against event's name
     */
    public function isValidFor(Event $event): bool
    {
        return $this->getEventName() === $event->getName();
    }

    /**
     * Dispatches an event to observer's callback
     *
     * @return $this
     */
    public function dispatch(Event $event): static
    {
        if (!$this->isValidFor($event)) {
            return $this;
        }

        $callback = $this->getCallback();
        $this->setEvent($event);

        $profilerKey = 'OBSERVER: ' . (is_object($callback[0]) ? $callback[0]::class : (string) $callback[0]) . ' -> ' . $callback[1];
        Profiler::start($profilerKey);
        $callback($this);
        Profiler::stop($profilerKey);

        return $this;
    }

    public function getName(): ?string
    {
        $value = $this->getData('name');
        return $value === null ? null : (string) $value;
    }

    /**
     * @return $this
     */
    public function setName(string $data): static
    {
        return $this->setData('name', $data);
    }

    /**
     * @return string
     */
    public function getEventName(): ?string
    {
        return $this->getData('event_name');
    }

    /**
     * @return $this
     */
    public function setEventName(string $data): static
    {
        return $this->setData('event_name', $data);
    }

    /**
     * @return array{object|class-string, string}
     */
    public function getCallback(): ?array
    {
        return $this->getData('callback');
    }

    /**
     * @param array{object|class-string, string} $data
     */
    public function setCallback(array $data): static
    {
        return $this->setData('callback', $data);
    }

    /**
     * Get observer event object
     *
     * @return Event
     */
    public function getEvent(): ?Event
    {
        return $this->getData('event');
    }

    /**
     * @return $this
     */
    public function setEvent(Event $data): static
    {
        return $this->setData('event', $data);
    }
}
