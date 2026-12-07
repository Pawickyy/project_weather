<?php

namespace App\Tests;

use App\Entity\ForecastApproval;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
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
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        $manager->getConfiguration()->setUseSchemaEditorApi(true);
        (new SchemaTool($manager))->createSchema([$manager->getClassMetadata(ForecastApproval::class)]);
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

    private function signIn(string $role): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Zaloguj się', ['_username' => $role.'@example.org', '_password' => 'test-password-12']);
        self::assertResponseRedirects();
        $this->client->request('GET', '/panel');
        self::assertResponseRedirects('/panel/'.('admin' === $role ? 'users' : 'stations'));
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

    public function testMeteorologistCanAddEditAndRemoveAStation(): void
    {
        $this->signIn('meteorologist');
        $this->client->request('GET', '/panel/stations/new');
        $this->client->submitForm('Zapisz', [
            'panel_record[code]' => 'TEST-STATION', 'panel_record[latitude]' => '50.06', 'panel_record[longitude]' => '19.94',
        ]);
        self::assertResponseRedirects('/panel/stations', 303);
        $this->client->request('GET', '/panel/stations?q=TEST-STATION');
        self::assertSelectorTextContains('tbody', 'TEST-STATION');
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
            'panel_record[forecast_at]' => '2026-12-08T09:00', 'panel_record[temperature_c]' => '2',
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
        $this->client->clickLink('✎');
        $this->client->submitForm('Zapisz', ['panel_record[temperature_c]' => '3']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('tbody', 'Do zatwierdzenia');
        $this->client->request('GET', '/panel/forecasts?status=pending');
        self::assertSelectorTextContains('tbody', 'Do zatwierdzenia');
        $this->client->submitForm('Wyloguj');
        $this->client->request('GET', '/panel/stations');
        self::assertResponseRedirects('http://localhost/login');
    }
}
