<?php
declare(strict_types=1);

namespace Core\Modules\Characters;

use Core\Modules\ContentCatalog;
use Core\Modules\Universe\UniverseLifecycleGuard;
use Core\Storage\JsonStorage;
use RuntimeException;

/** Revision-checked inventory consolidation. Individual tools and harvested lots retain their identity. */
final class CharacterInventoryService
{
    public function __construct(private JsonStorage $storage) {}

    /** @return array{stack:array,character:array,character_revision:int} */
    public function stack(string $universeId, string $characterId, int $expectedRevision): array
    {
        $universeId = trim($universeId);
        $characterId = trim($characterId);
        if ($universeId === '' || $characterId === '') throw new RuntimeException('universe_id and character_id are required.');
        if ($expectedRevision < 0) throw new RuntimeException('Expected character revision must be zero or greater.');

        $universe = $this->storage->read('universes', $universeId);
        if ($universe === null || (string)($universe['id'] ?? '') !== $universeId) throw new RuntimeException('The selected universe does not exist.');
        UniverseLifecycleGuard::assertCanPerformGameplayAction($universe);
        $itemDefinitions = ContentCatalog::entries('items');
        $summary = ['merged_stacks' => 0, 'merged_units' => 0, 'changed' => false, 'preserved_resource_lots' => 0, 'preserved_tools' => 0];

        $character = $this->storage->transact('characters', $characterId, static function (array $record) use ($universeId, $expectedRevision, $itemDefinitions, &$summary): array {
            if (CharacterUniverseContext::activeUniverseId($record) !== $universeId) throw new RuntimeException('Character does not belong to the selected universe.');
            CharacterLifecycleGuard::assertCanPerformGameplayAction($record);
            $revision = (int)($record['revision'] ?? 0);
            if ($revision !== $expectedRevision) throw new RuntimeException('Character revision conflict: expected ' . $expectedRevision . ', current revision is ' . $revision . '.');

            $rawInventory = is_array($record['inventory'] ?? null) ? $record['inventory'] : [];
            $legacyInventory = array_is_list($rawInventory);
            $inventory = $legacyInventory ? [] : $rawInventory;
            $equipped = is_array($inventory['equipped_tools'] ?? null) ? array_fill_keys(array_map('strval', array_values($inventory['equipped_tools'])), true) : [];
            $totalMergedUnits = 0;
            $mergedStacks = 0;

            // The general item collection may contain stackable records with compatible metadata.
            if (!$legacyInventory && is_array($inventory['items'] ?? null)) {
                [$inventory['items'], $units, $groups] = self::consolidateRows(
                    array_values($inventory['items']), $itemDefinitions, $equipped
                );
                $totalMergedUnits += $units;
                $mergedStacks += $groups;
            }

            // Preserve the legacy list's original representation except where compatible item
            // records can safely be consolidated. Bare string entries are deliberately untouched.
            if ($legacyInventory) {
                [$legacy, $units, $groups] = self::consolidateRows($rawInventory, $itemDefinitions, $equipped);
                if ($units > 0) $record['inventory'] = $legacy;
                $totalMergedUnits += $units;
                $mergedStacks += $groups;
            }

            // Compatible harvested lots may consolidate, but their original records remain in
            // source_lots so QL, origin, timestamps and later consumption provenance survive.
            if (!$legacyInventory && is_array($inventory['resource_lots'] ?? null)) {
                $summary['preserved_resource_lots'] = count($inventory['resource_lots']);
                [$inventory['resource_lots'], $lotUnits, $lotGroups] = self::consolidateResourceLots(array_values($inventory['resource_lots']), $itemDefinitions);
                $totalMergedUnits += $lotUnits;
                $mergedStacks += $lotGroups;
            }
            $summary['preserved_tools'] = count(is_array($inventory['tools'] ?? null) ? $inventory['tools'] : []);

            $summary['merged_stacks'] = $mergedStacks;
            $summary['merged_units'] = $totalMergedUnits;
            $summary['changed'] = $totalMergedUnits > 0;
            if ($summary['changed']) {
                if (!$legacyInventory) $record['inventory'] = $inventory;
                $record['revision'] = $revision + 1;
            }
            return $record;
        });

        return ['stack' => $summary, 'character' => $character, 'character_revision' => (int)($character['revision'] ?? 0)];
    }

