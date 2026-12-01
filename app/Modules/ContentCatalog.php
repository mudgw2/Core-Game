<?php
declare(strict_types=1);

namespace Core\Modules;

use Core\Core\Logger;
use RuntimeException;

/** Loads game rules and definitions from editable JSON content files, not PHP constants. */
final class ContentCatalog
{
    private const FILES = ['items' => 'items.json', 'recipes' => 'recipes.json', 'discoveries' => 'discoveries.json', 'ship_modules' => 'ship-modules.json'];
    private static ?string $contentRootOverride = null;

    /** Run a scoped operation against an isolated content directory (used by QA fixtures). */
    public static function withContentRoot(string $root, callable $operation): mixed
    {
        $previous = self::$contentRootOverride;
        self::$contentRootOverride = rtrim($root, '/\\');
        try { return $operation(); }
        finally { self::$contentRootOverride = $previous; }
    }

    private static function contentPath(string $filename): string
    {
        return (self::$contentRootOverride ?? (CORE_ROOT . '/config/content')) . '/' . $filename;
    }

    public static function document(string $name): array
    {
        if (!isset(self::FILES[$name])) throw new RuntimeException('Unknown content catalog: ' . $name);
        $path = self::contentPath(self::FILES[$name]);
        $raw = @file_get_contents($path);
        if ($raw === false) {
            Logger::error('Game content JSON could not be read', ['catalog' => $name, 'path' => $path]);
            throw new RuntimeException('Game content catalog is unavailable: ' . $name);
        }
        try { $document = json_decode($raw, true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) {
            Logger::error('Game content JSON is malformed', ['catalog' => $name, 'path' => $path, 'message' => $e->getMessage()]);
            throw new RuntimeException('Game content catalog contains invalid JSON: ' . $name, 0, $e);
        }
        if (!is_array($document) || !is_array($document['entries'] ?? null) || !is_int($document['schema_version'] ?? null)) {
            Logger::error('Game content JSON has an invalid structure', ['catalog' => $name, 'path' => $path]);
            throw new RuntimeException('Game content catalog has an invalid structure: ' . $name);
        }
        foreach ($document['entries'] as $id => $entry) {
            if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{1,63}$/', $id) || !is_array($entry)) {
                Logger::error('Game content entry failed validation', ['catalog' => $name, 'entry_id' => (string)$id]);
                throw new RuntimeException('Game content catalog contains an invalid entry: ' . $name);
            }
        }
        try { self::validateDefinitions($name, $document['entries']); }
        catch (\Throwable $e) { Logger::error('Game content definitions failed validation', ['catalog' => $name, 'path' => $path, 'message' => $e->getMessage()]); throw $e; }
        if ($name === 'discoveries') {
            $rules = $document['scan_rules'] ?? ['minimum_signals' => 1, 'maximum_signals' => 3];
            if (!is_array($rules) || !is_int($rules['minimum_signals'] ?? null) || !is_int($rules['maximum_signals'] ?? null) || $rules['minimum_signals'] < 1 || $rules['maximum_signals'] < $rules['minimum_signals']) {
                Logger::error('Discovery scan rules are invalid', ['path' => $path, 'scan_rules' => $rules]);
                throw new RuntimeException('Discovery scan rules are invalid in config/content/discoveries.json.');
            }
        }
        $document['catalog'] = $name;
        return $document;
    }

