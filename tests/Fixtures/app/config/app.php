<?php

return [
    'namespace' => 'App\\',
    'key' => 'test-key',
    'debug' => getenv('TEST_DEBUG') === '1',
    'environment' => 'qa',
    'timezone' => 'UTC'
];
