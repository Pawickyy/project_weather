<?php

namespace App\Security;

use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class Account implements UserInterface, PasswordAuthenticatedUserInterface
{
    public function __construct(
        public int $id,
        private string $email,
        public string $name,
        private string $role,
        private string $password,
    ) {
    }

    public function getRoles(): array
    {
        return ['ROLE_'.strtoupper($this->role)];
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function __serialize(): array
    {
        return ['id' => $this->id, 'email' => $this->email, 'name' => $this->name, 'role' => $this->role, 'password' => hash('crc32c', $this->password)];
    }
}
