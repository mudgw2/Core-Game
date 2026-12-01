<?php
declare(strict_types=1);

namespace Core\Modules\Characters;

use Core\Storage\JsonStorage;
use Core\Modules\ContentCatalog;
use Core\Modules\Universe\WorldGenerator;
use RuntimeException;

/** Development Workbench operations. These deliberately bypass player lifecycle gates, but never bypass identity, ownership or revision validation. */
final class CharacterAdministrationService
{
    public const PAGE_SIZE = 50;
    private WorldGenerator $worldGenerator;

    public function __construct(private readonly JsonStorage $storage)
    {
        $this->worldGenerator = new WorldGenerator();
    }

    public function page(string $universeId, int $page = 1, string $search = '', string $filter = 'all'): array
    {
        $universeId = trim($universeId);
        if ($universeId === '') throw new RuntimeException('A managed universe is required.');
        if ($page < 1) throw new RuntimeException('Page must be 1 or greater.');
        $search = trim($search);
        if (strlen($search) > 120) throw new RuntimeException('Character search is limited to 120 characters.');
        $filter = strtolower(trim($filter));
        if (!in_array($filter, ['all', 'enabled', 'disabled', 'deleted'], true)) throw new RuntimeException('Character filter must be all, enabled, disabled, or deleted.');

        $universe = $this->readUniverse($universeId);
        $baseline = is_array($universe['baseline'] ?? null) ? $universe['baseline'] : [];
        $systems = is_array($baseline['systems'] ?? null) ? $baseline['systems'] : [];
        $constellations = is_array($baseline['constellations'] ?? null) ? $baseline['constellations'] : [];
        $constellationNames = [];
        foreach ($constellations as $entry) {
            if (is_array($entry) && isset($entry['id'])) $constellationNames[(string)$entry['id']] = (string)($entry['name'] ?? $entry['id']);
        }
        $systemById = [];
        $worldNames = [];
        $seed = (string)($universe['seed'] ?? $baseline['seed'] ?? '');
        foreach ($systems as $system) {
            if (!is_array($system) || !isset($system['id'])) continue;
            $systemId = (string)$system['id'];
            $systemById[$systemId] = $system;
            foreach ($this->worldGenerator->generateForSystem($seed, $system) as $world) {
                if (isset($world['id'])) $worldNames[$systemId][(string)$world['id']] = (string)($world['name'] ?? $world['id']);
            }
        }

        $needle = strtolower($search);
        $rows = [];
        foreach ($this->storage->all('characters') as $character) {
            if (!is_array($character) || (string)($character['universe_id'] ?? '') !== $universeId) continue;
            $name = (string)($character['name'] ?? 'Unnamed character');
            $id = (string)($character['id'] ?? '');
            if ($needle !== '' && !str_contains(strtolower($name), $needle) && !str_contains(strtolower($id), $needle)) continue;

            $lifecycle = is_array($character['lifecycle'] ?? null) ? $character['lifecycle'] : [];
            $enabled = ($lifecycle['enabled'] ?? true) !== false;
            $deleted = ($lifecycle['admin_deleted'] ?? false) === true;
            if ($filter === 'enabled' && (!$enabled || $deleted)) continue;
            if ($filter === 'disabled' && ($enabled || $deleted)) continue;
            if ($filter === 'deleted' && !$deleted) continue;

            $location = is_array($character['location'] ?? null) ? $character['location'] : [];
            $systemId = trim((string)($character['current_system_id'] ?? $location['system_id'] ?? ''));
            $system = $systemById[$systemId] ?? null;
            $constellationId = trim((string)($character['current_constellation_id'] ?? $location['constellation_id'] ?? ($system['constellation_id'] ?? '')));
            $worldId = trim((string)($character['current_world_id'] ?? $location['world_id'] ?? ''));
            $rows[] = [
                'id' => $id,
                'name' => $name,
                'role' => (string)($character['role'] ?? 'Explorer'),
                'revision' => max(0, (int)($character['revision'] ?? 0)),
                'created_at' => (string)($character['created_at'] ?? ''),
                'lifecycle' => [
                    'enabled' => $enabled,
                    'locked' => ($lifecycle['locked'] ?? false) === true,
                    'admin_deleted' => $deleted,
                ],
                'location' => [
                    'constellation_id' => $constellationId,
                    'constellation_name' => $constellationNames[$constellationId] ?? ($constellationId !== '' ? $constellationId : 'Not assigned'),
                    'system_id' => $systemId,
                    'system_name' => is_array($system) ? (string)($system['name'] ?? $systemId) : ($systemId !== '' ? $systemId : 'Not assigned'),
                    'world_id' => $worldId,
                    'world_name' => $worldId !== '' ? ($worldNames[$systemId][$worldId] ?? 'Unknown world') : 'Not recorded',
                ],
            ];
        }

        usort($rows, static function (array $a, array $b): int {
            $nameOrder = strnatcasecmp($a['name'], $b['name']);
            return $nameOrder !== 0 ? $nameOrder : strcmp($a['id'], $b['id']);
        });
        $total = count($rows);
        $totalPages = max(1, (int)ceil($total / self::PAGE_SIZE));
        $page = min($page, $totalPages);
        return [
            'universe_id' => $universeId,
            'characters' => array_slice($rows, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE),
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
        ];
    }

