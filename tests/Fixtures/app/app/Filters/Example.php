<?php

namespace App\Filters;

use Bayfront\Bones\Application\Services\Filters\FilterSubscription;
use Bayfront\Bones\Interfaces\FilterSubscriberInterface;

class Example implements FilterSubscriberInterface
{

    public function getSubscriptions(): array
    {
        return [
            new FilterSubscription('about.bones', [$this, 'addAbout'])
        ];
    }

    /**
     * @param array<string, mixed> $about
     * @return array<string, mixed>
     */
    public function addAbout(array $about): array
    {
        $about['Example'] = 'filtered';

        return $about;
    }

}
