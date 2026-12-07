<?php

namespace App\Panel;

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

    public function table(): string
    {
        return match ($this) {
            self::Users => 'app_users',
            self::Stations => 'weather_stations',
            self::Forecasts => 'forecast_values',
        };
    }
}
