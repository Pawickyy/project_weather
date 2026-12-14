<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:weather:demo', description: 'Uzupełnia brakujące pomiary symulowane z ostatnich 8 dni w aktywnych stacjach.')]
final readonly class DemoWeatherCommand
{
    public function __construct(private Connection $db)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $end = $now->setTime((int) $now->format('G'), 0);
        $count = $this->db->transactional(function () use ($end): int {
            $stations = $this->db->fetchAllAssociative('SELECT id, latitude, longitude, elevation_m FROM weather_stations WHERE active = 1');
            $count = 0;
            $zone = new \DateTimeZone('Europe/Warsaw');
            for ($time = $end->modify('-8 days'); $time <= $end; $time = $time->modify('+1 hour')) {
                $local = $time->setTimezone($zone);
                $season = 9 - 11 * cos(2 * M_PI * ($local->format('z') - 15) / 365.25);
                $daily = 4 * cos(2 * M_PI * ($local->format('G') - 14) / 24);
                $rows = [];
                foreach ($stations as $station) {
                    $phase = $time->getTimestamp() / 54000 + $station['longitude'] / 3 + $station['latitude'] / 2;
                    $humidity = 72 + 20 * sin($phase) - $daily;
                    $temperature = $season + $daily + 3 * cos($phase) - 0.006 * $station['elevation_m'];
                    $rows[] = [
                        $station['id'], $time->format('Y-m-d\TH:i:s\Z'), round($temperature, 1),
                        round($humidity), round(14 + 10 * sin(1.7 * $phase), 1), round(max(0, ($humidity - 87) / 3), 1),
                    ];
                }
                foreach (array_chunk($rows, 100) as $batch) {
                    $placeholders = implode(', ', array_fill(0, count($batch), '(?, ?, ?, ?, ?, ?)'));
                    $count += $this->db->executeStatement(
                        'INSERT INTO weather_samples (station_id, observed_at, temperature_c, humidity_percent, wind_kmh, precipitation_mm)
                         VALUES '.$placeholders.' ON CONFLICT(station_id, observed_at) DO NOTHING',
                        array_merge(...$batch),
                    );
                }
            }

            return $count;
        });
        $output->writeln('Dodano symulowane pomiary: '.$count);

        return Command::SUCCESS;
    }
}
