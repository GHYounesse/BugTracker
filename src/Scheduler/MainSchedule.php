<?php

namespace App\Scheduler;

use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;


#[AsSchedule('default')]
final class MainSchedule implements ScheduleProviderInterface
{
    public function __construct(
        private CacheInterface $cache,
        #[Autowire('%env(bool:DEMO_MODE)%')] private bool $demoMode,
        #[Autowire('%env(DEMO_RESET_TIME)%')] private string $demoResetTime = '03:00',
    ) {
    }

    public function getSchedule(): Schedule
    {
        $schedule = (new Schedule())
            ->add(RecurringMessage::every('1 hour', new RunCommandMessage('app:notify-due-soon')));

        if ($this->demoMode) {
            // a typo must stop the worker with a clear message, not silently reset at a surprising hour
            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $this->demoResetTime)) {
                throw new \InvalidArgumentException(sprintf('DEMO_RESET_TIME must look like 03:00 (24-hour, UTC), got "%s".', $this->demoResetTime));
            }

            $schedule->add(RecurringMessage::every(
                '1 day',
                new RunCommandMessage('app:seed-demo-data --wipe-all --yes'),
                from: new \DateTimeImmutable($this->demoResetTime, new \DateTimeZone('UTC')),
            ));
        }

        // remember what already ran, so a worker restart neither repeats nor skips a job
        return $schedule->stateful($this->cache)->processOnlyLastMissedRun(true);
    }
}
