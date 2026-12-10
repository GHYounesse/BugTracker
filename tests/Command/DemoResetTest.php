<?php

namespace App\Tests\Command;

use App\Command\SeedDemoDataCommand;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The nightly demo reset: it must only ever run on a site that opted in with DEMO_MODE=1,
 * and when it runs it must leave nothing from the day before.
 * Runs against the *_test database and var/test-uploads, never the real data.
 */
class DemoResetTest extends KernelTestCase
{
    private string $uploads;

    protected function setUp(): void
    {
        $this->uploads = dirname(__DIR__, 2).'/var/test-uploads';
        @mkdir($this->uploads.'/avatars', 0777, true);
    }

    protected function tearDown(): void
    {
        $this->setDemoMode(null);
        parent::tearDown();
    }

    public function testWipeAllRefusesWithoutDemoMode(): void
    {
        $em = $this->boot(false);
        $this->makeVisitor($em);

        $tester = $this->seedWith('--wipe-all');

        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertStringContainsString('DEMO_MODE=1', $tester->getDisplay());
        $this->assertNotNull($em->getRepository(User::class)->findOneBy(['username' => 'visitor']), 'nothing may be deleted');
    }

    public function testProductionRefusesToSeedWithoutDemoMode(): void
    {
        $em = $this->boot(false);
        $this->makeVisitor($em);

        $command = new SeedDemoDataCommand($em, static::getContainer()->get('security.user_password_hasher'), 'prod', false, $this->uploads);
        $tester = new CommandTester($command);
        $tester->execute(['--wipe-all' => true, '--yes' => true]);

        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertStringContainsString('Refusing to seed demo data in the prod environment', $tester->getDisplay());
        $this->assertNotNull($em->getRepository(User::class)->findOneBy(['username' => 'visitor']));
    }

    public function testWipeAllRemovesEverythingVisitorsMadeAndReseeds(): void
    {
        $em = $this->boot(true);
        $this->makeVisitor($em);
        file_put_contents($this->uploads.'/attachment.tmp', 'x');
        file_put_contents($this->uploads.'/avatars/avatar.tmp', 'x');

        $tester = $this->seedWith('--wipe-all');

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        $em->clear();
        $users = $em->getRepository(User::class);
        $this->assertNull($users->findOneBy(['username' => 'visitor']), 'accounts visitors made are gone');
        $this->assertNotNull($users->findOneBy(['username' => 'demo.admin']), 'the demo accounts are back');
        $this->assertSame(5, $users->count(['username' => ['demo.admin', 'demo.owner', 'demo.manager', 'demo.member', 'demo.guest']]));
        $this->assertFileDoesNotExist($this->uploads.'/attachment.tmp');
        $this->assertFileDoesNotExist($this->uploads.'/avatars/avatar.tmp');
    }

    private function boot(bool $demoMode): EntityManagerInterface
    {
        static::ensureKernelShutdown();
        $this->setDemoMode($demoMode ? '1' : null);
        static::bootKernel();

        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function setDemoMode(?string $value): void
    {
        if (null === $value) {
            putenv('DEMO_MODE');
            unset($_SERVER['DEMO_MODE'], $_ENV['DEMO_MODE']);

            return;
        }
        putenv('DEMO_MODE='.$value);
        $_SERVER['DEMO_MODE'] = $_ENV['DEMO_MODE'] = $value;
    }

    private function seedWith(string ...$options): CommandTester
    {
        $application = new Application(static::$kernel);
        $tester = new CommandTester($application->find('app:seed-demo-data'));
        $tester->execute(array_fill_keys($options, true) + ['--yes' => true]);

        return $tester;
    }

    private function makeVisitor(EntityManagerInterface $em): void
    {
        $conn = $em->getConnection();
        foreach ($conn->createSchemaManager()->listTableNames() as $table) {
            $conn->executeStatement(sprintf('TRUNCATE TABLE %s RESTART IDENTITY CASCADE', $table));
        }
        $em->persist((new User())->setUsername('visitor')->setRoles([])->setPassword('x')->setEmail('visitor@example.test'));
        $em->flush();
    }
}
