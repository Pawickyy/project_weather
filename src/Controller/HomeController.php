<?php

namespace App\Controller;

use App\Weather\Location;
use App\Weather\WeatherCalculator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'weather_home', methods: ['GET'])]
    public function index(WeatherCalculator $weather, #[MapQueryString] Location $location = new Location()): Response
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Warsaw'));
        $days = [];
        foreach ($weather->forecast($location->latitude, $location->longitude, $now, includeToday: true) as $row) {
            $date = substr($row['forecast_at'], 0, 10);
            $hour = substr($row['forecast_at'], 11, 5);
            $days[$date]['hours'][$hour] = $row['conditions'];
            if (null !== $row['conditions']) {
                $days[$date]['temperatures'][] = $row['conditions']['temperature_c'];
            }
        }

        return $this->render('home.html.twig', [
            'location' => $location,
            'days' => $days,
            'current' => $weather->current($location->latitude, $location->longitude, $now),
            'last' => $weather->latestNearbyObservation($location->latitude, $location->longitude),
        ]);
    }
}
