<?php

namespace App\Repository;

use App\Entity\ForecastApproval;
use App\Panel\Section;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

final readonly class PanelRepository
{
    private const int PAGE_SIZE = 30;

    public function __construct(private EntityManagerInterface $manager)
    {
    }

    private function records(Section $section): QueryBuilder
    {
        $qb = $this->manager->getRepository($section->entity())->createQueryBuilder('r');

        return match ($section) {
            Section::Users => $qb->select('r.id, r.email, r.name, r.role, r.active'),
            Section::Stations => $qb->select('r.id, r.code, r.latitude, r.longitude, r.elevationM AS elevation_m, r.active'),
            Section::Forecasts => $qb->join('r.location', 'l')
                ->leftJoin(ForecastApproval::class, 'a', 'WITH', 'a.forecastId = r.id')
                ->select('r.id, r.forecastAt AS forecast_at, l.placeName AS place_name, l.latitude, l.longitude')
                ->addSelect('r.temperatureC AS temperature_c, r.humidityPercent AS humidity_percent')
                ->addSelect('r.windKmh AS wind_kmh, r.precipitationMm AS precipitation_mm')
                ->addSelect('CASE WHEN a.forecastId IS NULL THEN 0 ELSE 1 END AS approved'),
        };
    }

    public function get(Section $section, int $id): ?array
    {
        return $this->records($section)->where('r.id = :id')->setParameter('id', $id)
            ->getQuery()->getOneOrNullResult();
    }

    public function listing(Section $section, string $query, int $page, string $status): array
    {
        $qb = $this->records($section);
        if ('' !== $query) {
            $columns = match ($section) {
                Section::Users => ['r.email', 'r.name', 'r.role'],
                Section::Stations => ['r.code', 'r.latitude', 'r.longitude'],
                Section::Forecasts => ['l.placeName', 'r.forecastAt'],
            };
            $matches = $qb->expr()->orX('r.id LIKE :query');
            foreach ($columns as $column) {
                $matches->add($column.' LIKE :query');
            }
            $qb->andWhere($matches)->setParameter('query', '%'.$query.'%');
        }
        if (Section::Forecasts === $section && in_array($status, ['approved', 'pending'], true)) {
            $qb->andWhere('approved' === $status ? 'a.forecastId IS NOT NULL' : 'a.forecastId IS NULL');
        }

        $count = (clone $qb)->select('COUNT(r.id)')->getQuery()->getSingleScalarResult();
        $pages = max(1, (int) ceil($count / self::PAGE_SIZE));
        $page = max(1, min($pages, $page));
        $rows = $qb->orderBy('r.id', 'DESC')->setMaxResults(self::PAGE_SIZE)
            ->setFirstResult(($page - 1) * self::PAGE_SIZE)->getQuery()->getArrayResult();

        return compact('rows', 'pages', 'page');
    }
}
