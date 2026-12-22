<?php

namespace Bayfront\Bones\Application\Kernel\Console\Commands;

use Bayfront\ArrayHelpers\Arr;
use Bayfront\RouteIt\Router;
use Exception;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class RouteList extends Command
{

    protected Router $router;

    public function __construct(Router $router)
    {

        $this->router = $router;

        parent::__construct();
    }

    /**
     * @return void
     */

    protected function configure(): void
    {

        $this->setName('route:list')
            ->setDescription('List all routes')
            ->addOption('method', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY)
            ->addOption('host', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY)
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

        $routes = $this->router->getRoutes();

        $return = [];

        /** @var array<string> $return_methods */
        $return_methods = $input->getOption('method');
        /** @var array<string> $return_hosts */
        $return_hosts = $input->getOption('host');

        // Lowercase all as in_array is case-sensitive

        foreach ($return_methods as $k => $v) {
            $return_methods[$k] = strtolower($v);
        }

        foreach ($routes as $method => $hosts) {

            // Rename key assigned by Route It library

            if ($method == 'named_routes') {
                $method = 'named';
            }

            // Lowercase method as in_array is case-sensitive

            if (empty($return_methods) || in_array(strtolower($method), $return_methods)) {

                foreach ($hosts as $host => $paths) {

                    if (empty($return_hosts) || in_array($host, $return_hosts)) {

                        foreach ($paths as $path => $route) {

                            $name = $route['name'] ?? '';

                            $dest = $route['destination'] ?? null;

                            if (!$dest) {
                                $destination = '';
                            } else if (is_string($dest)) {
                                $destination = $dest;
                            } else if (is_array($dest)
                                && isset($dest[0]) && is_string($dest[0])
                                && isset($dest[1]) && is_string($dest[1])) {
                                $destination = $dest[0] . ':' . $dest[1];
                            } else {
                                $destination = '[' . strtoupper(gettype($dest)) . ']';
                            }

                            $return[] = [
                                'method' => $method,
                                'host' => $host,
                                'path' => $path,
                                'name' => $name,
                                'destination' => $destination
                            ];

                        }

                    }

                }

            }

        }

        // Sort

        /** @var string|null $sort */
        $sort = $input->getOption('sort');
        $sort = strtolower((string)$sort);

        if ($sort == 'host') {
            $return = Arr::multisort($return, 'host');
        } else if ($sort == 'path') {
            $return = Arr::multisort($return, 'path');
        } else if ($sort == 'name') {
            $return = Arr::multisort($return, 'name');
        } else if ($sort == 'destination') {
            $return = Arr::multisort($return, 'destination');
        } else { // Method
            $return = Arr::multisort($return, 'method');
        }

        // Return

        if ($input->getOption('json')) {
            $output->writeLn((string)json_encode($return));
        } else {

            if (empty($return)) {
                $output->writeln('<info>No routes found.</info>');
            } else {

                $rows = [];

                foreach ($return as $v) {

                    $rows[] = [
                        $v['method'],
                        $v['host'],
                        $v['path'],
                        $v['name'],
                        $v['destination']
                    ];

                }

                $table = new Table($output);
                $table->setHeaders(['Request method', 'Host', 'Path', 'Name', 'Destination'])->setRows($rows);
                $table->render();

            }

        }

        return Command::SUCCESS;
    }

}