    private static function validateDefinitions(string $name, array $entries, ?array $itemDefinitions = null, ?array $characteristicSchema = null): void
    {
        $items = null;
        if ($name !== 'items') {
            $items = $itemDefinitions ?? self::document('items')['entries'];
        }
        foreach ($entries as $id => $entry) {
            if ($name === 'items') {
                if (!is_string($entry['label'] ?? null) || trim($entry['label']) === '' || strlen($entry['label']) > 120 || !is_string($entry['category'] ?? null) || !is_string($entry['description'] ?? '') || strlen((string)($entry['description'] ?? '')) > 2000 || !is_bool($entry['stackable'] ?? null)) throw new RuntimeException('Invalid item definition: ' . $id);
                $categories = self::itemCategoriesDocument()['entries'];
                if (!isset($categories[$entry['category']])) throw new RuntimeException('Invalid item category for ' . $id . ': ' . (string)$entry['category'] . '. Choose a category defined in config/content/item-categories.json.');
                if (isset($entry['material_category_id'])) {
                    $materialCategories = self::materialCategoriesDocument()['entries'];
                    if (!is_string($entry['material_category_id']) || !isset($materialCategories[$entry['material_category_id']])) throw new RuntimeException('The item ' . $id . ' refers to a material category that does not exist. Choose a valid Material Category in Content Management.');
                }
                self::validateItemCharacteristics($id, $entry, $entry['category'], $characteristicSchema);
            } elseif ($name === 'recipes') {
                if (!is_string($entry['label'] ?? null) || trim($entry['label']) === '' || strlen($entry['label']) > 120 || !is_string($entry['description'] ?? '') || strlen((string)($entry['description'] ?? '')) > 2000 || !is_array($entry['inputs'] ?? null) || $entry['inputs'] === []) throw new RuntimeException('Invalid recipe definition: ' . $id);
                foreach ($entry['inputs'] as $itemId => $quantity) if ((!isset($items[$itemId]) && !self::hasUnresolvedIntegrityIssue($entry)) || !is_int($quantity) || $quantity < 1 || $quantity > 1000000) throw new RuntimeException('Invalid recipe input: ' . $id . '/' . $itemId);
                $output = $entry['output'] ?? [];
                if (!is_array($output) || (!isset($items[$output['resource'] ?? '']) && !self::hasUnresolvedIntegrityIssue($entry)) || !is_int($output['quantity'] ?? null) || $output['quantity'] < 1 || $output['quantity'] > 1000000) throw new RuntimeException('Invalid recipe output: ' . $id);
            } elseif ($name === 'discoveries') {
                $reward = $entry['reward'] ?? [];
                if (!is_string($entry['label'] ?? null) || trim($entry['label']) === '' || !is_string($entry['description'] ?? null) || !is_string($entry['outcome'] ?? null) || strlen($entry['label']) > 120 || strlen($entry['description']) > 2000 || strlen($entry['outcome']) > 2000 || !is_array($reward) || (!isset($items[$reward['resource'] ?? '']) && !self::hasUnresolvedIntegrityIssue($entry)) || !is_int($reward['minimum'] ?? null) || !is_int($reward['maximum'] ?? null) || $reward['minimum'] < 1 || $reward['maximum'] < $reward['minimum'] || $reward['maximum'] > 1000000) throw new RuntimeException('Invalid discovery definition: ' . $id);
            } elseif ($name === 'ship_modules') {
                if (!is_string($entry['label'] ?? null) || trim($entry['label']) === '' || !is_string($entry['slot'] ?? null) || trim($entry['slot']) === '' || strlen($entry['label']) > 120 || strlen($entry['slot']) > 80 || !is_string($entry['description'] ?? '') || strlen((string)($entry['description'] ?? '')) > 2000 || !is_array($entry['inputs'] ?? null) || $entry['inputs'] === []) throw new RuntimeException('Invalid ship module definition: ' . $id);
                foreach ($entry['inputs'] as $itemId => $quantity) if ((!isset($items[$itemId]) && !self::hasUnresolvedIntegrityIssue($entry)) || !is_int($quantity) || $quantity < 1 || $quantity > 1000000) throw new RuntimeException('Invalid ship module input: ' . $id . '/' . $itemId);
            }
        }
    }


