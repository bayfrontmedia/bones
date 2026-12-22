<?php

namespace Bayfront\Bones\Tests;

use Bayfront\Bones\Application\Utilities\App;
use Bayfront\Bones\Application\Utilities\Constants;
use Bayfront\Bones\Bones;
use Bayfront\Bones\BonesConstructor;
use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionProperty;
use RuntimeException;
use SplFileInfo;

/**
 * Creates a copy of the fixture app in a temporary directory for each test.
 */
abstract class BonesTestCase extends TestCase
{

    protected string $dir;

    protected function setUp(): void
    {

        $this->dir = sys_get_temp_dir() . '/bones-tests-' . bin2hex(random_bytes(6));

        $this->copyDir(__DIR__ . '/Fixtures/app', $this->dir);

        $this->resetState();

    }

    protected function tearDown(): void
    {

        $this->resetState();

        $this->removeDir($this->dir);

    }

    /**
     * Create Bones without starting it, and define the constants needed to use the App class.
     */
    protected function createBones(): Bones
    {

        $bones = new Bones(new BonesConstructor([
            'base_path' => $this->dir,
            'public_path' => $this->dir . '/public'
        ]));

        Constants::define('APP_CONFIG_PATH', $this->dir . '/config');
        Constants::define('APP_STORAGE_PATH', $this->dir . '/storage');

        return $bones;

    }

    /**
     * Run the fixture app in its own process.
     *
     * @param array<int, string> $args
     * @param array<string, string> $env
     * @return array{code: int, output: string, status: string, events: array<int, string>}
     */
    protected function runApp(array $args, array $env = []): array
    {

        $this->removeFile($this->dir . '/events.log');
        $this->removeFile($this->dir . '/status.log');

        $process = proc_open(
            array_merge([PHP_BINARY, $this->dir . '/run.php'], $args),
            [
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w']
            ],
            $pipes,
            $this->dir,
            array_merge(getenv(), [
                'TEST_AUTOLOAD' => dirname(__DIR__) . '/vendor/autoload.php'
            ], $env)
        );

        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start process');
        }

        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);

        fclose($pipes[1]);
        fclose($pipes[2]);

        return [
            'code' => proc_close($process),
            'output' => $output,
            'status' => $this->readFile($this->dir . '/status.log'),
            'events' => array_values(array_filter(explode("\n", $this->readFile($this->dir . '/events.log'))))
        ];

    }

    /**
     * @param array<string, string> $env
     * @return array{code: int, output: string, status: string, events: array<int, string>}
     */
    protected function runHttp(string $path, array $env = []): array
    {
        return $this->runApp([App::INTERFACE_HTTP, $path], $env);
    }

    /**
     * @param array<int, string> $args
     * @param array<string, string> $env
     * @return array{code: int, output: string, status: string, events: array<int, string>}
     */
    protected function runCli(array $args, array $env = []): array
    {
        return $this->runApp(array_merge([App::INTERFACE_CLI], $args), $env);
    }

    protected function readFile(string $file): string
    {
        return is_file($file) ? (string)file_get_contents($file) : '';
    }

    protected function writeFile(string $file, string $contents): void
    {

        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0755, true);
        }

        file_put_contents($file, $contents);

    }

    private function removeFile(string $file): void
    {
        if (is_file($file)) {
            unlink($file);
        }
    }

    /**
     * Constants and config values are static, so they must be cleared between tests.
     */
    private function resetState(): void
    {

        foreach (array_keys(Constants::getAll()) as $key) {
            Constants::remove($key);
        }

        (new ReflectionProperty(App::class, 'config'))->setValue(null, []);
        (new ReflectionProperty(App::class, 'config_cached'))->setValue(null, false);
        (new ReflectionProperty(App::class, 'config_cache_checked'))->setValue(null, false);

    }

    private function copyDir(string $src, string $dest): void
    {

        mkdir($dest);

        /** @var SplFileInfo $item */

        foreach (new FilesystemIterator($src, FilesystemIterator::SKIP_DOTS) as $item) {

            $path = $dest . '/' . $item->getFilename();

            $item->isDir() ? $this->copyDir($item->getPathname(), $path) : copy($item->getPathname(), $path);

        }

    }

    private function removeDir(string $dir): void
    {

        $list = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        /** @var SplFileInfo $item */

        foreach ($list as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($dir);

    }

}
