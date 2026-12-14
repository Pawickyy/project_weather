<?php

namespace App\Security;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

final readonly class AccountProvider implements UserProviderInterface
{
    public function __construct(private EntityManagerInterface $manager)
    {
    }

    public function loadUserByIdentifier(string $identifier): Account
    {
        return $this->account($this->manager->getRepository(User::class)->findOneBy(['email' => trim($identifier), 'active' => true]));
    }

    public function refreshUser(UserInterface $user): Account
    {
        if (!$user instanceof Account) {
            throw new UnsupportedUserException();
        }

        return $this->account($this->manager->getRepository(User::class)->findOneBy(['id' => $user->id, 'active' => true]));
    }

    public function supportsClass(string $class): bool
    {
        return Account::class === $class;
    }

    private function account(?User $row): Account
    {
        if (!$row) {
            throw new UserNotFoundException();
        }

        return new Account($row->id, $row->email, $row->name, $row->role, $row->getPassword());
    }
}
