<?php

namespace Bayfront\Bones\Tests\Fixtures\Controllers;

class Example
{

    /**
     * @param array{id: int} $params
     */
    public function index(array $params): string
    {
        return self::class . ':' . $params['id'];
    }

    protected function hidden(): void
    {
    }

}
