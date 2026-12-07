<?php

namespace App\Security;

use Doctrine\DBAL\Connection;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

final readonly class AccountProvider implements UserProviderInterface
{
    public function __construct(private Connection $db)
    {
    }

    public function loadUserByIdentifier(string $identifier): Account
    {
        return $this->account($this->db->fetchAssociative('SELECT * FROM app_users WHERE email = ? AND active = 1', [trim($identifier)]));
    }

    public function refreshUser(UserInterface $user): Account
    {
        if (!$user instanceof Account) {
            throw new UnsupportedUserException();
        }

        return $this->account($this->db->fetchAssociative('SELECT * FROM app_users WHERE id = ? AND active = 1', [$user->id]));
    }

    public function supportsClass(string $class): bool
    {
        return Account::class === $class;
    }

    private function account(array|false $row): Account
    {
        if (!$row) {
            throw new UserNotFoundException();
        }

        return new Account($row['id'], $row['email'], $row['name'], $row['role'], $row['password']);
    }
}
