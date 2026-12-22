<?php

namespace Bayfront\Bones\Application\Kernel\Console;

use Bayfront\Bones\Application\Utilities\App;
use Bayfront\Bones\Application\Utilities\Constants;
use Bayfront\Bones\Exceptions\ConsoleException;
use Bayfront\Bones\Exceptions\FileAlreadyExistsException;
use Bayfront\Bones\Exceptions\UnableToCopyException;
use Bayfront\Bones\Exceptions\UndefinedConstantException;
use Exception;
use Symfony\Component\Console\Output\OutputInterface;

class ConsoleUtilities
{

    /**
     * Return path to the Bones resources directory.
     *
     * @return string
     * @throws UndefinedConstantException
     */
    public static function getResourcesPath(): string
    {
        /** @var string $path */
        $path = Constants::get('BONES_RESOURCES_PATH');

        return $path;
    }

    /**
     * Return the app namespace, without trailing backslash.
     *
     * @return string
     */
    public static function getAppNamespace(): string
    {
        /** @var string $namespace */
        $namespace = App::getConfig('app.namespace');

        return rtrim($namespace, '\\');
    }

    /**
     * Copy file.
     *
     * @param string $src
     * @param string $dest
     * @return void
     * @throws UnableToCopyException
     * @throws FileAlreadyExistsException
     */
    public static function copyFile(string $src, string $dest): void
    {

        $dir = dirname($dest);

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        if (file_exists($dest)) {
            throw new FileAlreadyExistsException('Unable to copy: file already exists (' . basename($dest) . ')');
        }

        if (!copy($src, $dest)) {
            throw new UnableToCopyException('Unable to copy file (' . basename($dest) . ')');
        }

    }

    /**
     * Replace file contents.
     *
     * @param string $src
     * @param array<string, string> $replacements
     * @return void
     * @throws ConsoleException
     */
    public static function replaceFileContents(string $src, array $replacements): void
    {

        $contents = file_get_contents($src);

        if ($contents === false) {
            throw new ConsoleException('Unable to read file (' . basename($src) . ')');
        }

        $contents = str_replace(array_keys($replacements), array_values($replacements), $contents);

        if (file_put_contents($src, $contents) === false) {
            throw new ConsoleException('Unable to write to file (' . basename($src) . ')');
        }

    }

    /**
     * Atomically write contents to a file, creating its directory if needed.
     *
     * Contents are written to a temporary file which is then renamed,
     * so concurrent readers never see a partially written file.
     *
     * @param string $file
     * @param string $contents
     * @return bool
     */
    public static function writeFileAtomic(string $file, string $contents): bool
    {

        $dir = dirname($file);

        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }

        try {
            $tmp = $dir . '/.' . basename($file) . '.' . bin2hex(random_bytes(6)) . '.tmp';
        } catch (Exception) {
            $tmp = $dir . '/.' . basename($file) . '.' . uniqid('', true) . '.tmp';
        }

        if (@file_put_contents($tmp, $contents) === false) {
            return false;
        }

        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            return false;
        }

        return true;

    }

    /**
     * Is name a valid PHP class name (without namespace)?
     *
     * @param string $name
     * @return bool
     */
    public static function isValidClassName(string $name): bool
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) === 1;
    }

    /*
     * |--------------------------------------------------------------------------
     * | Messages
     * |--------------------------------------------------------------------------
     */

    // ------------------------- Plain -------------------------

    /**
     * @param string $name
     * @param OutputInterface $output
     * @return void
     */
    public static function msgInstalling(string $name, OutputInterface $output): void
    {
        $output->writeln('Installing ' . $name . '...');
    }

    /**
     * @param string $name
     * @param OutputInterface $output
     * @return void
     */

    public static function msgEnvAdding(string $name, OutputInterface $output): void
    {
        $output->writeln('Adding ' . $name . ' to .env...');
    }

    // ------------------------- Info -------------------------

    /**
     * @param string $name
     * @param OutputInterface $output
     * @return void
     */
    public static function msgInstalled(string $name, OutputInterface $output): void
    {
        $output->writeln('<info>' . ucfirst($name) . ' successfully installed!</info>');
    }

    /**
     * @param string $name
     * @param OutputInterface $output
     * @return void
     */
    public static function msgEnvInstalled(string $name, OutputInterface $output): void
    {
        $output->writeln('<info>' . ucfirst($name) . ' successfully added to .env!</info>');
    }

    /**
     * @param string $name
     * @param OutputInterface $output
     * @return void
     */
    public static function msgInstallComplete(string $name, OutputInterface $output): void
    {
        $output->writeln('<info>' . ucfirst($name) . ' installation complete!</info>');
    }

    // ------------------------- Errors -------------------------

    /**
     * @param string $name
     * @param OutputInterface $output
     * @return void
     */
    public static function msgEnvExists(string $name, OutputInterface $output): void
    {
        $output->writeln('<error>Unable to add ' . $name . ' to .env: One or more variables already exist</error>');
    }

    /**
     * @param string $name
     * @param OutputInterface $output
     * @return void
     */
    public static function msgEnvFailedToWrite(string $name, OutputInterface $output): void
    {
        $output->writeln('<error>Unable to add ' . $name . ' to .env: Check permissions and try again.</error>');
    }

    /**
     * @param string $name
     * @param OutputInterface $output
     * @return void
     */
    public static function msgFileExists(string $name, OutputInterface $output): void
    {
        $output->writeln('<error>Skipping ' . $name . ': File already exists</error>');
    }

    /**
     * @param string $name
     * @param OutputInterface $output
     * @return void
     */
    public static function msgUnableToCopy(string $name, OutputInterface $output): void
    {
        $output->writeln('<error>Unable to copy ' . $name . ': Check permissions and try again.</error>');
    }

    /**
     * @param string $name
     * @param OutputInterface $output
     * @return void
     */
    public static function msgFailedToWrite(string $name, OutputInterface $output): void
    {
        $output->writeln('<error>Unable to write to ' . $name . ' file: Check permissions and try again.</error>');
    }

}