    /** Return authoritative location choices generated from this universe's saved baseline and seeds. */
    public function locationOptions(string $universeId): array
    {
        $universe = $this->readUniverse(trim($universeId));
        $baseline = is_array($universe['baseline'] ?? null) ? $universe['baseline'] : [];
        $constellations = [];
        foreach (($baseline['constellations'] ?? []) as $constellation) {
            if (!is_array($constellation) || !isset($constellation['id'])) continue;
            $constellations[] = ['id' => (string)$constellation['id'], 'name' => (string)($constellation['name'] ?? $constellation['id'])];
        }
        $systems = [];
        $worlds = [];
        $seed = (string)($universe['seed'] ?? $baseline['seed'] ?? '');
        foreach (($baseline['systems'] ?? []) as $system) {
            if (!is_array($system) || !isset($system['id'])) continue;
            $systemId = (string)$system['id'];
            $constellationId = (string)($system['constellation_id'] ?? '');
            $systems[] = ['id' => $systemId, 'name' => (string)($system['name'] ?? $systemId), 'constellation_id' => $constellationId];
            foreach ($this->worldGenerator->generateForSystem($seed, $system) as $world) {
                if (!isset($world['id'])) continue;
                $worlds[] = [
                    'id' => (string)$world['id'],
                    'name' => (string)($world['name'] ?? $world['id']),
                    'system_id' => $systemId,
                    'constellation_id' => $constellationId,
                    'type' => (string)($world['type'] ?? 'unknown'),
                ];
            }
        }
        return [
            'universe_id' => (string)$universe['id'],
            'constellations' => $constellations,
            'systems' => $systems,
            'worlds' => $worlds,
        ];
    }

