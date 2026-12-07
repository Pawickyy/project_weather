<?php

namespace App\Weather;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class Location
{
    public function __construct(
        #[Assert\NotBlank, Assert\Length(max: 200)]
        public string $name = 'Kraków',
        #[Assert\Range(min: -90, max: 90)]
        public float $latitude = 50.0647,
        #[Assert\Range(min: -180, max: 180)]
        public float $longitude = 19.945,
    ) {
    }
}
