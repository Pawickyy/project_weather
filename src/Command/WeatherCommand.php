<?php

namespace App\Command;

use App\Weather\WeatherCalculator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:weather', description: 'Estimate current conditions and the next three days for a location.')]
final readonly class WeatherCommand
{
    public function __construct(private WeatherCalculator $calculator)
    {
    }

    public function __invoke(
        #[Argument(description: 'Latitude in decimal degrees.')] string $latitude,
        #[Argument(description: 'Longitude in decimal degrees.')] string $longitude,
        OutputInterface $output,
    ): int {
        if (!is_numeric($latitude) || !is_numeric($longitude)) {
            $output->writeln('<error>Enter latitude and longitude as decimal numbers.</error>');

            return Command::INVALID;
        }

        $at = new \DateTimeImmutable();
        try {
            $result = [
                'calculated_at' => $at->format(DATE_ATOM),
                'current' => $this->calculator->current((float) $latitude, (float) $longitude, $at),
                'forecast' => $this->calculator->forecast((float) $latitude, (float) $longitude, $at),
            ];
        } catch (\InvalidArgumentException $exception) {
            $output->writeln('<error>'.$exception->getMessage().'</error>');

            return Command::INVALID;
        }

        $output->writeln(json_encode($result, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT), OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }
}