    /** Administrative relocation is not player travel: it is not limited by adjacency or player lifecycle. */
    public function updateLocation(string $universeId, string $characterId, string $constellationId, string $systemId, string $worldId, int $expectedRevision): array
    {
        $universeId = trim($universeId);
        $characterId = trim($characterId);
        $constellationId = trim($constellationId);
        $systemId = trim($systemId);
        $worldId = trim($worldId);
        if ($universeId === '' || $characterId === '' || $constellationId === '' || $systemId === '' || $worldId === '') throw new RuntimeException('Universe, character, constellation, system and world are required.');
        if ($expectedRevision < 0) throw new RuntimeException('Expected character revision must be zero or greater.');
        $universe = $this->readUniverse($universeId);
        $system = null;
        foreach (($universe['baseline']['systems'] ?? []) as $candidate) {
            if (is_array($candidate) && (string)($candidate['id'] ?? '') === $systemId) { $system = $candidate; break; }
        }
        if (!is_array($system)) throw new RuntimeException('The selected system does not belong to this universe.');
        if ((string)($system['constellation_id'] ?? '') !== $constellationId) throw new RuntimeException('The selected system does not belong to the selected constellation.');
        $worldExists = false;
        $worldName = '';
        foreach ($this->worldGenerator->generateForSystem((string)($universe['seed'] ?? ''), $system) as $candidate) {
            if ((string)($candidate['id'] ?? '') === $worldId) { $worldExists = true; $worldName = (string)($candidate['name'] ?? $worldId); break; }
        }
        if (!$worldExists) throw new RuntimeException('The selected world does not belong to the selected system.');
        $constellationName = $constellationId;
        foreach (($universe['baseline']['constellations'] ?? []) as $candidate) {
            if (is_array($candidate) && (string)($candidate['id'] ?? '') === $constellationId) { $constellationName = (string)($candidate['name'] ?? $constellationId); break; }
        }

        return $this->storage->transact('characters', $characterId, static function (array $character) use ($universeId, $constellationId, $systemId, $worldId, $expectedRevision, $constellationName, $system, $worldName): array {
            if ((string)($character['universe_id'] ?? '') !== $universeId) throw new RuntimeException('Character does not belong to the managed universe.');
            $revision = (int)($character['revision'] ?? 0);
            if ($revision !== $expectedRevision) throw new RuntimeException('Character revision conflict: expected ' . $expectedRevision . ', current revision is ' . $revision . '.');
            $now = gmdate('c');
            $character['current_constellation_id'] = $constellationId;
            $character['current_system_id'] = $systemId;
            $character['current_world_id'] = $worldId;
            $character['location'] = [
                'universe_id' => $universeId,
                'constellation_id' => $constellationId,
                'system_id' => $systemId,
                'world_id' => $worldId,
                'updated_at' => $now,
            ];
            $route = $character['route_progress'] ?? null;
            if (is_array($route) && ($route['status'] ?? '') === 'active') {
                $route['status'] = 'cancelled';
                $route['cancelled_at'] = $now;
                $route['cancellation_reason'] = 'administrative_location_change';
                $route['updated_at'] = $now;
                $character['route_progress'] = $route;
            }
            $character['revision'] = $revision + 1;
            return $character;
        });
    }


    /** Administrative enable/disable is scoped to the character's home universe and ignores player universe lock state. */
    public function setEnabled(string $universeId, string $characterId, bool $enabled, int $expectedRevision): array
    {
        $universeId = trim($universeId);
        $characterId = trim($characterId);
        if ($universeId === '' || $characterId === '') throw new RuntimeException('Universe and character are required.');
        if ($expectedRevision < 0) throw new RuntimeException('Expected character revision must be zero or greater.');
        $this->readUniverse($universeId);
        return $this->storage->transact('characters', $characterId, static function (array $character) use ($universeId, $enabled, $expectedRevision): array {
            if ((string)($character['universe_id'] ?? '') !== $universeId) throw new RuntimeException('Character does not belong to the managed universe.');
            $revision = (int)($character['revision'] ?? 0);
            if ($revision !== $expectedRevision) throw new RuntimeException('Character revision conflict: expected ' . $expectedRevision . ', current revision is ' . $revision . '.');
            $lifecycle = is_array($character['lifecycle'] ?? null) ? $character['lifecycle'] : [];
            if (($lifecycle['admin_deleted'] ?? false) === true && $enabled) throw new RuntimeException('Character is archived by an administrator. Restore it before enabling gameplay.');
            $current = ($lifecycle['enabled'] ?? true) !== false;
            if ($current === $enabled) return $character;
            $lifecycle['enabled'] = $enabled;
            $lifecycle['updated_at'] = gmdate('c');
            $lifecycle['last_action'] = $enabled ? 'admin_enable' : 'admin_disable';
            $character['lifecycle'] = $lifecycle;
            $character['revision'] = $revision + 1;
            return $character;
        });
    }

