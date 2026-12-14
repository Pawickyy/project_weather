<?php

namespace App\Controller;

use App\Weather\Location;
use App\Weather\PublicForecast;
use App\Weather\WeatherCalculator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'weather_home', methods: ['GET'])]
    public function index(WeatherCalculator $weather, PublicForecast $forecast, #[MapQueryString] Location $location = new Location()): Response
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Warsaw'));
        $days = $forecast->days($location, $now);

        return $this->render('home.html.twig', [
            'location' => $location,
            'days' => $days,
            'current' => $weather->current($location->latitude, $location->longitude, $now),
            'last' => $weather->latestNearbyObservation($location->latitude, $location->longitude),
        ]);
    }
}
