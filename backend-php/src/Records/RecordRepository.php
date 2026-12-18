<?php

declare(strict_types=1);

namespace App\Records;

use App\Ml\FeatureSchema;
use RuntimeException;

/**
 * Read-only catalog of passenger records sampled from the research dataset
 * (backend-php/data/records.csv, built by dataset/scripts/build_catalog.py).
 */
final class RecordRepository
{
    /** @var array<int, array{id: int, satisfaction: string, features: array<string, string|int|float>}>|null */
    private ?array $records = null;

    public function __construct(private readonly string $csvPath)
    {
    }

    /**
     * @return array{total: int, limit: int, offset: int, items: list<array<string, mixed>>}
     */
    public function paginate(int $limit = 20, int $offset = 0, ?string $satisfaction = null, ?string $class = null): array
    {
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        $rows = array_values(array_filter(
            $this->all(),
            static fn (array $r): bool => ($satisfaction === null || $r['satisfaction'] === $satisfaction)
                && ($class === null || $r['features']['Class'] === $class),
        ));

        return [
            'total' => count($rows),
            'limit' => $limit,
            'offset' => $offset,
            'items' => array_map(self::summary(...), array_slice($rows, $offset, $limit)),
        ];
    }

    /** @return array{id: int, satisfaction: string, features: array<string, string|int|float>}|null */
    public function find(int $id): ?array
    {
        return $this->all()[$id] ?? null;
    }

    /** @return array<int, array{id: int, satisfaction: string, features: array<string, string|int|float>}> */
    private function all(): array
    {
        if ($this->records !== null) {
            return $this->records;
        }
        $fh = is_readable($this->csvPath) ? fopen($this->csvPath, 'r') : false;
        if ($fh === false) {
            throw new RuntimeException('Record catalog not readable: ' . $this->csvPath);
        }
        $header = fgetcsv($fh, escape: '');
        if (!is_array($header)) {
            fclose($fh);
            throw new RuntimeException('Record catalog has no header');
        }
        $header = array_map('strval', $header);
        $records = [];
        while (($row = fgetcsv($fh, escape: '')) !== false) {
            if (count($row) !== count($header)) {
                continue;
            }
            $assoc = array_combine($header, $row);
            $features = [];
            foreach (FeatureSchema::FEATURES as $name) {
                $value = (string) ($assoc[$name] ?? '');
                $features[$name] = in_array($name, FeatureSchema::CATEGORICAL, true)
                    ? $value
                    : (str_contains($value, '.') ? (float) $value : (int) $value);
            }
            $id = (int) $assoc['id'];
            $records[$id] = ['id' => $id, 'satisfaction' => (string) $assoc['satisfaction'], 'features' => $features];
        }
        fclose($fh);

        return $this->records = $records;
    }

    /**
     * @param array{id: int, satisfaction: string, features: array<string, string|int|float>} $r
     * @return array<string, mixed>
     */
    private static function summary(array $r): array
    {
        $f = $r['features'];

        return [
            'id' => $r['id'],
            'gender' => $f['Gender'],
            'age' => $f['Age'],
            'customer_type' => $f['Customer Type'],
            'type_of_travel' => $f['Type of Travel'],
            'class' => $f['Class'],
            'flight_distance' => $f['Flight Distance'],
            'satisfaction' => $r['satisfaction'],
        ];
    }
}
