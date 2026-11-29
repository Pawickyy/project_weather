<?php

namespace App\Tests\Weather;

use App\Weather\WeatherCalculator;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class WeatherCalculatorTest extends KernelTestCase
{
    private Connection $database;
    private WeatherCalculator $calculator;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->database = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        self::getContainer()->set('doctrine.dbal.default_connection', $this->database);
        $this->calculator = self::getContainer()->get(WeatherCalculator::class);

        $this->database->executeStatement('CREATE TABLE weather_stations (id INTEGER PRIMARY KEY, latitude REAL, longitude REAL, active INTEGER)');
        $this->database->executeStatement('CREATE TABLE weather_samples (id INTEGER PRIMARY KEY, station_id INTEGER, observed_at TEXT, temperature_c REAL, humidity_percent REAL, wind_kmh REAL, precipitation_mm REAL)');
        $this->database->executeStatement('INSERT INTO weather_stations VALUES (1, 52, 19, 1), (2, 52, 20, 1), (3, 52, 19.5, 0)');
    }

    public function testCurrentUsesOnlyLatestFreshSamplesFromActiveStations(): void
    {
        $this->sample(1, '2026-11-29T07:00:00Z', 50);
        $this->sample(1, '2026-11-29T09:00:00Z', 10);
        $this->sample(2, '2026-11-29T09:00:00Z', 20);
        $this->sample(3, '2026-11-29T09:00:00Z', 30);
        $at = new \DateTimeImmutable('2026-11-29T09:00:00Z');

        self::assertSame(10.0, $this->calculator->current(52, 19, $at)['temperature_c']);
        self::assertEqualsWithDelta(15, $this->calculator->current(52, 19.5, $at)['temperature_c'], 0.001);
        self::assertNull($this->calculator->current(52, 19, $at->modify('+3 hours')));
    }

    public function testForecastUsesDistinctDaysAndWeightsRecentHoursMore(): void
    {
        $this->sample(1, '2026-11-26T09:20:00Z', 10);
        $this->sample(1, '2026-11-27T09:20:00Z', 20);
        $this->sample(1, '2026-11-28T09:20:00Z', 30);
        $this->sample(1, '2026-11-28T09:40:00Z', 90);
        $this->sample(1, '2026-11-28T10:10:00Z', 50);
        $this->sample(1, '2026-11-29T09:20:00Z', 90);

        $forecast = $this->calculator->forecast(52, 19, new \DateTimeImmutable('2026-11-29T11:00:00Z'));

        self::assertCount(72, $forecast);
        self::assertSame('2026-11-30T10:00:00+01:00', $forecast[10]['forecast_at']);
        self::assertSame(3, $forecast[10]['history_days']);
        self::assertEqualsWithDelta(380 / 18, $forecast[10]['conditions']['temperature_c'], 0.001);
        self::assertSame(1, $forecast[11]['history_days']);
        self::assertNull($forecast[11]['conditions']);
        self::assertSame($forecast[10]['conditions'], $forecast[58]['conditions']);
    }

    private function sample(int $stationId, string $time, float $temperature): void
    {
        $this->database->insert('weather_samples', [
            'station_id' => $stationId,
            'observed_at' => $time,
            'temperature_c' => $temperature,
            'humidity_percent' => 50,
            'wind_kmh' => 10,
            'precipitation_mm' => 0,
        ]);
    }
}
