<?php

namespace App\Controller;

use App\Weather\PlaceSearch;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

final class PlaceController extends AbstractController
{
    #[Route('/miejscowosci', name: 'weather_places', methods: ['GET'], format: 'json')]
    public function __invoke(PlaceSearch $search, #[MapQueryParameter] string $name = ''): JsonResponse
    {
        $name = trim($name);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 200) {
            return $this->json(['results' => []], 400);
        }

        try {
            return $this->json(['results' => $search->search($name)])->setPublic()->setMaxAge(3600);
        } catch (ExceptionInterface) {
            return $this->json(['error' => 'Wyszukiwanie miejscowości jest niedostępne.'], 503);
        }
    }
}
