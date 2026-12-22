<?php

namespace Bayfront\Bones\Tests\Fixtures\ControllersV2;

class Example
{

    /**
     * @param array{id: int} $params
     */
    public function index(array $params): string
    {
        return self::class . ':' . $params['id'];
    }


}
