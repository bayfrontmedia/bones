<?php

namespace Bayfront\Bones\Application\Kernel\Console\Commands;

use Bayfront\Bones\Application\Kernel\ClassDiscovery;
use Bayfront\Bones\Application\Kernel\Console\ConsoleUtilities;
use Bayfront\Bones\Application\Utilities\App;
use Bayfront\Encryptor\Encryptor;
use Exception;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class CacheSave extends Command
{

    protected Encryptor $encryptor;

    public function __construct(Encryptor $encryptor)
    {
        $this->encryptor = $encryptor;

        parent::__construct();
    }

    /**
     * @return void
     */

    protected function configure(): void
    {

        $this->setName('cache:save')
            ->setDescription('Save cache')
            ->addOption('commands', null, InputOption::VALUE_NONE, 'Cache console commands')
            ->addOption('config', null, InputOption::VALUE_NONE, 'Cache config files')
            ->addOption('events', null, InputOption::VALUE_NONE, 'Cache events')
            ->addOption('filters', null, InputOption::VALUE_NONE, 'Cache filters');
    }

    /**
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     * @throws Exception
     */

    protected function execute(InputInterface $input, OutputInterface $output): int
    {

        $save_all = false;

        if (!$input->getOption('commands')
            && !$input->getOption('config')
            && !$input->getOption('events')
            && !$input->getOption('filters')) {

            $save_all = true;

        }

        // ------------------------- Commands -------------------------

        if ($save_all || $input->getOption('commands')) {

            $output->writeln('<info>Caching console commands...</info>');

            if (!$this->saveClasses(ClassDiscovery::TYPE_COMMANDS, $count)) {
                $output->writeln('<error>Failed to cache console commands: Unable to create file (' . ClassDiscovery::getCacheFile(ClassDiscovery::TYPE_COMMANDS) . ') </error>');
                return Command::FAILURE;
            }

            $output->writeln('<info>' . $count . ' console commands cached successfully!</info>');

        }

        // ------------------------- Config -------------------------

        if ($save_all || $input->getOption('config')) {

            $output->writeln('<info>Caching config files...</info>');

            $dir = App::configPath();

            $config = [];

            $cache_dest = App::storagePath('/bones/cache/config');

            if (is_dir($dir)) {

                /*
                 * Only top-level files are cached, as only these
                 * can be read using App::getConfig().
                 */

                foreach (glob(rtrim($dir, '/') . '/*.php') ?: [] as $file) {

                    $contents = require($file);

                    if (is_array($contents)) { // Valid format
                        $config[basename($file, '.php')] = $contents;
                    }

                }

                $json = json_encode($config);

                if ($json === false || !ConsoleUtilities::writeFileAtomic($cache_dest, $this->encryptor->encryptString($json))) {
                    $output->writeln('<error>Failed to cache config files: Unable to create file (' . $cache_dest . ') </error>');
                    return Command::FAILURE;
                }

            } else if (is_file($cache_dest)) {
                unlink($cache_dest);
            }

            $output->writeln('<info>' . count($config) . ' config files cached successfully!</info>');

        }

        // ------------------------- Events -------------------------

        if ($save_all || $input->getOption('events')) {

            $output->writeln('<info>Caching events...</info>');

            if (!$this->saveClasses(ClassDiscovery::TYPE_EVENTS, $count)) {
                $output->writeln('<error>Failed to cache events: Unable to create file (' . ClassDiscovery::getCacheFile(ClassDiscovery::TYPE_EVENTS) . ') </error>');
                return Command::FAILURE;
            }

            $output->writeln('<info>' . $count . ' events cached successfully!</info>');

        }

        // ------------------------- Filters -------------------------

        if ($save_all || $input->getOption('filters')) {

            $output->writeln('<info>Caching filters...</info>');

            if (!$this->saveClasses(ClassDiscovery::TYPE_FILTERS, $count)) {
                $output->writeln('<error>Failed to cache filters: Unable to create file (' . ClassDiscovery::getCacheFile(ClassDiscovery::TYPE_FILTERS) . ') </error>');
                return Command::FAILURE;
            }

            $output->writeln('<info>' . $count . ' filters cached successfully!</info>');

        }

        return Command::SUCCESS;

    }

    /**
     * Discover and cache classes of a given type.
     * If the directory for the type does not exist, the cache is removed.
     *
     * @param string $type
     * @param int|null $count (Number of classes cached)
     * @return bool
     */

    protected function saveClasses(string $type, ?int &$count = 0): bool
    {

        $count = 0;

        $cache_dest = ClassDiscovery::getCacheFile($type);

        if (!is_dir(ClassDiscovery::getDirectory($type))) {

            if (is_file($cache_dest)) {
                unlink($cache_dest);
            }

            return true;

        }

        $classes = ClassDiscovery::scan($type);

        $json = json_encode($classes);

        if ($json === false || !ConsoleUtilities::writeFileAtomic($cache_dest, $json)) {
            return false;
        }

        $count = count($classes);

        return true;

    }

}
