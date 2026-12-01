<?php
declare(strict_types=1);

namespace Core\Modules\Universe;

use Core\Storage\JsonStorage;
use RuntimeException;

/** Read-only Workbench selection; deliberately ignores player enable/lock state. */
final class UniverseWorkbenchSelectionService
{
    public function __construct(private readonly JsonStorage $storage) {}

    /**
     * Return a saved universe for administrative inspection without changing it.
     * Player lifecycle (enabled/locked) controls gameplay access, not Workbench access.
     */
    public function get(string $universeId): array
    {
        $universeId = trim($universeId);
        if ($universeId === '') {
            throw new RuntimeException('A universe ID is required for Workbench management.');
        }
        if (!preg_match('/^[A-Za-z0-9_-]{3,100}$/', $universeId)) {
            throw new RuntimeException('The universe ID has an invalid format.');
        }

        $record = $this->storage->read('universes', $universeId);
        if (!is_array($record) || (string)($record['id'] ?? '') !== $universeId) {
            throw new RuntimeException('The selected universe does not exist.');
        }

        return $record;
    }
}
