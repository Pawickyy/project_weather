<?php

namespace App\Panel;

use App\Security\Account;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

final readonly class PanelRecords
{
    public function __construct(private Connection $db, private PasswordHasherFactoryInterface $hashers)
    {
    }

    private function source(Section $section): string
    {
        return Section::Forecasts === $section
            ? 'forecast_values r JOIN forecast_locations l ON l.id=r.location_id LEFT JOIN forecast_approvals a ON a.forecast_id=r.id'
            : $section->table().' r';
    }

    private function fields(Section $section): string
    {
        return match ($section) {
            Section::Users => 'r.id, r.email, r.name, r.role, r.active',
            Section::Stations => 'r.id, r.code, r.latitude, r.longitude, r.elevation_m, r.active',
            Section::Forecasts => 'r.*, l.place_name, l.latitude, l.longitude, (a.forecast_id IS NOT NULL) AS approved',
        };
    }

    public function listing(Section $section, string $query, int $page, string $status = ''): array
    {
        $columns = match ($section) {
            Section::Users => ['r.email', 'r.name', 'r.role'],
            Section::Stations => ['r.code', 'r.latitude', 'r.longitude'],
            Section::Forecasts => ['l.place_name', 'r.forecast_at'],
        };
        $where = ' WHERE ('.implode(' OR ', array_map(static fn ($c) => $c.' LIKE ?', ['r.id', ...$columns])).')';
        if (Section::Forecasts === $section) {
            $where .= match ($status) {
                'approved' => ' AND a.forecast_id IS NOT NULL',
                'pending' => ' AND a.forecast_id IS NULL',
                default => '',
            };
        }
        $args = array_fill(0, 1 + count($columns), '%'.$query.'%');
        $from = ' FROM '.$this->source($section).$where;
        $pages = max(1, (int) ceil($this->db->fetchOne('SELECT COUNT(*)'.$from, $args) / 30));
        $page = max(1, min($pages, $page));
        $rows = $this->db->fetchAllAssociative('SELECT '.$this->fields($section).$from.' ORDER BY r.id DESC LIMIT 30 OFFSET '.(($page - 1) * 30), $args);

        return compact('rows', 'pages', 'page');
    }

    public function get(Section $section, int $id): array
    {
        return $this->db->fetchAssociative('SELECT '.$this->fields($section).' FROM '.$this->source($section).' WHERE r.id=?', [$id])
            ?: throw new NotFoundHttpException();
    }

    public function save(Section $section, ?int $id, array $data, Account $actor): void
    {
        $this->db->transactional(function () use ($section, $id, $data, $actor): void {
            if (null !== $id) {
                $this->get($section, $id);
            }
            if (Section::Users === $section) {
                if ($id === $actor->id && (!$data['active'] || 'admin' !== $data['role'])) {
                    throw new \DomainException('Nie możesz odebrać sobie dostępu do panelu.');
                }
                if (null !== $data['password'] && '' !== $data['password']) {
                    $data['password'] = $this->hashers->getPasswordHasher(Account::class)->hash($data['password']);
                } else {
                    unset($data['password']);
                }
            }
            if (Section::Forecasts === $section) {
                $coords = [$data['latitude'], $data['longitude']];
                $this->db->executeStatement('INSERT INTO forecast_locations (latitude, longitude, place_name) VALUES (?, ?, ?) ON CONFLICT(latitude, longitude) DO NOTHING', [...$coords, $data['place_name']]);
                $location = $this->db->fetchAssociative('SELECT id, place_name FROM forecast_locations WHERE latitude=? AND longitude=?', $coords);
                if ($location['place_name'] !== $data['place_name']) {
                    throw new \DomainException('Te współrzędne są przypisane do innej nazwy miejscowości.');
                }
                $data['location_id'] = $location['id'];
                unset($data['latitude'], $data['longitude'], $data['place_name']);
                $data['forecast_at'] = $data['forecast_at']->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
                if (null !== $id) {
                    $this->db->delete('forecast_approvals', ['forecast_id' => $id]);
                }
            } else {
                $data['active'] = (int) $data['active'];
            }
            if (null === $id) {
                $this->db->insert($section->table(), $data);
            } else {
                $this->db->update($section->table(), $data, ['id' => $id]);
            }
        });
    }

    public function approve(int $id): void
    {
        $this->db->transactional(function () use ($id): void {
            $this->get(Section::Forecasts, $id);
            $this->db->executeStatement('INSERT INTO forecast_approvals (forecast_id) VALUES (?) ON CONFLICT DO NOTHING', [$id]);
        });
    }

    public function delete(Section $section, int $id, Account $actor): void
    {
        $this->db->transactional(function () use ($section, $id, $actor): void {
            $this->get($section, $id);
            if (Section::Users === $section && $id === $actor->id) {
                throw new \DomainException('Nie możesz usunąć własnego konta.');
            }
            if (Section::Stations === $section && $this->db->fetchOne('SELECT 1 FROM weather_samples WHERE station_id=? LIMIT 1', [$id])) {
                throw new \DomainException('Stacja ma zapisane pomiary. Możesz ją dezaktywować w edycji.');
            }
            if (Section::Forecasts === $section) {
                $this->db->delete('forecast_approvals', ['forecast_id' => $id]);
            }
            $this->db->delete($section->table(), ['id' => $id]);
        });
    }
}
