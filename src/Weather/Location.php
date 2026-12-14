<?php

namespace App\Weather;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class Location
{
    public function __construct(
        #[Assert\NotBlank, Assert\Length(max: 200)]
        public string $name = 'Kraków',
        #[Assert\Range(min: 49, max: 54.84)]
        public float $latitude = 50.0647,
        #[Assert\Range(min: 14.1, max: 24.15)]
        public float $longitude = 19.945,
    ) {
    }
}
