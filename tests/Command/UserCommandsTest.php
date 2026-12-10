<?php

namespace App\Tests\Command;

use App\Entity\LoginEvent;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class UserCommandsTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    protected function setUp(): void
    {
        self::bootKernel();
        $connection = $this->entityManager()->getConnection();
        $connection->executeStatement('DELETE FROM login_event');
        $connection->executeStatement('DELETE FROM `user`');
        self::mockTime('2026-12-10 12:00:00');
    }

    public function testUserBecomesAdminAndPlayerAgain(): void
    {
        $this->createUser('anna@example.com');

        $tester = $this->command('app:user:role');
        $tester->execute(['email' => 'Anna@example.com', 'group' => 'admin']);
        $tester->assertCommandIsSuccessful();
        self::assertSame(['ROLE_ADMIN', 'ROLE_USER'], $this->reloadUser()->getRoles());

        $tester->execute(['email' => 'anna@example.com', 'group' => 'player']);
        self::assertSame(['ROLE_USER'], $this->reloadUser()->getRoles());
    }

    public function testUnknownUserOrGroupFails(): void
    {
        $this->createUser('anna@example.com');
        $tester = $this->command('app:user:role');

        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'bert@example.com', 'group' => 'admin']));
        self::assertSame(Command::INVALID, $tester->execute(['email' => 'anna@example.com', 'group' => 'chef']));
        self::assertFalse($this->reloadUser()->isAdmin());
    }

    public function testPruneDeletesLoginLogEntriesOlderThan90Days(): void
    {
        $user = $this->createUser('anna@example.com');
        foreach (['2026-09-01', '2026-09-20', '2026-12-09'] as $date) {
            $this->entityManager()->persist(new LoginEvent($user, new \DateTimeImmutable($date), true, '127.0.0.0', null));
        }
        $this->entityManager()->flush();

        $tester = $this->command('app:login-log:prune');
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Deleted 1 login log entries', $tester->getDisplay());
        self::assertSame(2, $this->entityManager()->getRepository(LoginEvent::class)->count());
    }

    private function command(string $name): CommandTester
    {
        return new CommandTester(new Application(self::$kernel)->find($name));
    }

    private function createUser(string $email): User
    {
        $user = new User(new \DateTimeImmutable('2026-12-01'));
        $user->setEmail($email);
        $user->setPlayerName('Anna');
        $this->entityManager()->persist($user);
        $this->entityManager()->flush();

        return $user;
    }

    private function reloadUser(): User
    {
        $this->entityManager()->clear();

        return $this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'anna@example.com']) ?? throw new \LogicException('No user.');
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