    /** Soft-delete/restore: preserve the complete character record and keep restored characters disabled until explicitly enabled. */
    public function setDeleted(string $universeId, string $characterId, bool $deleted, int $expectedRevision): array
    {
        $universeId = trim($universeId);
        $characterId = trim($characterId);
        if ($universeId === '' || $characterId === '') throw new RuntimeException('Universe and character are required.');
        if ($expectedRevision < 0) throw new RuntimeException('Expected character revision must be zero or greater.');
        $this->readUniverse($universeId);
        return $this->storage->transact('characters', $characterId, static function (array $character) use ($universeId, $deleted, $expectedRevision): array {
            if ((string)($character['universe_id'] ?? '') !== $universeId) throw new RuntimeException('Character does not belong to the managed universe.');
            $revision = (int)($character['revision'] ?? 0);
            if ($revision !== $expectedRevision) throw new RuntimeException('Character revision conflict: expected ' . $expectedRevision . ', current revision is ' . $revision . '.');
            $lifecycle = is_array($character['lifecycle'] ?? null) ? $character['lifecycle'] : [];
            if ((($lifecycle['admin_deleted'] ?? false) === true) === $deleted) return $character;
            $now = gmdate('c');
            $lifecycle['admin_deleted'] = $deleted;
            $lifecycle['enabled'] = false;
            $lifecycle['updated_at'] = $now;
            $lifecycle['last_action'] = $deleted ? 'admin_soft_delete' : 'admin_restore';
            if ($deleted) $lifecycle['deleted_at'] = $now;
            else unset($lifecycle['deleted_at']);
            $character['lifecycle'] = $lifecycle;
            $character['revision'] = $revision + 1;
            return $character;
        });
    }

    /** Read inventory and the enabled item definitions available to the Workbench administrator. */
    public function inventory(string $universeId, string $characterId): array
    {
        $universeId = trim($universeId);
        $characterId = trim($characterId);
        $this->readUniverse($universeId);
        $character = $this->storage->read('characters', $characterId);
        if (!is_array($character) || (string)($character['id'] ?? '') !== $characterId) throw new RuntimeException('The selected character does not exist.');
        if ((string)($character['universe_id'] ?? '') !== $universeId) throw new RuntimeException('Character does not belong to the managed universe.');
        $catalog = [];
        foreach (ContentCatalog::entries('items') as $id => $definition) {
            if (!is_array($definition) || ($definition['enabled'] ?? true) === false) continue;
            $catalog[] = [
                'id' => (string)$id,
                'label' => (string)($definition['label'] ?? $id),
                'category' => (string)($definition['category'] ?? 'item'),
                'stackable' => ($definition['stackable'] ?? false) === true,
            ];
        }
        usort($catalog, static fn(array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));
        return [
            'character_id' => $characterId,
            'character_name' => (string)($character['name'] ?? $characterId),
            'revision' => max(0, (int)($character['revision'] ?? 0)),
            'inventory' => is_array($character['inventory'] ?? null) ? $character['inventory'] : [],
            'catalog' => $catalog,
        ];
    }

