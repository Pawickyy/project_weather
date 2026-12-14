<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'weather_samples')]
#[ORM\UniqueConstraint(columns: ['station_id', 'observed_at'])]
class WeatherSample
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) int $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public private(set) Station $station;

    #[ORM\Column(type: 'text')]
    public private(set) string $observedAt;

    #[ORM\Column]
    public private(set) float $temperatureC;

    #[ORM\Column]
    public private(set) float $humidityPercent;

    #[ORM\Column]
    public private(set) float $windKmh;

    #[ORM\Column]
    public private(set) float $precipitationMm;

    #[ORM\Column(type: 'text')]
    public private(set) string $updatedAt;
}
