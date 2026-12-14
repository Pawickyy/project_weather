<?php

namespace App\Weather;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class NearbyPlace
{
    private ?array $grid = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%/database/places-pl.json')]
        private readonly string $path,
    ) {
    }

    public function nearest(float $latitude, float $longitude): ?string
    {
        $this->grid ??= json_decode(file_get_contents($this->path), true, flags: JSON_THROW_ON_ERROR);
        $lat = (int) floor($latitude * 10);
        $lon = (int) floor($longitude * 10);
        $nearest = null;
        $limit = 20.0;
        // A 20 km radius spans at most 0.18° latitude and 0.32° longitude in Poland.
        for ($i = $lat - 2; $i <= $lat + 2; ++$i) {
            for ($j = $lon - 4; $j <= $lon + 4; ++$j) {
                foreach ($this->grid[$i.':'.$j] ?? [] as [$y, $x, $name]) {
                    $km = 111.195 * hypot($latitude - $y, ($longitude - $x) * cos(deg2rad(($latitude + $y) / 2)));
                    if ($km < $limit) {
                        $nearest = $name;
                        $limit = $km;
                    }
                }
            }
        }

        return $nearest;
    }
}
