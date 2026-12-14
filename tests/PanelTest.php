<?php

namespace App\Tests;

use App\Entity\Forecast;
use App\Entity\ForecastApproval;
use App\Entity\ForecastLocation;
use App\Entity\Station;
use App\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PanelTest extends WebTestCase
{
    private string $path;
    private ?string $previousUrl;
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->previousUrl = $_SERVER['DATABASE_URL'] ?? null;
        $this->path = tempnam(sys_get_temp_dir(), 'panel');
        copy(dirname(__DIR__).'/database/pogodynka_v2.sqlite', $this->path);
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = 'sqlite:///'.str_replace('\\', '/', $this->path);
        $this->client = self::createClient();
        // Keep the test clock independent of the bundled demonstration measurements.
        (new \SQLite3($this->path))->exec('DELETE FROM weather_samples');
        foreach (['admin', 'meteorologist'] as $role) {
            self::getContainer()->get(Connection::class)->insert('app_users', ['email' => $role.'@example.org', 'name' => $role, 'role' => $role, 'password' => password_hash('test-password-12', PASSWORD_BCRYPT, ['cost' => 4])]);
        }
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        if (null === $this->previousUrl) {
            unset($_ENV['DATABASE_URL'], $_SERVER['DATABASE_URL']);
        } else {
            $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = $this->previousUrl;
        }
        unlink($this->path);
    }

    public function testDemoReadingsAreFreshAndDoNotDuplicate(): void
    {
        $application = new \Symfony\Bundle\FrameworkBundle\Console\Application(self::$kernel);
        $tester = new \Symfony\Component\Console\Tester\CommandTester($application->find('app:weather:demo'));
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        $db = self::getContainer()->get(Connection::class);
        $count = $db->fetchOne('SELECT COUNT(*) FROM weather_samples');
        self::assertGreaterThan(0, $count);
        self::assertLessThan(3601, time() - strtotime($db->fetchOne('SELECT MAX(observed_at) FROM weather_samples')));
        $tester->execute([]);
        self::assertSame($count, $db->fetchOne('SELECT COUNT(*) FROM weather_samples'));
    }

    public function testEntitiesRoundTripOnExistingSchema(): void
    {
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        $location = new ForecastLocation(12.34567, 23.45678, 'Test');
        $manager->persist($location);
        $forecast = new Forecast(new \DateTimeImmutable('2026-12-14T12:00:00+01:00'), $location, -2.5, 75, 12, 0);
        $station = new Station('TEST-ORM', 52, 21);
        $user = new User('orm@example.org', password_hash('example', PASSWORD_DEFAULT), 'Test', 'admin', false);
        $manager->persist($user);
        $manager->persist($station);
        $manager->persist($forecast);
        $manager->flush();
        $manager->clear();

        $stored = $manager->find(Forecast::class, $forecast->id);
        self::assertSame('2026-12-14T11:00:00Z', $stored->forecastAt);
        self::assertSame($location->id, $stored->location->id);
        self::assertSame(-2.5, $stored->temperatureC);
        self::assertSame('TEST-ORM', $manager->find(Station::class, $station->id)->code);
        $account = $manager->find(User::class, $user->id);
        self::assertFalse($account->active);
        self::assertTrue(password_verify('example', $account->getPassword()));
    }

    private function signIn(string $role): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Zaloguj się', ['_username' => $role.'@example.org', '_password' => 'test-password-12']);
        self::assertResponseRedirects();
        $this->client->request('GET', '/panel');
        self::assertResponseIsSuccessful();
    }

    public function testApprovedForecastOverridesStationOnlyForItsTime(): void
    {
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        $location = new ForecastLocation(52.12345, 19.12345, 'Test');
        $station = new Station('PUBLIC-TEST', $location->latitude, $location->longitude);
        $time = (new \DateTimeImmutable('today', new \DateTimeZone('Europe/Warsaw')))->setTime(12, 0);
        $forecast = new Forecast($time, $location, 27, 60, 12, 1);
        $pending = new Forecast($time->modify('+3 hours'), $location, 42, 60, 12, 1);
        foreach ([$station, $location, $forecast, $pending] as $entity) {
            $manager->persist($entity);
        }
        $manager->flush();
        $manager->persist(new ForecastApproval($forecast->id));
        $manager->flush();
        foreach ([1, 2, 3] as $days) {
            foreach ([12, 15] as $hour) {
                $observed = $time->modify("-$days days")->setTime($hour, 0);
                $manager->getConnection()->insert('weather_samples', [
                    'station_id' => $station->id, 'observed_at' => gmdate('Y-m-d\TH:i:s\Z', $observed->getTimestamp()),
                    'temperature_c' => 11, 'humidity_percent' => 50, 'wind_kmh' => 5, 'precipitation_mm' => 0,
                ]);
            }
        }
        $this->client->request('GET', '/?name=Test&latitude=52.12345&longitude=19.12345');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main > .hours li:nth-child(5)', '27°');
        self::assertSelectorTextContains('main > .hours li:nth-child(5)', 'Meteorolog');
        self::assertSelectorTextContains('main > .hours li:nth-child(6)', '11°');
        $this->client->request('GET', '/?name=Inna&latitude=52.124&longitude=19.123');
        self::assertSelectorNotExists('.approved');
        $this->client->request('GET', '/?name=Test&latitude=52.17&longitude=19.123');
        self::assertSelectorNotExists('.approved');
    }

    public function testDashboardRequiresLoginAndShowsOnlyAllowedSections(): void
    {
        $this->client->request('GET', '/panel');
        self::assertResponseRedirects('http://localhost/login');
        $this->signIn('meteorologist');
        $this->client->request('GET', '/panel');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Stacje pomiarowe');
        self::assertSelectorNotExists('a[href="/panel/users"]');
    }

    public function testAdminCanManageUsersOnly(): void
    {
        $this->client->request('GET', '/panel/users');
        self::assertResponseRedirects('http://localhost/login');
        $this->signIn('admin');
        $this->client->request('GET', '/panel/users/new');
        $this->client->submitForm('Zapisz', ['panel_record[email]' => 'new@example.org', 'panel_record[name]' => 'Anna', 'panel_record[password]' => 'test-password-23', 'panel_record[role]' => 'meteorologist']);
        self::assertResponseRedirects('/panel/users', 303);
        $this->client->request('GET', '/panel/users?q=Anna');
        self::assertSelectorTextContains('tbody', 'new@example.org');
        $this->client->request('GET', '/panel/stations');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminCannotDemoteOrDeleteOwnAccount(): void
    {
        $this->signIn('admin');
        $url = '/panel/users?q=admin%40example.org';
        $this->client->request('GET', $url);
        $this->client->clickLink('✎');
        $this->client->submitForm('Zapisz', ['panel_record[role]' => 'meteorologist']);
        self::assertSelectorTextContains('form.record-form', 'Nie możesz odebrać sobie dostępu');
        $page = $this->client->request('GET', $url);
        $this->client->submit($page->filter('button[title="Usuń"]')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('tbody', 'admin@example.org');
    }

    public function testStationWithMeasurementsCannotBeDeletedButCanBeDisabled(): void
    {
        $this->signIn('meteorologist');
        $db = self::getContainer()->get(Connection::class);
        $db->insert('weather_stations', ['code' => 'WITH-HISTORY', 'latitude' => 51, 'longitude' => 18]);
        $id = $db->lastInsertId();
        $db->insert('weather_samples', [
            'station_id' => $id, 'observed_at' => '2026-12-10T12:00:00Z',
            'temperature_c' => 3, 'humidity_percent' => 80, 'wind_kmh' => 4, 'precipitation_mm' => 0,
        ]);
        $url = '/panel/stations?q=WITH-HISTORY';
        $page = $this->client->request('GET', $url);
        $this->client->submit($page->filter('button[title="Usuń"]')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Stacja ma zapisane pomiary');
        $this->client->request('GET', $url);
        $this->client->clickLink('✎');
        $this->client->submitForm('Zapisz', ['panel_record[active]' => false]);
        $this->client->request('GET', $url);
        self::assertSelectorTextContains('tbody', 'Nieaktywne');
        self::assertSame(1, self::getContainer()->get(Connection::class)->fetchOne('SELECT COUNT(*) FROM weather_samples WHERE station_id = ?', [$id]));
    }

    public function testMeteorologistCanAddEditAndRemoveAStation(): void
    {
        $this->signIn('meteorologist');
        $this->client->request('GET', '/panel/stations/new');
        $this->client->submitForm('Zapisz', [
            'panel_record[code]' => 'TEST-STATION', 'panel_record[latitude]' => '50.06143', 'panel_record[longitude]' => '19.93658',
        ]);
        self::assertResponseRedirects('/panel/stations', 303);
        $this->client->request('GET', '/panel/stations?q=TEST-STATION');
        self::assertSelectorTextContains('tbody', 'TEST-STATION');
        self::assertSelectorTextContains('tbody', 'Kraków');
        $this->client->clickLink('✎');
        $this->client->submitForm('Zapisz', ['panel_record[code]' => 'TEST-UPDATED']);
        $page = $this->client->request('GET', '/panel/stations?q=TEST-UPDATED');
        self::assertSelectorTextContains('tbody', 'TEST-UPDATED');
        $this->client->submit($page->filter('button[title="Usuń"]')->form());
        $this->client->request('GET', '/panel/stations?q=TEST-UPDATED');
        self::assertSelectorTextContains('tbody', 'Brak wyników');
    }

    public function testMeteorologistCanCreateAndApproveForecast(): void
    {
        $this->signIn('meteorologist');
        $this->client->request('GET', '/panel/users');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/panel/forecasts/new');
        $this->client->submitForm('Zapisz', [
            'panel_record[place_name]' => 'Kraków', 'panel_record[latitude]' => '50.06', 'panel_record[longitude]' => '19.94',
            'panel_record[forecast_at]' => (new \DateTimeImmutable('tomorrow', new \DateTimeZone('Europe/Warsaw')))->format('Y-m-d').'T09:15', 'panel_record[temperature_c]' => '2',
            'panel_record[humidity_percent]' => '70', 'panel_record[wind_kmh]' => '10', 'panel_record[precipitation_mm]' => '0',
        ]);
        self::assertResponseRedirects('/panel/forecasts', 303);
        $page = $this->client->followRedirect();
        self::assertSelectorTextContains('tbody', 'Do zatwierdzenia');
        $this->client->submit($page->filter('button[title="Zatwierdź"]')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('tbody', 'Zatwierdzona');
        $this->client->request('GET', '/panel/forecasts?q=Krak&status=pending');
        self::assertSelectorTextContains('tbody', 'Brak wyników');
        $this->client->request('GET', '/panel/forecasts?q=Krak&status=approved');
        self::assertSelectorTextContains('tbody', 'Zatwierdzona');
        $this->client->clickLink('⌕');
        $this->client->clickLink('Zobacz na stronie pogody');
        self::assertSelectorTextContains('details .approved', 'Meteorolog');
        $this->client->request('GET', '/?name=Krak%C3%B3w&latitude=50.06143&longitude=19.93658');
        self::assertSelectorTextContains('details li[id^="forecast-"]', '09:15');
        self::assertSelectorTextContains('details li[id^="forecast-"]', '2°');
        $this->client->request('GET', '/panel/forecasts?q=Krak&status=approved');
        $this->client->clickLink('✎');
        $this->client->submitForm('Zapisz', ['panel_record[temperature_c]' => '3']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('tbody', 'Do zatwierdzenia');
        $page = $this->client->request('GET', '/panel/forecasts?status=pending&q=Krak');
        self::assertSelectorTextContains('tbody', 'Do zatwierdzenia');
        $this->client->submit($page->filter('button[title="Zatwierdź"]')->form());
        $page = $this->client->request('GET', '/panel/forecasts?status=approved&q=Krak');
        $this->client->submit($page->filter('button[title="Usuń"]')->form());
        $this->client->request('GET', '/panel/forecasts?q=Krak');
        self::assertSelectorTextContains('tbody', 'Brak wyników');
        self::assertSame(0, self::getContainer()->get(EntityManagerInterface::class)->getRepository(ForecastApproval::class)->count([]));
        $this->client->submitForm('Wyloguj');
        $this->client->request('GET', '/panel/stations');
        self::assertResponseRedirects('http://localhost/login');
    }
}
