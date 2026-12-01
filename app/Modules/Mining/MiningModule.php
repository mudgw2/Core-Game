<?php
declare(strict_types=1);

namespace Core\Modules\Mining;

use Core\Modules\ModuleContext;
use Core\Modules\ModuleInterface;
use Core\Modules\Characters\CharacterSkillService;
use Core\Storage\JsonStorage;
use RuntimeException;

/** Registers the deterministic mining proof-of-concept gameplay service. */
final class MiningModule implements ModuleInterface
{
    public function name(): string { return 'core.mining'; }
    public function version(): string { return '0.1.0'; }
    public function dependencies(): array { return ['core.skills', 'core.characters', 'core.universe']; }

    public function boot(ModuleContext $context): void
    {
        $services = $context->services();
        $storage = $services->get('core.storage');
        $skills = $services->get('character.skills');
        if (!$storage instanceof JsonStorage || !$skills instanceof CharacterSkillService) throw new RuntimeException('Mining module requires storage and skill progression services.');
        MiningCatalog::document();
        $services->set('mining.service', new MiningService($storage, $skills));
    }
}
