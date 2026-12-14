<?php

namespace App\Command;

use App\Entity\User;
use App\Security\Account;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\{Argument, AsCommand};
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

#[AsCommand(name: 'app:account:create', description: 'Tworzy konto panelu z losowym hasłem.')]
final readonly class CreateAccountCommand
{
    public function __construct(private EntityManagerInterface $manager, private PasswordHasherFactoryInterface $hashers)
    {
    }

    public function __invoke(#[Argument] string $email, #[Argument] string $role, #[Argument] string $name, OutputInterface $output): int
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($role, ['admin', 'meteorologist'], true) || '' === trim($name)) {
            $output->writeln('Podaj e-mail, rolę (admin lub meteorologist) i nazwę.');

            return Command::INVALID;
        }
        $password = bin2hex(random_bytes(12));
        try {
            $hash = $this->hashers->getPasswordHasher(Account::class)->hash($password);
            $this->manager->persist(new User($email, $hash, $name, $role));
            $this->manager->flush();
        } catch (UniqueConstraintViolationException) {
            $output->writeln('Konto już istnieje.');

            return Command::FAILURE;
        }
        $output->writeln($password);

        return Command::SUCCESS;
    }
}
