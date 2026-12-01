<?php
declare(strict_types=1);
namespace Core\Modules;

use RuntimeException;

/** Per-universe administrative recipe catalogue with revision checks and reversible removal. */
final class UniverseRecipeManagementService
{
    public function __construct(private string $dataDir, private string $globalRecipeFile) {}

    public function load(string $universeId): array
    {
        $path = $this->path($universeId);
        if (!is_file($path)) {
            $global = json_decode((string)file_get_contents($this->globalRecipeFile), true, 512, JSON_THROW_ON_ERROR);
            $entries = $global['entries'] ?? [];
            foreach ($entries as &$entry) { $entry['enabled'] = true; $entry['deleted_at'] = null; }
            unset($entry);
            return ['schema_version' => 1, 'universe_id' => $universeId, 'revision' => 1, 'entries' => $entries];
        }
        $doc = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($doc) || ($doc['universe_id'] ?? '') !== $universeId || !is_array($doc['entries'] ?? null)) {
            throw new RuntimeException('Universe recipe catalogue is invalid.');
        }
        // Newly introduced starter recipes are offered to existing universes without
        // overwriting or deleting any universe-authored recipe with the same ID.
        $global = json_decode((string)file_get_contents($this->globalRecipeFile), true, 512, JSON_THROW_ON_ERROR);
        foreach (($global['entries'] ?? []) as $starterId => $starterRecipe) {
            if (!isset($doc['entries'][$starterId]) && is_array($starterRecipe)) {
                $starterRecipe['enabled'] = true;
                $starterRecipe['deleted_at'] = null;
                $doc['entries'][$starterId] = $starterRecipe;
            }
        }
        return $doc;
    }

    public function save(string $universeId, int $expectedRevision, array $entries): array
    {
        if ($expectedRevision < 1) throw new RuntimeException('Expected revision must be positive.');
        if (count($entries) > 1000) throw new RuntimeException('A universe may contain at most 1000 recipes.');

        foreach ($entries as $id => $recipe) {
            if (!is_string($id) || !preg_match('/^[a-zA-Z0-9_-]{2,64}$/', $id) || !is_array($recipe)) {
                throw new RuntimeException('Recipe IDs and definitions must be valid objects.');
            }
            if (!is_string($recipe['label'] ?? null) || trim($recipe['label']) === '') {
                throw new RuntimeException('Every recipe requires a label.');
            }
            $this->validateInputs($recipe['inputs'] ?? null);
            // New editor format uses an array of output rows. Continue accepting the
            // original single-output object so seeded and older recipes remain valid.
            if (array_key_exists('outputs', $recipe)) {
                $this->validateRows($recipe['outputs'], 'output', false);
                unset($recipe['output']);
            } else {
                $this->validateLegacyOutput($recipe['output'] ?? null);
            }
            $skills = $recipe['required_skills'] ?? [];
            if (!is_array($skills) || !array_is_list($skills)) throw new RuntimeException('Required skills must be a list.');
            foreach ($skills as $index => $requirement) {
                if (!is_array($requirement) || !is_string($requirement['skill_id'] ?? null) || trim($requirement['skill_id']) === '' || !is_int($requirement['minimum_level'] ?? null) || $requirement['minimum_level'] < 1 || $requirement['minimum_level'] > 100) throw new RuntimeException('Required skill row ' . ($index + 1) . ' is invalid.');
            }
            $tools = $recipe['required_tools'] ?? [];
            if (!is_array($tools) || !array_is_list($tools)) throw new RuntimeException('Required tools must be a list.');
            $knownItems = ContentCatalog::entries('items');
            foreach ($tools as $index => $requirement) {
                $toolId = is_array($requirement) ? ($requirement['item_id'] ?? '') : '';
                if (!is_string($toolId) || trim($toolId) === '' || !isset($knownItems[$toolId]) || ($knownItems[$toolId]['category'] ?? '') !== 'tool' || !is_int($requirement['quantity'] ?? null) || $requirement['quantity'] < 1 || $requirement['quantity'] > 1000000) throw new RuntimeException('Required tool row ' . ($index + 1) . ' must reference an existing item classified as a Tool.');
            }
            $time = $recipe['crafting_time'] ?? [];
            if (!is_array($time)) throw new RuntimeException('Crafting time must be an object.');
            $limits = ['years'=>999,'months'=>11,'days'=>30,'hours'=>23,'minutes'=>59,'seconds'=>59];
            foreach ($limits as $unit => $maximum) {
                $value = $time[$unit] ?? 0;
                if (!is_int($value) || $value < 0 || $value > $maximum) throw new RuntimeException('Crafting time ' . $unit . ' is invalid.');
                $time[$unit] = $value;
            }
            $recipe['crafting_time'] = $time;
            $cost = $recipe['crafting_cost'] ?? null;
            if ($cost !== null && (!is_int($cost) && !is_float($cost) || !is_finite((float)$cost) || $cost < 0)) throw new RuntimeException('Crafting cost must be a non-negative number or null.');
            $recipe['required_skills'] = $skills;
            $recipe['required_tools'] = $tools;
            $recipe['crafting_cost'] = $cost;
            $recipe['enabled'] = ($recipe['enabled'] ?? true) !== false;
            $recipe['deleted_at'] = isset($recipe['deleted_at']) && is_string($recipe['deleted_at']) ? $recipe['deleted_at'] : null;
            $entries[$id] = $recipe;
        }

        $dir = rtrim($this->dataDir, '/');
        if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) throw new RuntimeException('Could not create universe recipe storage.');
        $path = $this->path($universeId);
        $lock = fopen($path . '.lock', 'c+');
        if (!$lock) throw new RuntimeException('Could not lock universe recipe catalogue.');
        try {
            if (!flock($lock, LOCK_EX)) throw new RuntimeException('Could not lock universe recipe catalogue.');
            $current = is_file($path) ? json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : $this->load($universeId);
            $revision = (int)($current['revision'] ?? 1);
            if ($revision !== $expectedRevision) throw new RuntimeException('Recipe revision conflict: expected ' . $expectedRevision . ', current revision is ' . $revision . '.');
            if (is_file($path)) {
                $backupDir = $dir . '/backups';
                if (!is_dir($backupDir)) mkdir($backupDir, 0770, true);
                copy($path, $backupDir . '/' . basename($path) . '.r' . $revision . '.' . gmdate('YmdHis') . '.bak');
            }
            $doc = ['schema_version' => 1, 'universe_id' => $universeId, 'revision' => $revision + 1, 'updated_at' => gmdate('c'), 'entries' => $entries];
            $tmp = $path . '.' . bin2hex(random_bytes(5)) . '.tmp';
            file_put_contents($tmp, json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL, LOCK_EX);
            if (!rename($tmp, $path)) { @unlink($tmp); throw new RuntimeException('Could not atomically save recipe catalogue.'); }
            return $doc;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function validateInputs(mixed $inputs): void
    {
        if (!is_array($inputs)) throw new RuntimeException('Recipe inputs must be an array of rows or a legacy item-quantity object.');
        if (array_is_list($inputs)) {
            $this->validateRows($inputs, 'input', true);
            return;
        }
        // Legacy schema: {"iron_ore": 3}.
        foreach ($inputs as $itemId => $quantity) {
            if (!is_string($itemId) || $itemId === '' || !is_int($quantity) || $quantity < 1 || $quantity > 1000000) {
                throw new RuntimeException('Legacy recipe inputs must map item IDs to positive whole-number quantities.');
            }
        }
    }

    private function validateRows(mixed $rows, string $kind, bool $allowQuality): void
    {
        if (!is_array($rows) || !array_is_list($rows) || count($rows) < 1) {
            throw new RuntimeException('Recipe ' . $kind . 's must contain at least one item row.');
        }
        foreach ($rows as $index => $row) {
            if (!is_array($row)) throw new RuntimeException('Recipe ' . $kind . ' row ' . ($index + 1) . ' must be a valid entry.');
            if ($kind === 'input' && isset($row['material_category_id'])) {
                $categories = ContentCatalog::materialCategoriesDocument()['entries'];
                if (!is_string($row['material_category_id']) || !isset($categories[$row['material_category_id']])) throw new RuntimeException('Recipe input row ' . ($index + 1) . ' refers to a material category that does not exist.');
            } elseif (!is_string($row['item_id'] ?? null) || trim($row['item_id']) === '') {
                throw new RuntimeException('Recipe ' . $kind . ' row ' . ($index + 1) . ' requires an existing item or, for inputs, a material category.');
            } elseif (!isset(ContentCatalog::entries('items')[$row['item_id']])) {
                throw new RuntimeException('Recipe ' . $kind . ' row ' . ($index + 1) . ' refers to an item that does not exist in Content Management.');
            }
            $quantity = $row['quantity'] ?? null;
            if (!is_int($quantity) || $quantity < 1 || $quantity > 1000000) {
                throw new RuntimeException('Recipe ' . $kind . ' row ' . ($index + 1) . ' requires a positive whole-number quantity.');
            }
            if ($allowQuality && isset($row['requirements']['minimum_ql'])) {
                $minimumQl = $row['requirements']['minimum_ql'];
                if (!is_int($minimumQl) || $minimumQl < 1 || $minimumQl > 100) {
                    throw new RuntimeException('Recipe input row ' . ($index + 1) . ' Minimum QL must be a whole number from 1 to 100.');
                }
            }
        }
    }

    private function validateLegacyOutput(mixed $output): void
    {
        if (!is_array($output) || !is_string($output['resource'] ?? null) || trim($output['resource']) === '' || !is_int($output['quantity'] ?? null) || $output['quantity'] < 1 || $output['quantity'] > 1000000) {
            throw new RuntimeException('Recipe must define output rows or a valid legacy output object.');
        }
    }

    private function path(string $id): string
    {
        if (!preg_match('/^uni_[a-zA-Z0-9_-]{6,80}$/', $id)) throw new RuntimeException('Invalid universe ID.');
        return rtrim($this->dataDir, '/') . '/' . $id . '.json';
    }
}
