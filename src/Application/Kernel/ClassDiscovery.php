<?php

namespace Bayfront\Bones\Application\Kernel;

use Bayfront\Bones\Application\Utilities\App;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Discovers app classes (console commands, events and filters) by scanning
 * their directories, and reads/writes the cached list of discovered classes.
 *
 * @internal
 */
class ClassDiscovery
{

    public const TYPE_COMMANDS = 'commands';
    public const TYPE_EVENTS = 'events';
    public const TYPE_FILTERS = 'filters';

    /**
     * Directory (relative to the base path), namespace (relative to the app namespace)
     * and cache file (relative to the storage path) for each discoverable type.
     */
    protected const TYPES = [
        self::TYPE_COMMANDS => [
            'dir' => '/app/Console/Commands',
            'namespace' => 'Console\\Commands\\',
            'cache' => '/bones/cache/commands.json'
        ],
        self::TYPE_EVENTS => [
            'dir' => '/app/Events',
            'namespace' => 'Events\\',
            'cache' => '/bones/cache/events.json'
        ],
        self::TYPE_FILTERS => [
            'dir' => '/app/Filters',
            'namespace' => 'Filters\\',
            'cache' => '/bones/cache/filters.json'
        ]
    ];

    /**
     * Return the app namespace, with trailing backslash.
     *
     * @return string
     */
    public static function getAppNamespace(): string
    {
        /** @var string|null $namespace */
        $namespace = App::getConfig('app.namespace', 'App\\');

        return rtrim((string)$namespace, '\\') . '\\';
    }

    /**
     * Return absolute directory path for a type.
     *
     * @param string $type
     * @return string
     */
    public static function getDirectory(string $type): string
    {
        return App::basePath(self::TYPES[$type]['dir']);
    }

    /**
     * Return absolute cache file path for a type.
     *
     * @param string $type
     * @return string
     */
    public static function getCacheFile(string $type): string
    {
        return App::storagePath(self::TYPES[$type]['cache']);
    }

    /**
     * Scan the directory of a type and return all fully namespaced class names.
     *
     * @param string $type
     * @return array<string>
     */
    public static function scan(string $type): array
    {

        $dir = self::getDirectory($type);

        if (!is_dir($dir)) {
            return [];
        }

        $prefix = self::getAppNamespace() . self::TYPES[$type]['namespace'];

        $classes = [];

        $list = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));

        /** @var SplFileInfo $item */

        foreach ($list as $item) {

            if ($item->isFile() && $item->getExtension() == 'php') {

                $relative = ltrim(str_replace(DIRECTORY_SEPARATOR, '\\', substr($item->getPathname(), strlen($dir), -4)), '\\');

                $classes[] = $prefix . $relative;

            }

        }

        return $classes;

    }

    /**
     * Return cached class names for a type, or NULL if no valid cache exists.
     *
     * @param string $type
     * @return array<string>|null
     */
    public static function getCached(string $type): ?array
    {

        $file = self::getCacheFile($type);

        if (!is_file($file)) {
            return null;
        }

        $contents = @file_get_contents($file);

        if (!is_string($contents)) {
            return null;
        }

        $cache = json_decode($contents, true);

        if (!is_array($cache)) {
            return null;
        }

        return array_values(array_filter($cache, 'is_string'));

    }

    /**
     * Return class names for a type, using the cache when a valid one exists.
     * A missing or corrupt cache falls back to scanning the directory.
     *
     * @param string $type
     * @return array<string>
     */
    public static function get(string $type): array
    {

        if (!is_dir(self::getDirectory($type))) {
            return [];
        }

        return self::getCached($type) ?? self::scan($type);

    }

}
