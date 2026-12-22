<?php

namespace Bayfront\Bones\Application\Kernel\Console\Commands;

use Bayfront\ArrayHelpers\Arr;
use Bayfront\Bones\Application\Services\Filters\FilterService;
use Bayfront\Bones\Interfaces\FilterSubscriberInterface;
use Exception;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class FilterList extends Command
{

    protected FilterService $filters;

    public function __construct(FilterService $filters)
    {
        $this->filters = $filters;
        parent::__construct();
    }

    /**
     * @return void
     */

    protected function configure(): void
    {

        $this->setName('filter:list')
            ->setDescription('List all filter subscriptions')
            ->addOption('filter', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY)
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

        $subscriptions = $this->filters->getSubscriptions();

        $return = [];

        /** @var array<string> $return_subscriptions */
        $return_subscriptions = $input->getOption('filter');

        // Lowercase all as in_array is case-sensitive

        foreach ($return_subscriptions as $k => $v) {
            $return_subscriptions[$k] = strtolower($v);
        }

        foreach ($subscriptions as $filter => $subscription) {

            // Lowercase method as in_array is case-sensitive

            if ((empty($return_subscriptions) || in_array(strtolower((string)$filter), $return_subscriptions))
                && is_array($subscription)) {

                /** @var array{function: mixed, priority: int} $queue */

                foreach ($subscription as $queue) {

                    $callable = $queue['function'];

                    if (is_string($callable)) {

                        $function = $callable;

                    } else if (is_array($callable)
                        && isset($callable[0], $callable[1])
                        && $callable[0] instanceof FilterSubscriberInterface
                        && is_string($callable[1])) {

                        $function = get_class($callable[0]) . '::' . $callable[1];

                    } else {

                        $function = '[' . strtoupper(gettype($callable)) . ']';

                    }

                    $return[] = [
                        'subscription' => $function,
                        'filter' => $filter,
                        'priority' => $queue['priority']
                    ];

                }

            }

        }

        // Sort

        /** @var string|null $sort */
        $sort = $input->getOption('sort');
        $sort = strtolower((string)$sort);

        if ($sort == 'filter') {
            $return = Arr::multisort($return, 'filter');
        } else if ($sort == 'priority') {
            $return = Arr::multisort($return, 'priority');
        } else { // Subscription
            $return = Arr::multisort($return, 'subscription');
        }

        // Return

        if ($input->getOption('json')) {
            $output->writeLn((string)json_encode($return));
        } else {

            if (empty($return)) {
                $output->writeln('<info>No filter subscriptions found.</info>');
            } else {

                $rows = [];

                foreach ($return as $v) {

                    $rows[] = [
                        $v['subscription'],
                        $v['filter'],
                        $v['priority']
                    ];

                }

                $table = new Table($output);
                $table->setHeaders(['Subscription', 'Filter', 'Priority'])->setRows($rows);
                $table->render();

            }

        }

        return Command::SUCCESS;

    }

}