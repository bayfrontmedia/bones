<?php

namespace Bayfront\Bones\Application\Kernel\Console\Commands;

use Bayfront\Bones\Application\Kernel\ClassDiscovery;
use Bayfront\Bones\Application\Utilities\App;
use Bayfront\Encryptor\Encryptor;
use Exception;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class CacheList extends Command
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

        $this->setName('cache:list')
            ->setDescription('List contents of cache')
            ->addOption('type', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY)
            ->addOption('json', null, InputOption::VALUE_NONE);

    }

    /**
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     * @throws Exception
     */

    protected function execute(InputInterface $input, OutputInterface $output): int
    {

        $return = [];

        /** @var array<string> $return_types */
        $return_types = $input->getOption('type');

        if (is_file(App::storagePath('/bones/cache/config'))) {

            if (empty($return_types) || in_array('config', $return_types)) {

                try {
                    $configs = json_decode($this->encryptor->decryptString((string)file_get_contents(App::storagePath('/bones/cache/config'))), true);
                } catch (Exception) {
                    $configs = null;
                }

                if (!is_array($configs)) {
                    $output->writeln('<error>Unable to read config cache: File is invalid or was encrypted using a different key</error>');
                    $configs = [];
                }

                foreach (array_keys($configs) as $config) {

                    $return[] = [
                        'type' => 'Config',
                        'value' => $config
                    ];

                }

            }

        }

        if (is_file(App::storagePath('/bones/cache/commands.json'))) {

            if (empty($return_types) || in_array('commands', $return_types)) {

                $commands = ClassDiscovery::getCached(ClassDiscovery::TYPE_COMMANDS) ?? [];

                foreach ($commands as $command) {

                    $return[] = [
                        'type' => 'Command',
                        'value' => $command
                    ];

                }

            }

        }

        if (is_file(App::storagePath('/bones/cache/events.json'))) {

            if (empty($return_types) || in_array('events', $return_types)) {

                $events = ClassDiscovery::getCached(ClassDiscovery::TYPE_EVENTS) ?? [];

                foreach ($events as $event) {

                    $return[] = [
                        'type' => 'Event',
                        'value' => $event
                    ];

                }

            }

        }

        if (is_file(App::storagePath('/bones/cache/filters.json'))) {

            if (empty($return_types) || in_array('filters', $return_types)) {

                $filters = ClassDiscovery::getCached(ClassDiscovery::TYPE_FILTERS) ?? [];

                foreach ($filters as $filter) {

                    $return[] = [
                        'type' => 'Filter',
                        'value' => $filter
                    ];

                }

            }

        }

        // Return

        if ($input->getOption('json')) {
            $output->writeLn((string)json_encode($return));
        } else {

            if (empty($return)) {
                $output->writeln('<info>No cached items found.</info>');
            } else {

                $rows = [];

                foreach ($return as $v) {

                    $rows[] = [
                        $v['type'],
                        $v['value']
                    ];

                }

                $table = new Table($output);
                $table->setHeaders(['Type', 'Value'])->setRows($rows);
                $table->render();

            }

        }

        return Command::SUCCESS;
    }

}