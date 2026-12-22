<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

namespace Bayfront\Bones\Application\Kernel\Console\Commands;

use Bayfront\Bones\Application\Services\Filters\FilterService;
use Bayfront\Bones\Application\Utilities\App;
use Bayfront\Bones\Interfaces\MigrationInterface;
use Bayfront\Container\Container;
use Bayfront\SimplePdo\Db;
use Exception;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;

class MigrateDown extends Command
{

    protected Container $container;
    protected FilterService $filters;
    protected Db $db;

    public function __construct(Container $container, FilterService $filters, Db $db)
    {
        $this->container = $container;
        $this->filters = $filters;
        $this->db = $db;

        parent::__construct();
    }

    /**
     * @return void
     */

    protected function configure(): void
    {

        $this->setName('migrate:down')
            ->setDescription('Rollback database migrations')
            ->addOption('db', null, InputOption::VALUE_REQUIRED)
            ->addOption('batch', null, InputOption::VALUE_REQUIRED)
            ->addOption('force', null, InputOption::VALUE_NONE);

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

        /** @var string|null $batch */
        $batch = $input->getOption('batch');
        $batch = (int)$batch;

        if ($batch == 0) {

            // No batch provided. Get last batch number.

            $batch = $this->db->single("SELECT MAX(batch) AS max FROM $migrations_table");

            if (!$batch) {

                $output->writeln('<info>No migrations found.</info>');
                return Command::SUCCESS;

            }

        }

        /** @var array<array{id: int, name: string, batch: int}> $ran_migrations */
        $ran_migrations = $this->db->select("SELECT id, name, batch FROM $migrations_table WHERE batch >= :batch ORDER BY id DESC", [
            'batch' => $batch
        ]);

        if (empty($ran_migrations)) {
            $output->writeln('<info>No migrations to run.</info>');
            return Command::SUCCESS;
        }

        $rows = [];

        foreach ($ran_migrations as $v) {

            $rows[] = [
                $v['id'],
                $v['name'],
                $v['batch']
            ];

        }

        $output->writeln('<info>Preparing to roll back the following migrations:</info>');

        $table = new Table($output);
        $table->setHeaders(['ID', 'Name', 'Batch'])->setRows($rows);
        $table->render();

        if (!$input->getOption('force')) {

            /** @var QuestionHelper $helper */
            $helper = $this->getHelper('question');
            $question = new ConfirmationQuestion('Continue with this action? [y/n]', false);

            if (!$helper->ask($input, $output, $question)) {

                $output->writeln('<info>Migration aborted!</info>');
                return Command::SUCCESS;
            }

        }

        // Run migrations

        /** @var array<mixed> $known_migrations */
        $known_migrations = $this->filters->doFilter('bones.migrations', []);

        if (empty($known_migrations)) {
            $output->writeln('<info>No known migrations found.</info>');
            return Command::SUCCESS;
        }

        // Array key = name of migration
        foreach ($known_migrations as $k => $known_migration) {

            if (!$known_migration instanceof MigrationInterface) {
                $output->writeln('<error>All migrations must implement MigrationInterface</error>');
                return Command::FAILURE;
            }

            $known_migrations[$known_migration->getName()] = $known_migration;
            unset($known_migrations[$k]);

        }

        /** @var array<string, MigrationInterface> $migrations */
        $migrations = $known_migrations;

        foreach ($ran_migrations as $ran) {

            if (!isset($migrations[$ran['name']])) {
                $output->writeln('<error>Unable to perform migration: Migration does not exist (' . $ran['name'] . ')</error>');
                continue;
            }

            $output->writeln('Running migration: ' . $ran['name']);

            // Run migration

            $migrations[$ran['name']]->down();

            // Remove from migrations table

            $this->db->delete($migrations_table, [
                'id' => $ran['id']
            ]);

        }

        $output->writeln('<info>*** NOTE: To prevent a migration from running in the future, it must be removed from the bones.migrations filter ***</info>');
        $output->writeln('<info>Migration complete!</info>');
        return Command::SUCCESS;

    }

}