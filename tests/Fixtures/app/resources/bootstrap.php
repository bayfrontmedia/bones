<?php

use Bayfront\Container\Container;
use Bayfront\RouteIt\Router;

/** @var Container $container */
/** @var Router $router */

$router = $container->get('router');

$router->setHost('localhost')
    ->get('/', 'Home:index')
    ->get('/closure', function (): void {
        echo 'closure';
    })
    ->get('/throw', 'Home:throwException')
    ->get('/abort', 'Home:abort')
    ->get('/redirect', 'Home:redirect')
    ->get('/exit', 'Home:exit')
    ->addRedirect('GET', '/router-redirect', 'https://www.example.com', 301)
    ->addFallback('GET', function (): void {
        echo 'fallback';
    });
