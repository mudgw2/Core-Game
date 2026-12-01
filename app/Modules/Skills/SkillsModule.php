<?php
declare(strict_types=1);

namespace Core\Modules\Skills;

use Core\Modules\Characters\CharacterSkillService;
use Core\Modules\ModuleContext;
use Core\Modules\ModuleInterface;
use Core\Storage\JsonStorage;
use RuntimeException;

/** Registers the reusable character skill progression service. */
final class SkillsModule implements ModuleInterface
{
    public function name(): string { return 'core.skills'; }
    public function version(): string { return '0.1.0'; }
    public function dependencies(): array { return ['core.characters']; }

    public function boot(ModuleContext $context): void
    {
        $storage = $context->services()->get('core.storage');
        if (!$storage instanceof JsonStorage) throw new RuntimeException('Skills module requires core.storage.');
        SkillsCatalog::document();
        $context->services()->set('character.skills', new CharacterSkillService($storage));
    }
}
