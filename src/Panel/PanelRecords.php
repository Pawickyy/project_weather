<?php

namespace App\Panel;

use App\Entity\{Forecast, ForecastApproval, ForecastLocation, Station, User, WeatherSample};
use App\Repository\PanelRepository;
use App\Security\Account;
use App\Weather\NearbyPlace;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

final readonly class PanelRecords
{
    public function __construct(
        private EntityManagerInterface $manager,
        private PanelRepository $repository,
        private NearbyPlace $places,
        private PasswordHasherFactoryInterface $hashers,
    ) {
    }

    public function listing(Section $section, string $query, int $page, string $status = ''): array
    {
        $result = $this->repository->listing($section, $query, $page, $status);
        if (Section::Stations === $section) {
            foreach ($result['rows'] as $index => $row) {
                $result['rows'][$index]['nearby'] = $this->places->nearest($row['latitude'], $row['longitude']);
            }
        }

        return $result;
    }

    public function get(Section $section, int $id): array
    {
        return $this->repository->get($section, $id) ?? throw new NotFoundHttpException();
    }

    private function find(Section $section, int $id): User|Station|Forecast
    {
        return $this->manager->find($section->entity(), $id) ?? throw new NotFoundHttpException();
    }

    public function save(Section $section, ?int $id, array $data, Account $actor): void
    {
        $this->manager->wrapInTransaction(function () use ($section, $id, $data, $actor): void {
            $record = null === $id ? null : $this->find($section, $id);
            $entity = match ($section) {
                Section::Users => $this->user($record, $data, $actor),
                Section::Stations => $this->station($record, $data),
                Section::Forecasts => $this->forecast($record, $data),
            };
            $this->manager->persist($entity);
        });
    }

    private function user(?User $user, array $data, Account $actor): User
    {
        if ($user?->id === $actor->id && (!$data['active'] || 'admin' !== $data['role'])) {
            throw new \DomainException('Nie możesz odebrać sobie dostępu do panelu.');
        }
        $hash = null;
        if ('' !== (string) $data['password']) {
            $hash = $this->hashers->getPasswordHasher(Account::class)->hash($data['password']);
        }
        if (null === $user) {
            return new User($data['email'], $hash ?? throw new \DomainException('Podaj hasło.'), $data['name'], $data['role'], $data['active']);
        }
        if (null !== $hash) {
            $user->changePasswordHash($hash);
        }
        $user->email = $data['email'];
        $user->name = $data['name'];
        $user->role = $data['role'];
        $user->active = $data['active'];

        return $user;
    }

    private function station(?Station $station, array $data): Station
    {
        if (null === $station) {
            return new Station($data['code'], $data['latitude'], $data['longitude'], $data['elevation_m'], $data['active']);
        }
        $station->code = $data['code'];
        $station->latitude = $data['latitude'];
        $station->longitude = $data['longitude'];
        $station->elevationM = $data['elevation_m'];
        $station->active = $data['active'];

        return $station;
    }

    private function forecast(?Forecast $forecast, array $data): Forecast
    {
        $location = $this->manager->getRepository(ForecastLocation::class)->findOneBy([
            'latitude' => $data['latitude'], 'longitude' => $data['longitude'],
        ]);
        if (null === $location) {
            $location = new ForecastLocation($data['latitude'], $data['longitude'], $data['place_name']);
            $this->manager->persist($location);
        } elseif ($location->placeName !== $data['place_name']) {
            throw new \DomainException('Te współrzędne są przypisane do innej nazwy miejscowości.');
        }

        if (null === $forecast) {
            return new Forecast($data['forecast_at'], $location, $data['temperature_c'], $data['humidity_percent'], $data['wind_kmh'], $data['precipitation_mm']);
        }
        $this->removeApproval($forecast->id);
        $forecast->location = $location;
        $forecast->setForecastAt($data['forecast_at']);
        $forecast->temperatureC = $data['temperature_c'];
        $forecast->humidityPercent = $data['humidity_percent'];
        $forecast->windKmh = $data['wind_kmh'];
        $forecast->precipitationMm = $data['precipitation_mm'];

        return $forecast;
    }

    public function approve(int $id): void
    {
        $this->manager->wrapInTransaction(function () use ($id): void {
            $this->find(Section::Forecasts, $id);
            if (null === $this->manager->find(ForecastApproval::class, $id)) {
                $this->manager->persist(new ForecastApproval($id));
            }
        });
    }

    private function removeApproval(int $id): void
    {
        $approval = $this->manager->find(ForecastApproval::class, $id);
        if (null !== $approval) {
            $this->manager->remove($approval);
        }
    }

    public function delete(Section $section, int $id, Account $actor): void
    {
        $this->manager->wrapInTransaction(function () use ($section, $id, $actor): void {
            $record = $this->find($section, $id);
            if ($record instanceof User && $id === $actor->id) {
                throw new \DomainException('Nie możesz usunąć własnego konta.');
            }
            if ($record instanceof Station && $this->manager->getRepository(WeatherSample::class)->findOneBy(['station' => $record])) {
                throw new \DomainException('Stacja ma zapisane pomiary. Możesz ją dezaktywować w edycji.');
            }
            if ($record instanceof Forecast) {
                $this->removeApproval($id);
            }
            $this->manager->remove($record);
        });
    }
}
