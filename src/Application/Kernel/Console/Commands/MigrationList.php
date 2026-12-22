<?php

namespace Bayfront\Bones\Application\Kernel\Console\Commands;

use Bayfront\ArrayHelpers\Arr;
use Bayfront\Bones\Application\Utilities\App;
use Bayfront\SimplePdo\Db;
use Exception;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class MigrationList extends Command
{

    protected Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
        parent::__construct();
    }

    /**
     * @return void
     */

    protected function configure(): void
    {

        $this->setName('migration:list')
            ->setDescription('List all migrations which have ran')
            ->addOption('db', null, InputOption::VALUE_REQUIRED)
            ->addOption('sort', null, InputOption::VALUE_REQUIRED)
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

        $migrations_table = App::getConfig('app.migrations_table', 'migrations');

        if (!is_string($migrations_table) || preg_match('/^[A-Za-z0-9_]+(\.[A-Za-z0-9_]+)?$/', $migrations_table) !== 1) {
            $output->writeln('<error>Invalid migrations table name: Only letters, numbers, underscores and an optional schema prefix are allowed</error>');
            return Command::FAILURE;
        }

        /** @var string|null $db */
        $db = $input->getOption('db');
        $db = (string)$db;

        if ($db !== '') {
            $this->db->useConnection($db);
        }

        try {
            /** @var array<array{id: int, name: string, batch: int}> $return */
            $return = $this->db->select("SELECT id, name, batch FROM $migrations_table ORDER BY batch, name");
        } catch (Exception) {
            $output->writeln('<info>No migrations found: Valid migrations table does not exist.</info>');
            return Command::SUCCESS;
        }

        /** @var string|null $sort */
        $sort = $input->getOption('sort');
        $sort = strtolower((string)$sort);

        if ($sort == 'id') {
            $return = Arr::multisort($return, 'id');
        } else if ($sort == 'name') {
            $return = Arr::multisort($return, 'name');
        }

        // Return

        if ($input->getOption('json')) {
            $output->writeLn((string)json_encode($return));
        } else {

            if (empty($return)) {
                $output->writeln('<info>No migrations found.</info>');
            } else {

                $rows = [];

                foreach ($return as $v) {

                    $rows[] = [
                        $v['id'],
                        $v['name'],
                        $v['batch']
                    ];

                }

                $table = new Table($output);
                $table->setHeaders(['ID', 'Name', 'Batch'])->setRows($rows);
                $table->render();

            }

        }

        return Command::SUCCESS;

    }

}