    /** Load reusable material groupings used by crafting inputs and item definitions. */
    public static function materialCategoriesDocument(): array
    {
        $path = self::contentPath('material-categories.json');
        $raw = @file_get_contents($path);
        if ($raw === false) throw new RuntimeException('Material category definitions are unavailable.');
        try { $document = json_decode($raw, true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { throw new RuntimeException('Material category definitions contain invalid JSON.', 0, $e); }
        if (!is_array($document) || ($document['schema_version'] ?? null) !== 1 || !is_array($document['entries'] ?? null)) throw new RuntimeException('Material category definitions have an invalid structure.');
        foreach ($document['entries'] as $id => $entry) if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{1,63}$/', $id) || !is_array($entry) || !is_string($entry['label'] ?? null) || trim($entry['label']) === '') throw new RuntimeException('A material category definition is invalid.');
        $document['catalog'] = 'material_categories';
        return $document;
    }

    /** Load typed characteristic definitions for each item category from JSON. */
    public static function itemCharacteristicsDocument(): array
    {
        $path = self::contentPath('item-characteristics.json');
        $raw = @file_get_contents($path);
        if ($raw === false) {
            Logger::error('Item characteristic schema could not be read', ['path' => $path]);
            throw new RuntimeException('Item characteristic definitions are unavailable.');
        }
        try { $document = json_decode($raw, true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) {
            Logger::error('Item characteristic schema is malformed', ['path' => $path, 'message' => $e->getMessage()]);
            throw new RuntimeException('Item characteristic definitions contain invalid JSON.', 0, $e);
        }
        if (!is_array($document) || ($document['schema_version'] ?? null) !== 1 || !is_array($document['categories'] ?? null) || $document['categories'] === []) {
            Logger::error('Item characteristic schema has an invalid structure', ['path' => $path]);
            throw new RuntimeException('Item characteristic definitions have an invalid structure.');
        }
        $knownCategories = self::itemCategoriesDocument()['entries'];
        foreach ($document['categories'] as $categoryId => $category) {
            if (!isset($knownCategories[$categoryId]) || !is_array($category) || !is_array($category['fields'] ?? null)) {
                throw new RuntimeException('Invalid item characteristic category definition: ' . (string)$categoryId);
            }
            foreach ($category['fields'] as $fieldId => $field) {
                if (!is_string($fieldId) || !preg_match('/^[a-z][a-z0-9_]{1,63}$/', $fieldId) || !is_array($field)
                    || !is_string($field['label'] ?? null) || trim($field['label']) === '' || strlen($field['label']) > 100
                    || !in_array($field['type'] ?? null, ['text', 'number', 'integer', 'boolean', 'enum'], true)
                    || !is_bool($field['required'] ?? null)) {
                    throw new RuntimeException('Invalid item characteristic field definition: ' . (string)$categoryId . '/' . (string)$fieldId);
                }
                if (isset($field['min']) && (!is_int($field['min']) && !is_float($field['min']))) throw new RuntimeException('Characteristic minimum must be numeric: ' . $fieldId);
                if (isset($field['max']) && (!is_int($field['max']) && !is_float($field['max']))) throw new RuntimeException('Characteristic maximum must be numeric: ' . $fieldId);
                if (isset($field['min'], $field['max']) && $field['min'] > $field['max']) throw new RuntimeException('Characteristic minimum exceeds maximum: ' . $fieldId);
                if (isset($field['options'])) {
                    if (!is_array($field['options']) || $field['options'] === []) throw new RuntimeException('Characteristic options must be a non-empty object: ' . $fieldId);
                    foreach ($field['options'] as $optionId => $optionLabel) if (!is_string($optionId) || !is_string($optionLabel) || trim($optionLabel) === '') throw new RuntimeException('Invalid characteristic option: ' . $fieldId);
                }
                if (($field['type'] ?? '') === 'enum' && !is_array($field['options'] ?? null)) throw new RuntimeException('Enum characteristic must define options: ' . $fieldId);
                if (array_key_exists('default', $field)) self::validateCharacteristicValue($fieldId, $field, $field['default']);
            }
        }
        foreach ($knownCategories as $categoryId => $_) if (!isset($document['categories'][$categoryId])) throw new RuntimeException('Missing item characteristic schema for category: ' . $categoryId);
        // Keep the same aggregate-document shape as the other catalogs while exposing category schemas too.
        $document['entries'] = $document['categories'];
        $document['catalog'] = 'item_characteristics';
        return $document;
    }

    private static function validateItemCharacteristics(string $itemId, array $entry, string $categoryId, ?array $characteristicSchema = null): void
    {
        $schema = $characteristicSchema ?? self::itemCharacteristicsDocument();
        $fields = $schema['categories'][$categoryId]['fields'] ?? [];
        $values = $entry['characteristics'] ?? [];
        if (!is_array($values)) throw new RuntimeException('Item characteristics must be an object: ' . $itemId);
        foreach ($values as $fieldId => $_value) {
            if (!isset($fields[$fieldId])) throw new RuntimeException('Unknown item characteristic for ' . $itemId . ': ' . (string)$fieldId . '. Add the field to config/content/item-characteristics.json first.');
        }
        foreach ($fields as $fieldId => $field) {
            if (!array_key_exists($fieldId, $values)) {
                // Defaults keep older item definitions readable while they are migrated in the editor.
                if (($field['required'] ?? false) && !array_key_exists('default', $field)) throw new RuntimeException('Required item characteristic is missing: ' . $itemId . '/' . $fieldId);
                continue;
            }
            self::validateCharacteristicValue($itemId . '/' . $fieldId, $field, $values[$fieldId]);
        }
    }

    private static function validateCharacteristicValue(string $path, array $field, mixed $value): void
    {
        $type = $field['type'] ?? '';
        $valid = match ($type) {
            'text' => is_string($value) && (!(($field['required'] ?? false) === true) || trim($value) !== '') && strlen($value) <= (int)($field['max_length'] ?? 500) && strlen($value) >= (int)($field['min_length'] ?? 0),
            'number' => (is_int($value) || is_float($value)) && is_finite((float)$value) && (!isset($field['min']) || $value >= $field['min']) && (!isset($field['max']) || $value <= $field['max']),
            'integer' => is_int($value) && (!isset($field['min']) || $value >= $field['min']) && (!isset($field['max']) || $value <= $field['max']),
            'boolean' => is_bool($value),
            'enum' => is_string($value) && isset($field['options'][$value]),
            default => false,
        };
        if (!$valid) throw new RuntimeException('Invalid value for item characteristic ' . $path . ' (expected ' . $type . ').');
    }

    private static function hasUnresolvedIntegrityIssue(array $entry): bool
    {
        return ($entry['enabled'] ?? true) === false && is_array($entry['integrity_issues'] ?? null) && $entry['integrity_issues'] !== [];
    }

    /** Validate a complete candidate set, including cross-catalog references. */
    public static function validateDocuments(array $documents, ?array $characteristicSchema = null): void
    {
        $required = array_keys(self::FILES);
        foreach ($required as $name) {
            $document = $documents[$name] ?? null;
            if (!is_array($document) || !is_int($document['schema_version'] ?? null) || $document['schema_version'] !== 1 || !is_array($document['entries'] ?? null)) {
                throw new RuntimeException('Invalid schema or entries for content catalog: ' . $name);
            }
            if (isset($document['description']) && (!is_string($document['description']) || strlen($document['description']) > 2000)) {
                throw new RuntimeException('Catalog description must be a string no longer than 2000 characters: ' . $name);
            }
            if (count($document['entries']) > 5000) throw new RuntimeException('Catalog contains more than 5000 entries: ' . $name);
            if (isset($document['revision']) && (!is_int($document['revision']) || $document['revision'] < 1)) throw new RuntimeException('Catalog revision must be a positive integer: ' . $name);
            if (isset($document['content_version']) && (!is_string($document['content_version']) || strlen($document['content_version']) > 80)) throw new RuntimeException('Catalog content_version must be a string of at most 80 characters: ' . $name);
            foreach ($document['entries'] as $id => $entry) {
                if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{1,63}$/', $id) || !is_array($entry)) {
                    throw new RuntimeException('Invalid content entry ID or definition in catalog: ' . $name);
                }
            }
        }
        $items = $documents['items']['entries'];
        foreach ($required as $name) {
            self::validateDefinitions($name, $documents[$name]['entries'], $items, $characteristicSchema);
        }
        $rules = $documents['discoveries']['scan_rules'] ?? ['minimum_signals' => 1, 'maximum_signals' => 3];
        if (!is_array($rules) || !is_int($rules['minimum_signals'] ?? null) || !is_int($rules['maximum_signals'] ?? null) || $rules['minimum_signals'] < 1 || $rules['maximum_signals'] < $rules['minimum_signals'] || $rules['maximum_signals'] > 100) {
            throw new RuntimeException('Discovery scan rules must have integer bounds from 1 to 100, with maximum >= minimum.');
        }
    }

    /** Return the allow-listed public catalog name to on-disk filename mapping. */
    public static function catalogNames(): array
    {
        return array_keys(self::FILES);
    }

    /** @return array<string,array> keyed by stable content ID */
    public static function entries(string $name): array
    {
        return array_filter(self::document($name)['entries'], static fn(array $entry): bool => ($entry['enabled'] ?? true) !== false);
    }

    /** Client-facing catalog projection: disabled definitions and definitions requiring disabled items are withheld. */
    public static function clientDocuments(): array
    {
        $documents=self::allDocuments();
        $items=array_filter($documents['items']['entries'],static fn(array $entry):bool=>($entry['enabled']??true)!==false);
        $documents['items']['entries']=$items;
        foreach(['recipes','discoveries','ship_modules'] as $catalog) {
            foreach($documents[$catalog]['entries'] as $id=>$entry) {
                if(($entry['enabled']??true)===false) { unset($documents[$catalog]['entries'][$id]); continue; }
                $refs=[];
                if($catalog==='recipes') { foreach(($entry['inputs']??[]) as $itemId=>$qty)$refs[]=(string)$itemId; if(is_string($entry['output']['resource']??null))$refs[]=$entry['output']['resource']; }
                elseif($catalog==='discoveries') { if(is_string($entry['reward']['resource']??null))$refs[]=$entry['reward']['resource']; }
                else { foreach(($entry['inputs']??[]) as $itemId=>$qty)$refs[]=(string)$itemId; }
                foreach($refs as $ref) if(!isset($items[$ref])) { unset($documents[$catalog]['entries'][$id]); break; }
            }
        }
        return $documents;
    }

    public static function clientDocument(string $name): array
    {
        $documents=self::clientDocuments();
        if(!isset($documents[$name])) throw new RuntimeException('Unknown client content catalog: '.$name);
        return $documents[$name];
    }

    /** @return list<array> records with their stable ID included */
    public static function listEntries(string $name): array
    {
        $entries = [];
        foreach (self::entries($name) as $id => $entry) $entries[] = ['id' => $id] + $entry;
        return $entries;
    }

    /** Load the JSON-backed category definitions used by the item editor and item validation. */
    public static function itemCategoriesDocument(): array
    {
        $path = self::contentPath('item-categories.json');
        $raw = @file_get_contents($path);
        if ($raw === false) {
            Logger::error('Item category JSON could not be read', ['path' => $path]);
            throw new RuntimeException('Item category definitions are unavailable.');
        }
        try { $document = json_decode($raw, true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) {
            Logger::error('Item category JSON is malformed', ['path' => $path, 'message' => $e->getMessage()]);
            throw new RuntimeException('Item category definitions contain invalid JSON.', 0, $e);
        }
        if (!is_array($document) || ($document['schema_version'] ?? null) !== 1 || !is_array($document['entries'] ?? null) || $document['entries'] === []) {
            Logger::error('Item category JSON has an invalid structure', ['path' => $path]);
            throw new RuntimeException('Item category definitions have an invalid structure.');
        }
        foreach ($document['entries'] as $id => $entry) {
            if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{1,63}$/', $id) || !is_array($entry) || !is_string($entry['label'] ?? null) || trim($entry['label']) === '' || strlen($entry['label']) > 80 || !is_string($entry['description'] ?? '') || strlen((string)($entry['description'] ?? '')) > 500) {
                Logger::error('Item category definition failed validation', ['path' => $path, 'category_id' => (string)$id]);
                throw new RuntimeException('Invalid item category definition: ' . (string)$id);
            }
        }
        $document['catalog'] = 'item_categories';
        return $document;
    }

    public static function allDocuments(): array
    {
        $result = [];
        foreach (array_keys(self::FILES) as $name) $result[$name] = self::document($name);
        $result['item_categories'] = self::itemCategoriesDocument();
        $result['item_characteristics'] = self::itemCharacteristicsDocument();
        return $result;
    }
}
