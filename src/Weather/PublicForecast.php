<?php

namespace App\Weather;

use App\Entity\{Forecast, ForecastApproval};
use Doctrine\ORM\EntityManagerInterface;

final readonly class PublicForecast
{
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
            ->join('f.location', 'l')
            ->join(ForecastApproval::class, 'a', 'WITH', 'a.forecastId = f.id')
            ->where('l.latitude = :lat AND l.longitude = :lon')
            ->andWhere('f.forecastAt >= :start AND f.forecastAt < :end')
            ->setParameter('lat', $location->latitude)
            ->setParameter('lon', $location->longitude)
            ->setParameter('start', $start->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'))
            ->setParameter('end', $start->modify('+4 days')->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'))
            ->orderBy('f.forecastAt', 'ASC')->getQuery()->getResult();

        foreach ($approved as $forecast) {
            $time = (new \DateTimeImmutable($forecast->forecastAt))->setTimezone($zone);
            $days[$time->format('Y-m-d')]['hours'][$time->format('H:i')] = [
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
