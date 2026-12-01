<?php
declare(strict_types=1);

namespace Core\Modules\Skills;

use RuntimeException;

/** Revision-checked Content Management editor and guarded additive skill/recipe migrations. */
final class SkillCatalogManagementService
{
    public function __construct(
        private readonly string $catalogPath,
        private readonly string $backupDir,
        private readonly string $recipeDir,
        private readonly string $characterDir
    ) {}

    public function load(): array
    {
        $raw = @file_get_contents($this->catalogPath);
        if ($raw === false) throw new RuntimeException('Skill definitions could not be loaded.');
        try { $doc = json_decode($raw, true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { throw new RuntimeException('Skill definitions contain invalid JSON.', 0, $e); }
        if (!is_array($doc) || ($doc['schema_version'] ?? null) !== 1
            || !is_int($doc['experience_per_level'] ?? null) || $doc['experience_per_level'] < 1
            || !is_array($doc['entries'] ?? null)) {
            throw new RuntimeException('Skill definitions have an invalid structure.');
        }
        $doc['revision'] = is_int($doc['revision'] ?? null) && $doc['revision'] > 0 ? $doc['revision'] : 1;
        $this->validateEntries($doc['entries']);
        return $doc;
    }

    public function save(int $expectedRevision, array $entries, int $experiencePerLevel): array
    {
        if ($expectedRevision < 1 || $experiencePerLevel < 1 || $experiencePerLevel > 100000) {
            throw new RuntimeException('Skill catalog revision or experience threshold is invalid.');
        }
        $this->validateEntries($entries);
        $dir = dirname($this->catalogPath);
        if (!is_dir($dir) || !is_writable($dir)) throw new RuntimeException('Skill catalog directory is not writable.');
        $lock = @fopen($this->catalogPath . '.lock', 'c+');
        if (!$lock) throw new RuntimeException('Could not lock the skill catalog.');
        try {
            if (!flock($lock, LOCK_EX)) throw new RuntimeException('Could not lock the skill catalog.');
            $current = $this->load();
            if ($current['revision'] !== $expectedRevision) throw new RuntimeException('Skill catalog revision conflict. Reload before saving.');
            $removed = array_diff(array_keys($current['entries']), array_keys($entries));
            foreach ($removed as $id) {
                $refs = $this->skillReferences((string)$id);
                if ($refs !== []) throw new RuntimeException('Cannot delete skill ' . $id . ': it is still referenced by ' . implode('; ', $refs) . '. Disable it instead or resolve those references first.');
            }
            $backup = $this->backupCurrent($current['revision']);
            $doc = [
                'schema_version' => 1,
                'content_version' => (string)($current['content_version'] ?? '0.1.0'),
                'revision' => $current['revision'] + 1,
                'updated_at' => gmdate('c'),
                'description' => (string)($current['description'] ?? 'Data-driven skill definitions.'),
                'experience_per_level' => $experiencePerLevel,
                'entries' => $entries,
            ];
            $this->writeAtomic($this->catalogPath, $doc);
            return ['revision' => $doc['revision'], 'entry_count' => count($entries), 'backup_file' => $backup];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Add Smithing without replacing administrator-managed skill definitions, then migrate matching ingot recipes. */
    public function applyBaselineMigrations(): array
    {
        $result = ['smithing_added' => false, 'recipes_updated' => 0, 'recipe_backups' => []];
        $dir = dirname($this->catalogPath);
        $lock = @fopen($this->catalogPath . '.lock', 'c+');
        if (!$lock) throw new RuntimeException('Could not lock the skill catalog for migration.');
        try {
            if (!flock($lock, LOCK_EX)) throw new RuntimeException('Could not lock the skill catalog for migration.');
            $doc = $this->load();
            $changed = false;
            if (!isset($doc['entries']['smithing'])) {
                $doc['entries']['smithing'] = [
                    'label' => 'Smithing',
                    'description' => 'Process ores into metals and shape metal into useful forms.',
                    'category' => 'Industry',
                    'governing_attribute' => 'strength',
                    'max_level' => 5,
                    'enabled' => true,
                ];
                $result['smithing_added'] = true;
                $changed = true;
            }
            $defaults = [
                'surveying' => ['open_window', 'survey'],
                'geology' => ['execute_action', 'resources.analysis.open'],
                'mining' => ['open_window', 'extraction'],
                'smithing' => ['open_window', 'crafting'],
            ];
            foreach ($doc['entries'] as $id => &$skill) {
                if (!is_array($skill)) continue;
                $default = $defaults[$id] ?? ['open_skill_details', ''];
                if (!isset($skill['click_behavior'])) { $skill['click_behavior'] = $default[0]; $changed = true; }
                if (($skill['click_behavior'] ?? '') === 'open_window' && !isset($skill['click_target']) && $default[1] !== '') { $skill['click_target'] = $default[1]; $changed = true; }
                if (($skill['click_behavior'] ?? '') === 'execute_action' && !isset($skill['click_action']) && $default[1] !== '') { $skill['click_action'] = $default[1]; $changed = true; }
            }
            unset($skill);
            if ($changed) {
                $backup = $this->backupCurrent($doc['revision']);
                $doc['revision']++;
                $doc['updated_at'] = gmdate('c');
                $this->writeAtomic($this->catalogPath, $doc);
                $result['skill_backup'] = $backup;
                $result['click_behaviors_migrated'] = true;
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        if (!is_dir($this->recipeDir)) return $result;
        foreach (glob(rtrim($this->recipeDir, '/') . '/*.json') ?: [] as $path) {
            $raw = @file_get_contents($path);
            if ($raw === false) continue;
            try { $recipeDoc = json_decode($raw, true, 512, JSON_THROW_ON_ERROR); }
            catch (\JsonException) { continue; }
            $recipe = $recipeDoc['entries']['iron_ingot'] ?? null;
            if (!is_array($recipe)) continue;
            $inputs = is_array($recipe['inputs'] ?? null) ? $recipe['inputs'] : [];
            $tools = is_array($recipe['required_tools'] ?? null) ? $recipe['required_tools'] : [];
            $hasIronOre = false; foreach ($inputs as $row) if (is_array($row) && ($row['item_id'] ?? '') === 'iron_ore') $hasIronOre = true;
            $hasFurnace = false; foreach ($tools as $row) if (is_array($row) && ($row['item_id'] ?? '') === 'reduction_furnace') $hasFurnace = true;
            if (!$hasIronOre || !$hasFurnace) continue;
            $required = $recipe['required_skills'] ?? [];
            if (is_array($required) && count($required) === 1
                && ($required[0]['skill_id'] ?? '') === 'smithing'
                && (int)($required[0]['minimum_level'] ?? -1) === 0) continue;

            $recipeLock = @fopen($path . '.lock', 'c+');
            if (!$recipeLock) continue;
            try {
                if (!flock($recipeLock, LOCK_EX)) continue;
                $latestRaw = @file_get_contents($path);
                if ($latestRaw === false) continue;
                try { $latest = json_decode($latestRaw, true, 512, JSON_THROW_ON_ERROR); }
                catch (\JsonException) { continue; }
                $latestRecipe = $latest['entries']['iron_ingot'] ?? null;
                if (!is_array($latestRecipe)) continue;
                $latestInputs = is_array($latestRecipe['inputs'] ?? null) ? $latestRecipe['inputs'] : [];
                $latestTools = is_array($latestRecipe['required_tools'] ?? null) ? $latestRecipe['required_tools'] : [];
                $iron = false; foreach ($latestInputs as $row) if (is_array($row) && ($row['item_id'] ?? '') === 'iron_ore') $iron = true;
                $furnace = false; foreach ($latestTools as $row) if (is_array($row) && ($row['item_id'] ?? '') === 'reduction_furnace') $furnace = true;
                if (!$iron || !$furnace) continue;
                $latestRequired = $latestRecipe['required_skills'] ?? [];
                if (is_array($latestRequired) && count($latestRequired) === 1
                    && ($latestRequired[0]['skill_id'] ?? '') === 'smithing'
                    && (int)($latestRequired[0]['minimum_level'] ?? -1) === 0) continue;
                $rev = max(1, (int)($latest['revision'] ?? 1));
                $backupDir = rtrim($this->backupDir, '/') . '/universe-recipes';
                if (!is_dir($backupDir) && !@mkdir($backupDir, 0770, true) && !is_dir($backupDir)) continue;
                $backup = $backupDir . '/' . basename($path, '.json') . '_r' . $rev . '_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.json';
                if (@file_put_contents($backup, $latestRaw, LOCK_EX) === false || hash_file('sha256', $backup) !== hash('sha256', $latestRaw)) continue;
                $latest['entries']['iron_ingot']['required_skills'] = [['skill_id' => 'smithing', 'minimum_level' => 0]];
                $latest['revision'] = $rev + 1;
                $latest['updated_at'] = gmdate('c');
                $this->writeAtomic($path, $latest);
                $result['recipes_updated']++;
                $result['recipe_backups'][] = basename($backup);
            } finally {
                flock($recipeLock, LOCK_UN);
                fclose($recipeLock);
            }
        }
        return $result;
    }

    private function validateEntries(array $entries): void
    {
        if (count($entries) > 500) throw new RuntimeException('The skill catalog cannot contain more than 500 entries.');
        foreach ($entries as $id => $skill) {
            if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{1,63}$/', $id) || !is_array($skill)
                || !is_string($skill['label'] ?? null) || trim($skill['label']) === '' || strlen($skill['label']) > 100
                || !is_string($skill['description'] ?? null) || strlen($skill['description']) > 1000
                || !is_string($skill['category'] ?? null) || trim($skill['category']) === '' || strlen($skill['category']) > 80
                || !is_string($skill['governing_attribute'] ?? null) || trim($skill['governing_attribute']) === '' || strlen($skill['governing_attribute']) > 64
                || !is_int($skill['max_level'] ?? null) || $skill['max_level'] < 1 || $skill['max_level'] > 100
                || (isset($skill['enabled']) && !is_bool($skill['enabled']))) {
                throw new RuntimeException('Invalid skill definition: ' . (string)$id . '. Check its label, description, category, governing attribute, and maximum level.');
            }
            $behavior = $skill['click_behavior'] ?? 'open_skill_details';
            if (!in_array($behavior, ['open_window', 'open_skill_details', 'execute_action', 'no_action'], true)) throw new RuntimeException('Invalid click behavior for skill ' . $id . '.');
            if ($behavior === 'open_window' && !in_array(($skill['click_target'] ?? ''), ['survey', 'extraction', 'crafting', 'inventory', 'skills', 'character'], true)) throw new RuntimeException('Skill ' . $id . ' must target a registered CORE window.');
            if ($behavior === 'execute_action' && !in_array(($skill['click_action'] ?? ''), ['planetary.survey.open', 'planetary.mining.open', 'resources.analysis.open'], true)) throw new RuntimeException('Skill ' . $id . ' must select a registered gameplay action.');
        }
    }

    private function skillReferences(string $skillId): array
    {
        $refs = [];
        foreach (glob(rtrim($this->recipeDir, '/') . '/*.json') ?: [] as $path) {
            try { $doc = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR); }
            catch (\Throwable) { $refs[] = basename($path) . ' (could not be scanned)'; continue; }
            foreach (($doc['entries'] ?? []) as $recipeId => $recipe) foreach (($recipe['required_skills'] ?? []) as $row) {
                if (is_array($row) && ($row['skill_id'] ?? '') === $skillId) $refs[] = 'recipe ' . $recipeId . ' in ' . basename($path);
            }
        }
        foreach (glob(rtrim($this->characterDir, '/') . '/*.json') ?: [] as $path) {
            try { $character = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR); }
            catch (\Throwable) { $refs[] = basename($path) . ' (could not be scanned)'; continue; }
            if (isset($character['skills']['entries'][$skillId])) $refs[] = 'character skill progress in ' . basename($path);
        }
        return array_values(array_unique($refs));
    }

    private function backupCurrent(int $revision): string
    {
        if (!is_dir($this->backupDir) && !@mkdir($this->backupDir, 0770, true) && !is_dir($this->backupDir)) throw new RuntimeException('Could not create skill catalog backups.');
        $raw = @file_get_contents($this->catalogPath);
        if ($raw === false) throw new RuntimeException('Could not read skill catalog before backup.');
        $backup = rtrim($this->backupDir, '/') . '/skills_r' . $revision . '_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.json';
        if (@file_put_contents($backup, $raw, LOCK_EX) === false || hash_file('sha256', $backup) !== hash('sha256', $raw)) throw new RuntimeException('Skill catalog backup verification failed.');
        return basename($backup);
    }

    private function writeAtomic(string $path, array $doc): void
    {
        $tmp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
        $json = json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;
        if (@file_put_contents($tmp, $json, LOCK_EX) === false || !@rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Could not save catalog document: ' . basename($path));
        }
    }
}
