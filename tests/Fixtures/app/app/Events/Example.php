<?php

namespace App\Events;

use Bayfront\Bones\Application\Services\Events\EventSubscription;
use Bayfront\Bones\Interfaces\EventSubscriberInterface;
use Bayfront\CronScheduler\Cron;
use RuntimeException;

/**
 * Logs the name of each event, in the order they are executed.
 */
class Example implements EventSubscriberInterface
{

    private const EVENTS = [
        'bones.down',
        'bones.up',
        'bones.start',
        'app.bootstrap',
        'app.cli',
        'app.schedule.start',
        'app.schedule.end',
        'app.http',
        'app.dispatch',
        'app.controller',
        'app.model',
        'app.service',
        'bones.exception',
        'bones.end'
    ];

    public function getSubscriptions(): array
    {

        $subscriptions = [
            new EventSubscription('app.schedule.start', [$this, 'addJob'], 5)
        ];

        foreach (self::EVENTS as $event) {

            $subscriptions[] = new EventSubscription($event, function () use ($event): void {

                file_put_contents(dirname(__DIR__, 2) . '/events.log', $event . "\n", FILE_APPEND);

                if (getenv('TEST_THROW_EVENT') === $event) {
                    throw new RuntimeException('Thrown by ' . $event);
                }

            });

        }

        return $subscriptions;

    }

    public function addJob(Cron $scheduler): void
    {
        $scheduler->call('example-job', function (): string {
            return 'job';
        });
    }

}
