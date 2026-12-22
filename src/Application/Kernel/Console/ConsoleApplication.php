<?php

namespace Bayfront\Bones\Application\Kernel\Console;

use Closure;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Exception\ExceptionInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Symfony Console application which reports the exceptions it catches.
 *
 * Symfony Console catches and renders exceptions thrown by a command,
 * so they never reach the Bones exception handler.
 */
class ConsoleApplication extends Application
{

    protected Closure $on_exception;

    /**
     * @param Closure $on_exception (Executed with the exception as its only parameter)
     */
    public function __construct(Closure $on_exception)
    {
        $this->on_exception = $on_exception;

        parent::__construct();
    }

    public function renderThrowable(Throwable $e, OutputInterface $output): void
    {

        parent::renderThrowable($e, $output);

        // Console exceptions are incorrect usage (e.g. an unknown command or option), not an app error

        if (!$e instanceof ExceptionInterface) {
            ($this->on_exception)($e);
        }

    }

}
