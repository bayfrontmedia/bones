<?php

namespace App\Console\Commands;

use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TypeError;

/**
 * Exits with the given code, or throws the given type of exception.
 */
class Example extends Command
{

    protected function configure(): void
    {
        $this->setName('example')
            ->addArgument('result', InputArgument::REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {

        /** @var string $result */
        $result = $input->getArgument('result');

        return match ($result) {
            'exception' => throw new RuntimeException('Command exception'),
            'error' => throw new TypeError('Command error'),
            default => (int)$result
        };

    }

}
