# Services: Filters

Under the hood, [PHP Hooks](https://github.com/bayfrontmedia/php-hooks) is used to manage events and filters.

Bones customizes the use of this library with its built-in service at `Bayfront\Bones\Application\Services\Filters\FilterService`,
which is added to the service container with alias `filters`.

The concept of filters is that certain values are [filtered](#filters), adding the ability to alter the value
before it is sent in the response. 
One or more subscriptions can be assigned to each filter from within a [filter subscriber](#creating-a-subscriber).

Since the service container is used to instantiate the filter subscribers, you can type-hint any dependencies
in its constructor, and the container will use dependency injection to resolve them for you.

## Methods

- [getSubscriptions](#getsubscriptions)
- [addSubscriptions](#addsubscriptions)
- [doFilter](#dofilter)

<hr />

### getSubscriptions

**Description:**

Return an array of all filter subscriptions.

**Parameters:**

- None

**Returns:**

- (array)

**Example:**

```php
$subscriptions = $filters->getSubscriptions();
```

<hr />

### addSubscriptions

**Description:**

Add filter subscriptions from a filter subscriber.

**Parameters:**

- `$subscriber` (`Bayfront\Bones\Interfaces\FilterSubscriberInterface`)

**Returns:**

- (void)

**Throws:**

- `Bayfront\Bones\Exceptions\ServiceException`

<hr />

### doFilter

**Description:**

Execute all subscriptions for a filter in order of priority.

**Parameters:**

- `$name` (string)
- `$value` (mixed)

**Returns:**

- (mixed)

**Example:**

```php
$filtered = $filters->doFilter('example.filter', $filtered);
```

## Creating a subscriber

Each filter subscriber contains one or more subscriptions.

To create a filter subscriber, use the `php bones make:filter` [console command](#console-commands).

### Caching filter subscribers

Performance can be improved by caching filter subscribers.
This should only be done in a production environment, where subscriptions will remain unchanged.

Filters can be cached with the `php bones cache:save --filters` console command.

For more information, see [console commands](../usage/console.md).

## Filters

In addition to those which may be created when installing an [optional service](../README.md), 
Bones utilizes the following filters:

- `about.bones` - Merge an array of data to that which is returned with the `php bones about:bones` [console command](../usage/console.md). 
Default array keys used by Bones cannot be overwritten.
- `bones.migrations` - Add [database migrations](db.md#migrations) to the array of `MigrationInterface` instances used by the `php bones migrate:up` and `php bones migrate:down` [console commands](../usage/console.md).
- `router.parameters` - Filter the parameters passed to the route destination when dispatched by [the router](router.md).

## Console commands

The following [console commands](../usage/console.md) can be used with relation to filters:

- `php bones filter:list`
- `php bones make:filter`