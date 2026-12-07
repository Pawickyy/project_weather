<?php

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HomeControllerTest extends WebTestCase
{
    public function testSelectedLocationDisplaysHourlyAndDailyForecast(): void
    {
        $client = self::createClient();
        $page = $client->request('GET', '/?name=Katowice&latitude=50.26&longitude=19.02');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Katowice');
        self::assertCount(5, $page->filter('.hours div'));
        self::assertCount(3, $page->filter('details'));
    }
}
