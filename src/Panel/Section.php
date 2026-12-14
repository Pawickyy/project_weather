<?php

namespace App\Panel;

use App\Entity\{Forecast, Station, User};

enum Section: string
{
    case Users = 'users';
    case Stations = 'stations';
    case Forecasts = 'forecasts';

    public function title(): string
    {
        return match ($this) {
            self::Users => 'Użytkownicy',
            self::Stations => 'Stacje',
            self::Forecasts => 'Pogoda',
        };
    }

    public function entity(): string
    {
        return match ($this) {
            self::Users => User::class,
            self::Stations => Station::class,
            self::Forecasts => Forecast::class,
        };
    }
}
