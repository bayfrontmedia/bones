<?php

namespace Bayfront\Bones\Interfaces;

use Bayfront\Bones\Application\Services\Filters\FilterSubscription;

interface FilterSubscriberInterface
{

    /**
     * Array of FilterSubscription instances.
     *
     * [
     *   new FilterSubscription('filter.name', [$this, 'methodName'], 10),
     * ]
     *
     * @return array<FilterSubscription>
     */
    public function getSubscriptions(): array;

}