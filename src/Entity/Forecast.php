<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'forecast_values')]
#[ORM\UniqueConstraint(columns: ['location_id', 'forecast_at'])]
class Forecast
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(type: 'text')]
    public private(set) string $calculatedAt;

    #[ORM\Column(type: 'text')]
    public private(set) string $forecastAt;

    public function __construct(
        \DateTimeImmutable $forecastAt,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public ForecastLocation $location,
        #[ORM\Column]
        public float $temperatureC,
        #[ORM\Column]
        public float $humidityPercent,
        #[ORM\Column]
        public float $windKmh,
        #[ORM\Column]
        public float $precipitationMm,
    ) {
        $this->calculatedAt = gmdate('Y-m-d\TH:i:s\Z');
        $this->setForecastAt($forecastAt);
    }

    public function setForecastAt(\DateTimeImmutable $forecastAt): void
    {
        $this->forecastAt = $forecastAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