    /** Add or remove catalog items without replacing any other character state. */
    public function changeInventory(string $universeId, string $characterId, string $itemId, int $quantity, string $action, int $expectedRevision): array
    {
        $universeId = trim($universeId);
        $characterId = trim($characterId);
        $itemId = trim($itemId);
        $action = strtolower(trim($action));
        if ($universeId === '' || $characterId === '' || $itemId === '') throw new RuntimeException('Universe, character and item are required.');
        if (!in_array($action, ['grant', 'remove'], true)) throw new RuntimeException('Inventory action must be grant or remove.');
        if ($quantity < 1 || $quantity > 100) throw new RuntimeException('Inventory quantity must be between 1 and 100.');
        if ($expectedRevision < 0) throw new RuntimeException('Expected character revision must be zero or greater.');
        $this->readUniverse($universeId);
        $catalog = ContentCatalog::entries('items');
        $definition = $catalog[$itemId] ?? null;
        if (!is_array($definition) || ($definition['enabled'] ?? true) === false) throw new RuntimeException('The selected item is missing or disabled in Content Management.');
        $category = strtolower((string)($definition['category'] ?? 'item'));
        $label = (string)($definition['label'] ?? $itemId);
        $now = gmdate('c');

        $character = $this->storage->transact('characters', $characterId, static function (array $character) use ($universeId, $itemId, $quantity, $action, $expectedRevision, $definition, $category, $label, $now): array {
            if ((string)($character['universe_id'] ?? '') !== $universeId) throw new RuntimeException('Character does not belong to the managed universe.');
            $revision = (int)($character['revision'] ?? 0);
            if ($revision !== $expectedRevision) throw new RuntimeException('Character revision conflict: expected ' . $expectedRevision . ', current revision is ' . $revision . '.');
            $inventory = is_array($character['inventory'] ?? null) ? $character['inventory'] : [];
            $resources = is_array($inventory['resources'] ?? null) ? $inventory['resources'] : [];
            $tools = is_array($inventory['tools'] ?? null) ? array_values($inventory['tools']) : [];
            $items = is_array($inventory['items'] ?? null) ? array_values($inventory['items']) : [];
            $equippedTools = is_array($inventory['equipped_tools'] ?? null) ? $inventory['equipped_tools'] : null;
            $remaining = $quantity;

            if ($category === 'resource') {
                $current = max(0, (int)($resources[$itemId] ?? 0));
                if ($action === 'remove' && $current < $quantity) throw new RuntimeException('Cannot remove ' . $quantity . ' ' . $label . '; only ' . $current . ' available.');
                $resources[$itemId] = $action === 'grant' ? $current + $quantity : $current - $quantity;
                if ($resources[$itemId] === 0) unset($resources[$itemId]);
            } elseif ($category === 'tool') {
                if ($action === 'grant') {
                    for ($i = 0; $i < $quantity; $i++) {
                        $instanceId = 'itm_' . bin2hex(random_bytes(12));
                        $tools[] = [
                            'instance_id' => $instanceId,
                            'item_id' => $itemId,
                            'label' => $label,
                            'category' => $category,
                            'tl' => $definition['tl'] ?? null,
                            'ql' => $definition['ql'] ?? null,
                            'cost' => $definition['cost'] ?? null,
                            'weight' => $definition['weight'] ?? null,
                            'durability' => $definition['durability'] ?? null,
                            'characteristics' => is_array($definition['characteristics'] ?? null) ? $definition['characteristics'] : [],
                            'icon_asset' => $definition['icon_asset'] ?? null,
                            'model_asset' => $definition['model_asset'] ?? null,
                            'creator' => (string)($definition['creator'] ?? ''),
                            'owner' => (string)($character['name'] ?? ''),
                            'created_at' => $now,
                            'acquired_at' => $now,
                            'source' => 'admin_grant',
                        ];
                    }
                } else {
                    for ($i = count($tools) - 1; $i >= 0 && $remaining > 0; $i--) {
                        if ((string)($tools[$i]['item_id'] ?? '') !== $itemId) continue;
                        $removedInstanceId = (string)($tools[$i]['instance_id'] ?? '');
                        array_splice($tools, $i, 1);
                        if ($removedInstanceId !== '' && is_array($equippedTools)) {
                            foreach ($equippedTools as $slot => $equipped) {
                                $equippedId = is_array($equipped) ? (string)($equipped['instance_id'] ?? '') : (string)$equipped;
                                if ($equippedId === $removedInstanceId) unset($equippedTools[$slot]);
                            }
                        }
                        $remaining--;
                    }
                    if ($remaining > 0) throw new RuntimeException('Cannot remove ' . $quantity . ' ' . $label . '; only ' . ($quantity - $remaining) . ' available.');
                }
            } else {
                if ($action === 'grant') {
                    $instanceId = 'itm_' . bin2hex(random_bytes(12));
                    $items[] = [
                        'instance_id' => $instanceId,
                        'item_id' => $itemId,
                        'label' => $label,
                        'category' => $category,
                        'quantity' => ($definition['stackable'] ?? false) === true ? $quantity : 1,
                        'tl' => $definition['tl'] ?? null,
                        'ql' => $definition['ql'] ?? null,
                        'cost' => $definition['cost'] ?? null,
                        'weight' => $definition['weight'] ?? null,
                        'durability' => $definition['durability'] ?? null,
                        'characteristics' => is_array($definition['characteristics'] ?? null) ? $definition['characteristics'] : [],
                        'icon_asset' => $definition['icon_asset'] ?? null,
                        'model_asset' => $definition['model_asset'] ?? null,
                        'creator' => (string)($definition['creator'] ?? ''),
                        'owner' => (string)($character['name'] ?? ''),
                        'created_at' => $now,
                        'acquired_at' => $now,
                        'source' => 'admin_grant',
                    ];
                    if (($definition['stackable'] ?? false) !== true && $quantity > 1) {
                        for ($i = 1; $i < $quantity; $i++) {
                            $copy = $items[count($items) - 1];
                            $copy['instance_id'] = 'itm_' . bin2hex(random_bytes(12));
                            $items[] = $copy;
                        }
                    }
                } else {
                    for ($i = count($items) - 1; $i >= 0 && $remaining > 0; $i--) {
                        $storedItemId = is_array($items[$i]) ? (string)($items[$i]['item_id'] ?? $items[$i]['id'] ?? '') : (is_string($items[$i]) ? $items[$i] : '');
                        if ($storedItemId !== $itemId) continue;
                        $available = is_array($items[$i]) ? max(1, (int)($items[$i]['quantity'] ?? 1)) : 1;
                        $take = min($available, $remaining);
                        $remaining -= $take;
                        if ($take >= $available) array_splice($items, $i, 1);
                        else $items[$i]['quantity'] = $available - $take;
                    }
                    if ($remaining > 0) throw new RuntimeException('Cannot remove ' . $quantity . ' ' . $label . '; only ' . ($quantity - $remaining) . ' available.');
                }
            }

            $ledger = is_array($inventory['ledger'] ?? null) ? $inventory['ledger'] : [];
            $ledger[] = [
                'id' => 'admin_' . bin2hex(random_bytes(10)),
                'type' => 'admin_' . $action,
                'item_id' => $itemId,
                'label' => $label,
                'quantity' => $action === 'grant' ? $quantity : -$quantity,
                'recorded_at' => $now,
                'source' => 'character_workbench',
            ];
            $inventory['resources'] = $resources;
            $inventory['tools'] = $tools;
            if (is_array($equippedTools)) $inventory['equipped_tools'] = $equippedTools;
            $inventory['items'] = $items;
            $inventory['ledger'] = $ledger;
            $character['inventory'] = $inventory;
            $character['revision'] = $revision + 1;
            return $character;
        });
        return ['character' => $character, 'inventory' => $this->inventory($universeId, $characterId)];
    }

    private function readUniverse(string $universeId): array
    {
        if ($universeId === '') throw new RuntimeException('A managed universe is required.');
        $universe = $this->storage->read('universes', $universeId);
        if (!is_array($universe) || (string)($universe['id'] ?? '') !== $universeId) throw new RuntimeException('The managed universe does not exist.');
        return $universe;
    }
}
