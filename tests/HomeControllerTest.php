<?php

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class HomeControllerTest extends WebTestCase
{
    public function testSearchOnlyReturnsPolishPlaces(): void
    {
        $client = self::createClient();
        $http = new MockHttpClient(static function (string $method, string $url): MockResponse {
            self::assertStringContainsString('countryCode=PL', $url);
            self::assertStringContainsString(rawurlencode('Łódź'), $url);

            return new MockResponse('{"results":[{"name":"Łódź","country_code":"PL","latitude":51.76,"longitude":19.46,"admin1":"Łódzkie"},{"name":"Lodz","latitude":1,"longitude":2,"country_code":"DE"}]}');
        });
        self::getContainer()->set(HttpClientInterface::class, $http);
        $client->request('GET', '/miejscowosci', ['name' => 'Łódź']);
        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString('{"results":[{"name":"Łódź","latitude":51.76,"longitude":19.46,"district":"","region":"Łódzkie"}]}', $client->getResponse()->getContent());
    }

    public function testNoResultsAndServiceFailureAreDistinct(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient([
            new MockResponse('{}'), new MockResponse('', ['http_code' => 503]),
        ]));
        $client->request('GET', '/miejscowosci?name=abc');
        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString('{"results":[]}', $client->getResponse()->getContent());
        $client->request('GET', '/miejscowosci?name=abc');
        self::assertResponseStatusCodeSame(503);
    }

    public function testSelectedLocationDisplaysHourlyAndDailyForecast(): void
    {
        $client = self::createClient();
        $page = $client->request('GET', '/?name=Katowice&latitude=50.26&longitude=19.02');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Katowice');
        self::assertCount(8, $page->filter('main > .hours li'));
        self::assertCount(3, $page->filter('details'));
    }
}
