<?php
declare(strict_types=1);

namespace Core\Modules\Skills;

use RuntimeException;

/** Loads and validates the small, editable skill catalogue. */
final class SkillsCatalog
{
    public static function document(): array
    {
        $path = CORE_ROOT . '/config/content/skills.json';
        $raw = @file_get_contents($path);
        if ($raw === false) throw new RuntimeException('Skill definitions are unavailable.');
        try { $document = json_decode($raw, true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { throw new RuntimeException('Skill definitions contain invalid JSON.', 0, $e); }
        if (!is_array($document) || ($document['schema_version'] ?? null) !== 1
            || !is_int($document['experience_per_level'] ?? null) || $document['experience_per_level'] < 1
            || !is_array($document['entries'] ?? null) || $document['entries'] === []) {
            throw new RuntimeException('Skill definitions have an invalid structure.');
        }
        foreach ($document['entries'] as $id => $skill) {
            if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{1,63}$/', $id)
                || !is_array($skill) || !is_string($skill['label'] ?? null) || trim($skill['label']) === ''
                || strlen($skill['label']) > 100 || !is_string($skill['description'] ?? null)
                || strlen($skill['description']) > 1000 || !is_string($skill['category'] ?? null)
                || !is_string($skill['governing_attribute'] ?? null)
                || !is_int($skill['max_level'] ?? null) || $skill['max_level'] < 1 || $skill['max_level'] > 100
                || (isset($skill['enabled']) && !is_bool($skill['enabled']))) {
                throw new RuntimeException('Invalid skill definition: ' . (string)$id);
            }
        }
        $document['catalog'] = 'skills';
        return $document;
    }
}
