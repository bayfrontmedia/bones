<?php

namespace Bayfront\Bones\Application\Kernel\Console\Commands;

use Bayfront\Bones\Application\Kernel\Console\ConsoleUtilities;
use Bayfront\Bones\Application\Services\Events\EventService;
use Bayfront\Bones\Application\Utilities\App;
use Exception;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Down extends Command
{

    protected EventService $events;

    public function __construct(EventService $events, ?string $name = null)
    {
        $this->events = $events;
        parent::__construct($name);
    }

    /**
     * @return void
     */

    protected function configure(): void
    {

        $this->setName('down')
            ->setDescription('Put Bones into maintenance mode')
            ->addOption('allow', null, InputOption::VALUE_REQUIRED, 'Comma-separated IP\'s to allow')
            ->addOption('message', null, InputOption::VALUE_REQUIRED, 'Message to be returned');

    }

    /**
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     * @throws Exception
     */

    protected function execute(InputInterface $input, OutputInterface $output): int
    {

        $json = [];

        /** @var string|null $allow */
        $allow = $input->getOption('allow');

        if ($allow) {

            // Sanitize
            $json['allow'] = array_values(array_filter(array_map('trim', explode(',', $allow)), function (string $ip): bool {
                return $ip !== '';
            }));

        }

        $message = $input->getOption('message');

        if ($message) {
            $json['message'] = $message;
        }

        $dest = App::storagePath('/bones/down.json');

        $encoded = json_encode($json);

        if ($encoded === false || !ConsoleUtilities::writeFileAtomic($dest, $encoded)) {
            $output->writeln('<error>Failed to enter maintenance mode: Unable to create file (' . $dest . ') </error>');
            return Command::FAILURE;
        }

        $this->events->doEvent('bones.down', $json);

        $output->writeln('<info>Successfully entered maintenance mode!</info>');
        return Command::SUCCESS;

    }

}