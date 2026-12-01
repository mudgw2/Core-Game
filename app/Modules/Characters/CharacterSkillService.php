<?php
declare(strict_types=1);

namespace Core\Modules\Characters;

use Core\Modules\Skills\SkillsCatalog;
use Core\Storage\JsonStorage;
use RuntimeException;

/** Presents a character's skills and applies server-authoritative experience awards. */
final class CharacterSkillService
{
    public function __construct(private readonly JsonStorage $storage) {}

    public function getSheet(string $characterId): array
    {
        $characterId = trim($characterId);
        if ($characterId === '') throw new RuntimeException('A character_id is required.');
        $character = $this->storage->read('characters', $characterId);
        if (!is_array($character) || ($character['id'] ?? null) !== $characterId) throw new RuntimeException('The selected character does not exist.');
        return $this->sheetForCharacter($character);
    }

    /** Return definitions merged with persisted progress without mutating legacy character records. */
    public function sheetForCharacter(array $character): array
    {
        $document = SkillsCatalog::document();
        $skillState = is_array($character['skills'] ?? null) ? $character['skills'] : [];
        $savedEntries = is_array($skillState['entries'] ?? null) ? $skillState['entries'] : [];
        $entries = [];
        foreach ($document['entries'] as $id => $definition) {
            $saved = is_array($savedEntries[$id] ?? null) ? $savedEntries[$id] : [];
            $level = max(0, min((int)$definition['max_level'], (int)($saved['level'] ?? 0)));
            $experience = max(0, (int)($saved['experience'] ?? 0));
            $totalExperience = max(0, (int)($saved['total_experience'] ?? 0));
            $maxed = $level >= (int)$definition['max_level'];
            $needed = $maxed ? 0 : (int)$document['experience_per_level'] * ($level + 1);
            if ($maxed) $experience = 0;
            elseif ($experience >= $needed) $experience = $needed - 1;
            $entries[] = [
                'id' => $id,
                'label' => (string)$definition['label'],
                'description' => (string)$definition['description'],
                'category' => (string)$definition['category'],
                'governing_attribute' => (string)$definition['governing_attribute'],
                'click_behavior' => (string)($definition['click_behavior'] ?? 'open_skill_details'),
                'click_target' => (string)($definition['click_target'] ?? ''),
                'click_action' => (string)($definition['click_action'] ?? ''),
                'level' => $level,
                'experience' => $experience,
                'total_experience' => $totalExperience,
                'experience_for_next_level' => $needed,
                'progress_percent' => $maxed || $needed < 1 ? 100 : (int)floor(($experience / $needed) * 100),
                'max_level' => (int)$definition['max_level'],
                'is_max_level' => $maxed,
            ];
        }
        return ['schema_version' => 1, 'entries' => $entries];
    }

    /**
     * Award experience inside an existing character-record transaction.
     * This method intentionally does not write storage itself, so callers can
     * commit skill progression and its gameplay reward in one character update.
     */
    public function awardExperienceInRecord(array &$character, string $skillId, int $amount, string $source): array
    {
        $skillId = trim($skillId);
        $source = trim($source);
        if ($amount < 1 || $amount > 100000 || $source === '' || strlen($source) > 80) throw new RuntimeException('Skill experience award is invalid.');
        $document = SkillsCatalog::document();
        $definition = $document['entries'][$skillId] ?? null;
        if (!is_array($definition)) throw new RuntimeException('Unknown skill: ' . $skillId);
        if (($definition['enabled'] ?? true) === false) throw new RuntimeException('The skill ' . $skillId . ' is disabled and cannot receive experience.');

        $skills = is_array($character['skills'] ?? null) ? $character['skills'] : ['schema_version' => 1, 'entries' => []];
        $entries = is_array($skills['entries'] ?? null) ? $skills['entries'] : [];
        $saved = is_array($entries[$skillId] ?? null) ? $entries[$skillId] : [];
        $level = max(0, min((int)$definition['max_level'], (int)($saved['level'] ?? 0)));
        $experience = max(0, (int)($saved['experience'] ?? 0));
        $totalExperience = max(0, (int)($saved['total_experience'] ?? 0)) + $amount;
        $experience += $amount;
        $maxLevel = (int)$definition['max_level'];
        $base = (int)$document['experience_per_level'];
        $levelsGained = 0;
        while ($level < $maxLevel) {
            $required = $base * ($level + 1);
            if ($experience < $required) break;
            $experience -= $required;
            $level++;
            $levelsGained++;
        }
        if ($level >= $maxLevel) $experience = 0;
        $entry = [
            'level' => $level,
            'experience' => $experience,
            'total_experience' => $totalExperience,
            'updated_at' => gmdate('c'),
            'last_source' => $source,
        ];
        $entries[$skillId] = $entry;
        $skills['schema_version'] = 1;
        $skills['entries'] = $entries;
        $character['skills'] = $skills;

        return [
            'id' => $skillId,
            'label' => (string)$definition['label'],
            'level' => $level,
            'experience' => $experience,
            'total_experience' => $totalExperience,
            'levels_gained' => $levelsGained,
            'is_max_level' => $level >= $maxLevel,
        ];
    }
}
