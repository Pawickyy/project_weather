<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'weather_stations')]
class Station
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\Column(type: 'text', unique: true)]
        public string $code,
        #[ORM\Column]
        public float $latitude,
        #[ORM\Column]
        public float $longitude,
        #[ORM\Column(nullable: true)]
        public ?float $elevationM = null,
        #[ORM\Column(options: ['default' => true])]
        public bool $active = true,
    ) {
    }
}
