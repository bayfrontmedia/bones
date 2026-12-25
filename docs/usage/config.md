# Usage: App config

The `/config/app.php` file is used to define the general configuration of your application.
This file is required by Bones.

Example:

```php
use Bayfront\Bones\Application\Utilities\App;

return [
    'namespace' => 'App\\', // Namespace for the app/ directory, as specified in composer.json
    'key' => App::getEnv('APP_KEY'), // Unique to the app, not to the environment
    'debug' => App::getEnv('APP_DEBUG'),
    'environment' => App::getEnv('APP_ENVIRONMENT'), // e.g.: "dev", "staging", "qa", "prod"
    'timezone' => App::getEnv('APP_TIMEZONE') // See: https://www.php.net/manual/en/timezones.php
];
```

## namespace

This should be the same as the PSR-4 namespace defined in your app's `composer.json` file for autoloading classes, and is the namespace used for all classes residing in the `/app` directory.

## key

This should be a cryptographically secure key which may be used for a variety of tasks, 
for example, when signing a token or hashing a password.
Since this value is required by Bones, it may be used throughout your app, for example, in your own models or services.

A key can be created using the [createKey](../utilities/app.md#createkey) app utility, or via the [command line](console.md).

**Although the app key is unique to the app, storing it in the `.env` file ensures it will never be made public.**

## debug

Value must be a `boolean`. When set to `true`, errors and exceptions thrown by Bones will return 
additional potentially sensitive data to assist in tracing its cause.

When `false`, PHP's `display_errors` setting is disabled so errors are never output to the client.

## environment

This setting exists to help differentiate between different environments, such as development, staging or production.
This can prove helpful, for example, when defining routes or for logging purposes.

Suggested environments are:

- `dev`
- `staging`
- `qa`
- `prod`

For continuity purposes, the [app utility](../utilities/app.md) contains constants to reference these environments.

## timezone

A valid [timezone](https://www.php.net/manual/en/timezones.php) should be defined.
## Optional config values

The following optional values may also be defined in the app config file:

```php
return [
    // ...
    'request' => [
        'trusted_proxies' => [], // Exact IP addresses or CIDR ranges (IPv4 or IPv6). Use an empty array if not behind a proxy
        'ip_headers' => ['X-Forwarded-For'] // Headers used to detect the client IP address, in order of priority
    ],
    'migrations_table' => 'migrations', // Name of the database migrations table
    'hide_exception_messages' => false, // Hide messages of 5xx exceptions when not in debug mode
    'throw_deprecations' => true, // Convert PHP deprecation notices into exceptions
];
```

### request

Used to determine the client IP address and protocol, including the IP address checked against the
[maintenance mode](console.md) allow list. Valid keys are:

- `trusted_proxies`: Array of proxies whose forwarded headers are trusted. Default: `[]` (forwarded headers are never used).
- `ip_headers`: Array of headers used to detect the client IP address. Only include headers which are set or appended to by your proxy.
Default: `['X-Forwarded-For']`.

The proxy must also set or overwrite `X-Forwarded-Proto`, which is used to detect HTTPS.

For more information, see [setTrustedProxies](https://github.com/bayfrontmedia/php-http-request#settrustedproxies).

### migrations_table

Name of the table used for [database migrations](../services/db.md). 
May only contain letters, numbers and underscores, with an optional schema prefix (e.g. `schema.migrations`).
Default: `migrations`.

### hide_exception_messages

When `true` and not in debug mode, the message of exceptions with a 5xx status code is replaced with
the HTTP status phrase (e.g. "Internal Server Error") in the exception response.
This prevents potentially sensitive information (such as database errors) from being returned to the client. Default: `false`.

### throw_deprecations

By default, all reported PHP errors (including deprecation notices) are converted into exceptions.
When `false`, deprecation notices are instead passed to the standard PHP error handler (e.g. logged),
allowing the app to continue running. Default: `true`.
