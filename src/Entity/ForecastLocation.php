<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'forecast_locations')]
#[ORM\UniqueConstraint(columns: ['latitude', 'longitude'])]
class ForecastLocation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\Column]
        public float $latitude,
        #[ORM\Column]
        public float $longitude,
        #[ORM\Column(type: 'text', nullable: true)]
        public ?string $placeName,
        #[ORM\Column(type: 'text', nullable: true)]
        public ?string $countryCode = null,
        #[ORM\Column(type: 'text', nullable: true)]
        public ?string $timezone = null,
        #[ORM\Column(type: 'text', nullable: true)]
        public ?string $cachedUntil = null,
    ) {
    }
}
