<?php

namespace Bayfront\Bones\Application\Kernel\Console\Commands;

use Bayfront\Bones\Application\Utilities\App;
use Exception;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class CacheClear extends Command
{

    public function __construct()
    {
        parent::__construct();
    }

    /**
     * @return void
     */

    protected function configure(): void
    {

        $this->setName('cache:clear')
            ->setDescription('Clear cache')
            ->addOption('commands', null, InputOption::VALUE_NONE, 'Clear console commands cache')
            ->addOption('config', null, InputOption::VALUE_NONE, 'Clear config files cache')
            ->addOption('events', null, InputOption::VALUE_NONE, 'Clear events cache')
            ->addOption('filters', null, InputOption::VALUE_NONE, 'Clear filters cache');
    }

    /**
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     * @throws Exception
     */

    protected function execute(InputInterface $input, OutputInterface $output): int
    {

        $clear_all = false;

        if (!$input->getOption('commands')
            && !$input->getOption('config')
            && !$input->getOption('events')
            && !$input->getOption('filters')) {

            $clear_all = true;

        }

        $caches = [
            'commands' => ['file' => App::storagePath('/bones/cache/commands.json'), 'label' => 'console commands'],
            'config' => ['file' => App::storagePath('/bones/cache/config'), 'label' => 'config files'],
            'events' => ['file' => App::storagePath('/bones/cache/events.json'), 'label' => 'events'],
            'filters' => ['file' => App::storagePath('/bones/cache/filters.json'), 'label' => 'filters']
        ];

        foreach ($caches as $option => $cache) {

            if ($clear_all || $input->getOption($option)) {

                if (is_file($cache['file']) && !unlink($cache['file'])) {
                    $output->writeln('<error>Failed to clear ' . $cache['label'] . ' cache: Unable to remove file (' . $cache['file'] . ')</error>');
                    return Command::FAILURE;
                }

                $output->writeln('<info>Successfully cleared ' . $cache['label'] . ' cache!</info>');

            }

        }

        return Command::SUCCESS;

    }

}