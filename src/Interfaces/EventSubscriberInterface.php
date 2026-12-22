<?php

namespace Bayfront\Bones\Interfaces;

use Bayfront\Bones\Application\Services\Events\EventSubscription;

interface EventSubscriberInterface
{

    /**
     * Array of EventSubscription instances.
     *
     * [
     *   new EventSubscription('event.name', [$this, 'methodName'], 10),
     * ]
     *
     * @return array<EventSubscription>
     */
    public function getSubscriptions(): array;

}