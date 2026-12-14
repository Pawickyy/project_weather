<?php

namespace App\Weather;

use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class PlaceSearch
{
    public function __construct(private HttpClientInterface $client)
    {
    }

    public function search(string $name): array
    {
        $response = $this->client->request('GET', 'https://geocoding-api.open-meteo.com/v1/search', [
            'query' => ['name' => $name, 'countryCode' => 'PL', 'language' => 'pl', 'count' => 6],
            'max_duration' => 5,
        ])->toArray();

        $places = [];
        foreach ($response['results'] ?? [] as $place) {
            if ('PL' !== ($place['country_code'] ?? null) || !isset($place['name'], $place['latitude'], $place['longitude'])) {
                continue;
            }
            $places[] = [
                'name' => $place['name'],
                'region' => $place['admin1'] ?? '',
                'district' => $place['admin2'] ?? '',
                'latitude' => $place['latitude'],
                'longitude' => $place['longitude'],
            ];
        }

        return $places;
    }
}