    /** @return array{0:array,1:int,2:int} */
    private static function consolidateRows(array $rows, array $definitions, array $equipped): array
    {
        $groups = [];
        foreach ($rows as $index => $row) {
            if (!is_array($row)) continue;
            $itemId = trim((string)($row['item_id'] ?? ''));
            if ($itemId === '') continue;
            $definition = $definitions[$itemId] ?? null;
            if (!is_array($definition) || ($definition['stackable'] ?? false) !== true) continue;
            $instanceId = (string)($row['instance_id'] ?? $row['id'] ?? '');
            if ($instanceId !== '' && isset($equipped[$instanceId])) continue;
            $quantity = (int)($row['quantity'] ?? 1);
            if ($quantity < 1) continue;
            $maxStack = self::maxStack($definition);
            if ($quantity >= $maxStack) continue;

            $metadata = $row;
            unset($metadata['id'], $metadata['instance_id'], $metadata['quantity']);
            // Include all remaining metadata in the compatibility key: different QL, ownership,
            // provenance, creator, creation date or custom fields must never be mixed.
            $fingerprint = hash('sha256', $itemId . "\0" . json_encode($metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $groups[$fingerprint][] = $index;
        }

        $mergedUnits = 0;
        $mergedGroups = 0;
        foreach ($groups as $indices) {
            if (count($indices) < 2) continue;
            $firstIndex = $indices[0];
            $itemId = (string)$rows[$firstIndex]['item_id'];
            $maxStack = self::maxStack($definitions[$itemId]);
            foreach (array_slice($indices, 1) as $sourceIndex) {
                if (!isset($rows[$sourceIndex])) continue;
                $sourceQuantity = max(1, (int)($rows[$sourceIndex]['quantity'] ?? 1));
                while ($sourceQuantity > 0) {
                    // Find the first compatible destination with available capacity.
                    $destinationIndex = null;
                    foreach ($indices as $candidateIndex) {
                        if (!isset($rows[$candidateIndex]) || $candidateIndex >= $sourceIndex) continue;
                        $candidateQuantity = max(1, (int)($rows[$candidateIndex]['quantity'] ?? 1));
                        if ($candidateQuantity < $maxStack) { $destinationIndex = $candidateIndex; break; }
                    }
                    if ($destinationIndex === null) break;
                    $capacity = $maxStack - max(1, (int)($rows[$destinationIndex]['quantity'] ?? 1));
                    $moved = min($capacity, $sourceQuantity);
                    $rows[$destinationIndex]['quantity'] = (int)($rows[$destinationIndex]['quantity'] ?? 1) + $moved;
                    $sourceQuantity -= $moved;
                    $mergedUnits += $moved;
                }
                if ($sourceQuantity === 0) {
                    unset($rows[$sourceIndex]);
                    $mergedGroups++;
                } else {
                    $rows[$sourceIndex]['quantity'] = $sourceQuantity;
                }
            }
        }
        return [array_values($rows), $mergedUnits, $mergedGroups];
    }

    /** Consolidate matching harvested lots while retaining every original lot as provenance. */
    private static function consolidateResourceLots(array $lots, array $definitions): array
    {
        $groups = [];
        foreach ($lots as $index => $lot) {
            if (!is_array($lot)) continue;
            $itemId = trim((string)($lot['item_id'] ?? ''));
            $definition = $definitions[$itemId] ?? null;
            if ($itemId === '' || !is_array($definition) || ($definition['stackable'] ?? false) !== true) continue;
            $quantity = (int)($lot['quantity'] ?? 0);
            if ($quantity < 1 || $quantity >= self::maxStack($definition)) continue;
            $metadata = $lot;
            unset($metadata['id'], $metadata['quantity'], $metadata['recorded_at'], $metadata['created_at'], $metadata['source_lots']);
            $fingerprint = hash('sha256', $itemId . "\0" . json_encode($metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $groups[$fingerprint][] = $index;
        }

        $mergedUnits = 0;
        $mergedGroups = 0;
        foreach ($groups as $indices) {
            if (count($indices) < 2) continue;
            foreach (array_slice($indices, 1) as $sourceIndex) {
                if (!isset($lots[$sourceIndex])) continue;
                $itemId = (string)$lots[$sourceIndex]['item_id'];
                $maxStack = self::maxStack($definitions[$itemId]);
                $sourceQuantity = max(0, (int)($lots[$sourceIndex]['quantity'] ?? 0));
                while ($sourceQuantity > 0) {
                    $destinationIndex = null;
                    foreach ($indices as $candidateIndex) {
                        // Only earlier stacks are destinations. This prevents a source lot from
                        // being redistributed into later lots and preserves stable stack order.
                        if ($candidateIndex >= $sourceIndex || !isset($lots[$candidateIndex])) continue;
                        if ((int)($lots[$candidateIndex]['quantity'] ?? 0) < $maxStack) { $destinationIndex = $candidateIndex; break; }
                    }
                    if ($destinationIndex === null) break;
                    $destinationQuantity = max(0, (int)($lots[$destinationIndex]['quantity'] ?? 0));
                    $moved = min($maxStack - $destinationQuantity, $sourceQuantity);
                    if ($moved < 1) break;

                    if (!is_array($lots[$destinationIndex]['source_lots'] ?? null)) {
                        $original = $lots[$destinationIndex];
                        unset($original['source_lots']);
                        $lots[$destinationIndex]['source_lots'] = [$original];
                    }
                    $provenance = self::takeLotProvenance($lots[$sourceIndex], $moved);
                    $lots[$destinationIndex]['source_lots'] = array_merge($lots[$destinationIndex]['source_lots'], $provenance);
                    $lots[$destinationIndex]['quantity'] = $destinationQuantity + $moved;
                    $lots[$sourceIndex]['quantity'] = $sourceQuantity - $moved;
                    $sourceQuantity -= $moved;
                    $mergedUnits += $moved;
                }
                if ($sourceQuantity === 0) {
                    unset($lots[$sourceIndex]);
                    $mergedGroups++;
                }
            }
        }
        return [array_values($lots), $mergedUnits, $mergedGroups];
    }

    /** Remove quantity from a lot's provenance FIFO and return the moved source fragments. */
    private static function takeLotProvenance(array &$lot, int $quantity): array
    {
        $sources = is_array($lot['source_lots'] ?? null) ? array_values($lot['source_lots']) : [];
        if ($sources === []) {
            $source = $lot;
            unset($source['source_lots']);
            $source['quantity'] = $quantity;
            if ((int)($lot['quantity'] ?? 0) > $quantity) $lot['source_lots'] = [['id' => $source['id'] ?? '', 'item_id' => $source['item_id'] ?? '', 'quantity' => (int)$lot['quantity'] - $quantity] + array_diff_key($source, ['quantity' => true])];
            return [$source];
        }
        $moved = [];
        $remaining = $quantity;
        foreach ($sources as $index => $source) {
            if ($remaining < 1) break;
            if (!is_array($source)) continue;
            $available = max(0, (int)($source['quantity'] ?? 0));
            if ($available < 1) continue;
            $take = min($available, $remaining);
            $piece = $source;
            $piece['quantity'] = $take;
            $moved[] = $piece;
            $sources[$index]['quantity'] = $available - $take;
            $remaining -= $take;
        }
        $lot['source_lots'] = array_values(array_filter($sources, static fn($row) => is_array($row) && (int)($row['quantity'] ?? 0) > 0));
        return $moved;
    }

    private static function maxStack(array $definition): int
    {
        foreach (['max_stack_size', 'max_stack', 'stack_limit'] as $key) {
            if (isset($definition[$key]) && is_numeric($definition[$key])) return max(1, min(100000, (int)$definition[$key]));
        }
        return 99;
    }
}
