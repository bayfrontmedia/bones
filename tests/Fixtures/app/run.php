<?php

/*
 * Runs Bones in its own process, as constants, the container and
 * the error handlers can only be created once per process.
 *
 * Usage: php run.php HTTP /path
 *        php run.php CLI command [arguments]
 */

use Bayfront\Bones\Application\Utilities\App;
use Bayfront\Bones\Bones;
use Bayfront\Bones\BonesConstructor;
use Composer\Autoload\ClassLoader;

/** @var ClassLoader $loader */
$loader = require getenv('TEST_AUTOLOAD') ?: '';
$loader->addPsr4('App\\', __DIR__ . '/app');

$_ENV['APP_KEY'] = getenv('TEST_APP_KEY') ?: str_repeat('ab', 32);

/** @var array<int, string> $args */
$args = $_SERVER['argv'];

$interface = $args[1] ?? '';

if ($interface === App::INTERFACE_HTTP) {

    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HOST'] = 'localhost';
    $_SERVER['REQUEST_URI'] = $args[2] ?? '/';
    $_SERVER['REMOTE_ADDR'] = getenv('TEST_REMOTE_ADDR') ?: '10.0.0.1';

    if (getenv('TEST_FORWARDED_FOR')) {
        $_SERVER['HTTP_X_FORWARDED_FOR'] = getenv('TEST_FORWARDED_FOR');
    }

    if (getenv('TEST_REAL_IP')) {
        $_SERVER['HTTP_X_REAL_IP'] = getenv('TEST_REAL_IP');
    }

    ob_start(); // Same as a web server using output buffering

    register_shutdown_function(function (): void {
        file_put_contents(__DIR__ . '/status.log', (string)http_response_code());
    });

} else {

    array_splice($args, 1, 1);

    $_SERVER['argv'] = $args;

}

$bones = new Bones(new BonesConstructor([
    'base_path' => __DIR__,
    'public_path' => __DIR__ . '/public'
]));

$bones->start($interface);
