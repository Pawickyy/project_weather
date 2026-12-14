<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'app_users')]
class User
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(type: 'text')]
    public private(set) string $createdAt;

    public function __construct(
        #[ORM\Column(type: 'text', unique: true)]
        public string $email,
        #[ORM\Column(type: 'text')]
        private string $password,
        #[ORM\Column(type: 'text')]
        public string $name,
        #[ORM\Column(type: 'text')]
        public string $role,
        #[ORM\Column(options: ['default' => true])]
        public bool $active = true,
    ) {
        $this->createdAt = gmdate('Y-m-d\TH:i:s\Z');
    }

    public function changePasswordHash(string $hash): void
    {
        $this->password = $hash;
    }

    public function getPassword(): string
    {
        return $this->password;
    }
}
