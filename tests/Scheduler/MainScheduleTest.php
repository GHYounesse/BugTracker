<?php

namespace App\Tests\Scheduler;

use App\Scheduler\MainSchedule;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

class MainScheduleTest extends TestCase
{
    public function testOnlyTheDueSoonReminderRunsOnARealInstallation(): void
    {
        $jobs = $this->jobs(false);

        $this->assertCount(1, $jobs);
        $this->assertStringContainsString('app:notify-due-soon', $jobs[0]);
    }

    public function testDemoSiteAlsoResetsEverythingNightly(): void
    {
        $jobs = $this->jobs(true);

        $this->assertCount(2, $jobs);
        $this->assertStringContainsString('app:notify-due-soon', $jobs[0]);
        $this->assertStringContainsString('app:seed-demo-data --wipe-all --yes', $jobs[1]);
    }

    public function testResetTimeComesFromTheSetting(): void
    {
        $schedule = (new MainSchedule(new ArrayAdapter(), true, '01:30'))->getSchedule();

        $demoJob = array_values($schedule->getRecurringMessages())[1];
        $next = $demoJob->getTrigger()->getNextRunDate(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $this->assertSame('01:30', $next->setTimezone(new \DateTimeZone('UTC'))->format('H:i'));
    }

    /** @return string[] */
    public static function badTimes(): array
    {
        return [['3am'], ['25:00'], ['03:60'], ['3:00'], [''], ['03:00:00']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badTimes')]
    public function testMalformedResetTimeStopsTheWorkerWithAClearMessage(string $time): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('DEMO_RESET_TIME must look like 03:00');

        (new MainSchedule(new ArrayAdapter(), true, $time))->getSchedule();
    }

    public function testResetTimeIsNotValidatedWhenDemoModeIsOff(): void
    {
        $this->assertCount(1, (new MainSchedule(new ArrayAdapter(), false, 'garbage'))->getSchedule()->getRecurringMessages());
    }

    /** @return string[] */
    private function jobs(bool $demoMode): array
    {
        $schedule = (new MainSchedule(new ArrayAdapter(), $demoMode))->getSchedule();

        return array_map(static fn ($recurring): string => (string) $recurring->getProvider(), array_values($schedule->getRecurringMessages()));
    }
}
