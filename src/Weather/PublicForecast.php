<?php

namespace App\Weather;

use App\Entity\{Forecast, ForecastApproval};
use Doctrine\ORM\EntityManagerInterface;

final readonly class PublicForecast
{
    private const float PLACE_RADIUS_KM = 5.0;

    public function __construct(private WeatherCalculator $calculator, private EntityManagerInterface $manager)
    {
    }

    public function days(Location $location, \DateTimeImmutable $now): array
    {
        $zone = new \DateTimeZone('Europe/Warsaw');
        $start = $now->setTimezone($zone)->setTime(0, 0);
        $utc = new \DateTimeZone('UTC');
        $days = [];
        foreach ($this->calculator->forecast($location->latitude, $location->longitude, $now, includeToday: true) as $row) {
            $date = substr($row['forecast_at'], 0, 10);
            $hour = substr($row['forecast_at'], 11, 5);
            $days[$date]['hours'][$hour] = $row['conditions'];
        }

        $approved = $this->manager->getRepository(Forecast::class)->createQueryBuilder('f')
            ->join('f.location', 'l')->addSelect('l')
            ->join(ForecastApproval::class, 'a', 'WITH', 'a.forecastId = f.id')
            // A bounding box covering 5 km throughout Poland. Check the actual distance below.
            ->where('l.latitude BETWEEN :south AND :north AND l.longitude BETWEEN :west AND :east')
            ->andWhere('f.forecastAt >= :start AND f.forecastAt < :end')
            ->setParameter('south', $location->latitude - 0.05)
            ->setParameter('north', $location->latitude + 0.05)
            ->setParameter('west', $location->longitude - 0.08)
            ->setParameter('east', $location->longitude + 0.08)
            ->setParameter('start', $start->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'))
            ->setParameter('end', $start->modify('+4 days')->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'))
            ->orderBy('f.id', 'DESC')->getQuery()->getResult();

        $nearest = [];
        foreach ($approved as $forecast) {
            $point = $forecast->location;
            $distance = 111.195 * hypot(
                $point->latitude - $location->latitude,
                ($point->longitude - $location->longitude) * cos(deg2rad(($point->latitude + $location->latitude) / 2)),
            );
            if ($distance > self::PLACE_RADIUS_KM || ($distance > 0 && mb_strtolower(trim((string) $point->placeName)) !== mb_strtolower(trim($location->name)))) {
                continue;
            }
            if ($distance >= ($nearest[$forecast->forecastAt] ?? INF)) {
                continue;
            }
            $nearest[$forecast->forecastAt] = $distance;
            $time = (new \DateTimeImmutable($forecast->forecastAt))->setTimezone($zone);
            $days[$time->format('Y-m-d')]['hours'][$time->format('H:i')] = [
                'id' => $forecast->id,
                'temperature_c' => $forecast->temperatureC,
                'humidity_percent' => $forecast->humidityPercent,
                'wind_kmh' => $forecast->windKmh,
                'precipitation_mm' => $forecast->precipitationMm,
                'approved' => true,
            ];
        }

        foreach ($days as $date => $day) {
            ksort($day['hours']);
            foreach ($day['hours'] as $hour => $conditions) {
                if (null !== $conditions) {
                    $days[$date]['temperatures'][] = $conditions['temperature_c'];
                }
                if (($conditions['approved'] ?? false) || (0 === (int) substr($hour, 0, 2) % 3 && '00' === substr($hour, 3))) {
                    $days[$date]['slots'][$hour] = $conditions;
                }
            }
            unset($days[$date]['hours']);
        }

        return $days;
    }
}
