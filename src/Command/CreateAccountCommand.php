<?php

namespace App\Command;

use App\Security\Account;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\Console\Attribute\{Argument, AsCommand};
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

#[AsCommand(name: 'app:account:create', description: 'Tworzy konto panelu z losowym hasłem.')]
final readonly class CreateAccountCommand
{
    public function __construct(private Connection $db, private PasswordHasherFactoryInterface $hashers)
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
            $this->db->insert('app_users', ['email' => $email, 'name' => $name, 'role' => $role, 'password' => $this->hashers->getPasswordHasher(Account::class)->hash($password)]);
        } catch (UniqueConstraintViolationException) {
            $output->writeln('Konto już istnieje.');

            return Command::FAILURE;
        }
        $output->writeln($password);

        return Command::SUCCESS;
    }
}
