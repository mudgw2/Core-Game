<?php
declare(strict_types=1);

namespace Core\Modules\Universe;

use Core\Storage\JsonStorage;
use RuntimeException;

/** Server-side, stable pagination for the Universe Workbench listing. */
final class UniverseListingService
{
    public const PAGE_SIZE = 50;
    private const FILTERS = ['all', 'enabled', 'disabled', 'locked'];

    public function __construct(private JsonStorage $storage) {}

    public function page(int $page = 1, string $search = '', string $filter = 'all'): array
    {
        if ($page < 1) throw new RuntimeException('Page must be 1 or greater.');
        $filter = strtolower(trim($filter));
        if (!in_array($filter, self::FILTERS, true)) throw new RuntimeException('Universe filter must be all, enabled, disabled, or locked.');
        $search = trim($search);
        if (strlen($search) > 120) throw new RuntimeException('Universe search is limited to 120 characters.');
        $needle = strtolower($search);

        $rows = [];
        foreach ($this->storage->all('universes') as $record) {
            if (!is_array($record)) continue;
            $id = trim((string)($record['id'] ?? ''));
            if ($id === '') continue;
            $seed = (string)($record['seed'] ?? $record['baseline']['seed'] ?? '');
            $name = (string)($record['name'] ?? ($seed !== '' ? $seed : $id));
            $lifecycle = is_array($record['lifecycle'] ?? null) ? $record['lifecycle'] : [];
            $enabled = ($lifecycle['enabled'] ?? true) !== false;
            $locked = ($lifecycle['locked'] ?? false) === true;
            if ($filter === 'enabled' && !$enabled) continue;
            if ($filter === 'disabled' && $enabled) continue;
            if ($filter === 'locked' && !$locked) continue;
            if ($needle !== '' && !str_contains(strtolower($name), $needle)
                && !str_contains(strtolower($id), $needle)
                && !str_contains(strtolower($seed), $needle)) continue;

            $sharing = is_array($record['sharing'] ?? null) ? $record['sharing'] : [];
            $rows[] = [
                'id' => $id,
                'name' => $name,
                'seed' => $seed,
                'share_code_available' => ($sharing['enabled'] ?? false) === true && is_string($sharing['code_hash'] ?? null) && $sharing['code_hash'] !== '',
                'lifecycle' => [
                    'enabled' => $enabled,
                    'locked' => $locked,
                    'revision' => max(0, (int)($lifecycle['revision'] ?? 0)),
                ],
                'created_at' => (string)($record['created_at'] ?? ''),
            ];
        }

        usort($rows, static function (array $a, array $b): int {
            $nameOrder = strnatcasecmp($a['name'], $b['name']);
            return $nameOrder !== 0 ? $nameOrder : strcmp($a['id'], $b['id']);
        });

        $total = count($rows);
        $totalPages = max(1, (int)ceil($total / self::PAGE_SIZE));
        $page = min($page, $totalPages);
        $items = array_slice($rows, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE);

        return [
            'universes' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => self::PAGE_SIZE,
                'total' => $total,
                'total_pages' => $totalPages,
                'has_previous' => $page > 1,
                'has_next' => $page < $totalPages,
            ],
            'search' => $search,
            'filter' => $filter,
            'generated_at' => gmdate('c'),
        ];
    }
}
