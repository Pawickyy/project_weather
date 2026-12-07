<?php

namespace App\Weather;

use Doctrine\DBAL\Connection;

final readonly class WeatherCalculator
{
    private const array FIELDS = ['temperature_c', 'humidity_percent', 'wind_kmh', 'precipitation_mm'];
    private const int MAX_DISTANCE_KM = 150;
    private const int MAX_STATIONS = 4;
    private const int HISTORY_DAYS = 7;
    private const int MIN_HISTORY_DAYS = 3;

    public function __construct(private Connection $connection)
    {
    }

    /**
     * @return array{temperature_c: float, humidity_percent: float, wind_kmh: float, precipitation_mm: float}|null
     */
    public function current(float $latitude, float $longitude, ?\DateTimeImmutable $at = null): ?array
    {
        $at ??= new \DateTimeImmutable();
        $stations = $this->nearbyStations($latitude, $longitude);
        $samples = [];
        foreach ($this->observations($at->sub(new \DateInterval('PT2H')), $at, includeEnd: true) as $row) {
            $samples[$row['station_id']] ??= $row;
        }

        return $this->interpolate($stations, $samples);
    }

    /**
     * Returns hourly estimates for the next three Polish calendar days.
     * Hours with insufficient history have a null conditions value.
     *
     * @return list<array{forecast_at: string, history_days: int, conditions: array<string, float>|null}>
     */
    public function forecast(float $latitude, float $longitude, ?\DateTimeImmutable $at = null, bool $includeToday = false): array
    {
        $timezone = new \DateTimeZone('Europe/Warsaw');
        $at = ($at ?? new \DateTimeImmutable())->setTimezone($timezone);
        $today = $at->setTime(0, 0);
        $from = $today->modify('-'.self::HISTORY_DAYS.' days');
        $stations = $this->nearbyStations($latitude, $longitude);
        $buckets = [];
        foreach ($this->observations($from, $today) as $row) {
            $stationId = $row['station_id'];
            if (!isset($stations[$stationId])) {
                continue;
            }

            $observedAt = (new \DateTimeImmutable($row['observed_at'], new \DateTimeZone('UTC')))->setTimezone($timezone);
            // Keep the observation nearest to the start of each local hour.
            $day = $observedAt->format('Y-m-d');
            $hour = $observedAt->format('H');
            $buckets[$hour][$day][$stationId] = $row;
        }

        $profiles = [];
        foreach ($buckets as $hour => $days) {
            $totals = array_fill_keys(self::FIELDS, 0.0);
            $weightSum = 0;
            $historyDays = 0;
            foreach ($days as $day => $samples) {
                $conditions = $this->interpolate($stations, $samples);
                $age = (new \DateTimeImmutable((string) $day, $timezone))->diff($today)->days;
                $weight = self::HISTORY_DAYS + 1 - $age;
                foreach ($conditions as $field => $value) {
                    $totals[$field] += $value * $weight;
                }
                $weightSum += $weight;
                ++$historyDays;
            }

            $profiles[$hour] = [
                'history_days' => $historyDays,
                'conditions' => $historyDays >= self::MIN_HISTORY_DAYS
                    ? array_map(static fn (float $value): float => $value / $weightSum, $totals)
                    : null,
            ];
        }

        $forecast = [];
        $start = $today->modify('+1 day');
        $end = $start->modify('+3 days');
        for ($time = $includeToday ? $today : $start; $time < $end; $time = $time->add(new \DateInterval('PT1H'))) {
            $forecast[] = ['forecast_at' => $time->format(DATE_ATOM)]
                + ($profiles[$time->format('H')] ?? ['history_days' => 0, 'conditions' => null]);
        }

        return $forecast;
    }

    public function latestNearbyObservation(float $latitude, float $longitude): ?array
    {
        $stations = $this->nearbyStations($latitude, $longitude);
        if ([] === $stations) {
            return null;
        }

        $sample = $this->connection->fetchAssociative(
            'SELECT observed_at, temperature_c, wind_kmh, precipitation_mm FROM weather_samples WHERE station_id IN (?) ORDER BY julianday(observed_at) DESC, id DESC LIMIT 1',
            [array_keys($stations)],
            [\Doctrine\DBAL\ArrayParameterType::INTEGER],
        );

        return $sample ?: null;
    }

    /** @return array<int, float> */
    private function nearbyStations(float $latitude, float $longitude): array
    {
        if (!is_finite($latitude) || !is_finite($longitude) || abs($latitude) > 90 || abs($longitude) > 180) {
            throw new \InvalidArgumentException('Invalid latitude or longitude.');
        }

        $distances = [];
        foreach ($this->connection->iterateAssociative('SELECT id, latitude, longitude FROM weather_stations WHERE active = 1') as $station) {
            $latDelta = deg2rad((float) $station['latitude'] - $latitude);
            $lonDelta = deg2rad((float) $station['longitude'] - $longitude);
            $haversine = sin($latDelta / 2) ** 2
                + cos(deg2rad($latitude)) * cos(deg2rad((float) $station['latitude'])) * sin($lonDelta / 2) ** 2;
            $distance = 6371 * 2 * asin(sqrt(min(1.0, $haversine)));
            if ($distance <= self::MAX_DISTANCE_KM) {
                $distances[$station['id']] = $distance;
            }
        }

        asort($distances, SORT_NUMERIC);

        return $distances;
    }

    private function observations(\DateTimeImmutable $from, \DateTimeImmutable $to, bool $includeEnd = false): iterable
    {
        $endOperator = $includeEnd ? '<=' : '<';

        return $this->connection->iterateAssociative(
            "SELECT station_id, observed_at, temperature_c, humidity_percent, wind_kmh, precipitation_mm
            FROM weather_samples
            WHERE julianday(observed_at) >= julianday(?) AND julianday(observed_at) $endOperator julianday(?)
            ORDER BY julianday(observed_at) DESC, id DESC",
            [$from->format('Y-m-d\TH:i:s.vP'), $to->format('Y-m-d\TH:i:s.vP')],
        );
    }

    private function interpolate(array $distances, array $samples): ?array
    {
        $selected = array_slice(array_intersect_key($distances, $samples), 0, self::MAX_STATIONS, true);
        if ([] === $selected) {
            return null;
        }

        $totals = array_fill_keys(self::FIELDS, 0.0);
        $weightSum = 0.0;
        foreach ($selected as $id => $distance) {
            if (0.0 === $distance) {
                return array_map('floatval', array_intersect_key($samples[$id], $totals));
            }

            $weight = 1 / $distance ** 2;
            foreach ($totals as $field => $value) {
                $totals[$field] = $value + (float) $samples[$id][$field] * $weight;
            }
            $weightSum += $weight;
        }

        return array_map(static fn (float $value): float => $value / $weightSum, $totals);
    }
}
