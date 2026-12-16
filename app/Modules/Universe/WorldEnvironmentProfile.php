<?php
declare(strict_types=1);

namespace Core\Modules\Universe;

/**
 * One UWP-derived environmental policy shared by procedural world systems.
 * UWP positions: size [1], atmosphere [2], hydrographics [3].
 */
final class WorldEnvironmentProfile
{
    private const HEX = '0123456789ABCDEF';

    public static function fromWorld(array $world): array
    {
        $uwp = strtoupper(trim((string)($world['uwp'] ?? '')));
        $validUwp = strlen($uwp) >= 4
            && str_contains(self::HEX, $uwp[1])
            && str_contains(self::HEX, $uwp[2])
            && str_contains(self::HEX, $uwp[3]);

        $atmosphere = $validUwp
            ? (int)strpos(self::HEX, $uwp[2])
            : max(0, min(15, (int)($world['atmosphere'] ?? 0)));
        $hydrographics = $validUwp
            ? (int)strpos(self::HEX, $uwp[3])
            : max(0, min(10, (int)($world['hydrographics'] ?? 0)));
        $type = strtolower((string)($world['type'] ?? 'terrestrial'));
        $solid = !in_array($type, ['gas_giant', 'asteroid'], true);
        $hasAtmosphere = $atmosphere > 0;
        $surfaceWaterAllowed = $solid && $hasAtmosphere && $hydrographics > 0;

        // Ordinary surface vegetation requires a non-hostile, sufficiently
        // substantial atmosphere as well as UWP hydrographics. Exotic,
        // corrosive, insidious and vacuum atmospheres do not get generic trees.
        $vegetationAllowed = $solid
            && $atmosphere >= 4 && $atmosphere <= 9
            && $hydrographics > 0;

        return [
            'uwp' => $uwp,
            'atmosphere_code' => $atmosphere,
            'hydrographics_code' => $hydrographics,
            'has_atmosphere' => $hasAtmosphere,
            'surface_water_allowed' => $surfaceWaterAllowed,
            'surface_hydrographics_fraction' => $surfaceWaterAllowed ? $hydrographics / 10 : 0.0,
            'ordinary_vegetation_allowed' => $vegetationAllowed,
            'solid_surface' => $solid,
        ];
    }

    public static function encodeDigit(int $value): string
    {
        return self::HEX[max(0, min(15, $value))];
    }
}
