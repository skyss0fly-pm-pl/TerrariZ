<?php
namespace TerrariZ\World;

class Generator
{
    // Standard Terraria tile IDs
    private const TILE_DIRT   = 0;
    private const TILE_STONE  = 1;
    private const TILE_GRASS  = 2;
    private const TILE_IRON   = 6;
    private const TILE_COPPER = 7;
    private const TILE_GOLD   = 8;
    private const TILE_SILVER = 9;
    private const TILE_SAND   = 53;
    private const TILE_ASH    = 57;
    private const TILE_SNOW   = 147;
    private const TILE_ICE    = 161;

    public static function generate(World $world, ?int $seed = null): void
    {
        $w = $world->width;
        $h = $world->height;
        $seed = $seed ?? random_int(1, 99999999);
        mt_srand($seed);

        // Clear existing tile buffers
        $count = $w * $h;
        for ($i = 0; $i < $count; $i++) {
            $world->active[$i] = 0;
            $world->type[$i] = 0;
        }

        // Layer boundaries
        $surfaceBase = (int) ($h * 0.30);
        $rockLayer   = (int) ($h * 0.45);
        $hellLayer   = (int) ($h * 0.88);
        $world->worldSurface = $surfaceBase;
        $world->rockLayer    = $rockLayer;

        // Biome zones (avoiding center spawn)
        $snowStart   = (int) ($w * 0.14);
        $snowEnd     = (int) ($w * 0.32);
        $desertStart = (int) ($w * 0.68);
        $desertEnd   = (int) ($w * 0.86);

        // Random phases for layered sine noise
        $p1 = mt_rand(0, 10000) / 100.0;
        $p2 = mt_rand(0, 10000) / 100.0;
        $p3 = mt_rand(0, 10000) / 100.0;
        $cp1 = mt_rand(0, 10000) / 100.0;
        $cp2 = mt_rand(0, 10000) / 100.0;

        $surfaceHeights = array_fill(0, $w, $surfaceBase);

        // 1. Build terrain heightmap & fill base layers
        for ($x = 0; $x < $w; $x++) {
            // Smooth multi-frequency terrain
            $hill = sin($x * 0.012 + $p1) * 18.0
                  + sin($x * 0.035 + $p2) * 8.0
                  + sin($x * 0.09  + $p3) * 2.5;

            // Flatten slightly around spawn center
            $distFromSpawn = abs($x - $world->spawnX);
            if ($distFromSpawn < 80) {
                $flatten = $distFromSpawn / 80.0;
                $hill *= ($flatten * $flatten);
            }

            $groundY = max(40, min($rockLayer - 30, (int) round($surfaceBase + $hill)));
            $surfaceHeights[$x] = $groundY;

            // Dirt/stone transition wave
            $dirtDepth = 35 + (int) (sin($x * 0.025 + $p2) * 15);
            $rockStartY = $groundY + $dirtDepth;

            $isSnow   = ($x >= $snowStart && $x <= $snowEnd);
            $isDesert = ($x >= $desertStart && $x <= $desertEnd);

            for ($y = $groundY; $y < $h; $y++) {
                $idx = $y * $w + $x;

                if ($y >= $hellLayer + (int) (sin($x * 0.04 + $p1) * 6)) {
                    $type = self::TILE_ASH;
                } elseif ($isSnow) {
                    $type = ($y < $rockStartY) ? self::TILE_SNOW : self::TILE_ICE;
                } elseif ($isDesert && $y < $rockStartY + 25) {
                    $type = self::TILE_SAND;
                } elseif ($y === $groundY) {
                    $type = self::TILE_GRASS;
                } elseif ($y < $rockStartY) {
                    $type = self::TILE_DIRT;
                } else {
                    $type = self::TILE_STONE;
                }

                $world->active[$idx] = 1;
                $world->type[$idx] = $type;
            }
        }

        // 2. Carve underground caves & caverns (simple fast interference noise)
        for ($y = $surfaceBase + 25; $y < $hellLayer - 10; $y++) {
            $row = $y * $w;
            for ($x = 15; $x < $w - 15; $x++) {
                $n = sin($x * 0.045 + $cp1) * cos($y * 0.065 + $cp2)
                   + sin(($x + $y) * 0.03 + $cp1) * 0.6;

                // Deeper layers get slightly larger caverns
                $threshold = ($y > $rockLayer) ? 0.82 : 0.96;

                if ($n > $threshold) {
                    $idx = $row + $x;
                    $world->active[$idx] = 0;
                    $world->type[$idx] = 0;
                }
            }
        }

        // 3. Scatter ore veins by depth
        self::scatterOre($world, self::TILE_COPPER, (int) ($w * 0.12), $surfaceBase + 10, $rockLayer + 120, 4, 9);
        self::scatterOre($world, self::TILE_IRON,   (int) ($w * 0.10), $surfaceBase + 25, $hellLayer - 40,  4, 8);
        self::scatterOre($world, self::TILE_SILVER, (int) ($w * 0.08), $rockLayer,        $hellLayer - 20,  3, 7);
        self::scatterOre($world, self::TILE_GOLD,   (int) ($w * 0.06), $rockLayer + 80,   $hellLayer - 15,  3, 6);

        // 4. Carve open Underworld gap above ash floor
        for ($x = 0; $x < $w; $x++) {
            $gapTop = $hellLayer - 35 + (int) (sin($x * 0.05 + $p3) * 8);
            $gapBot = $hellLayer + (int) (sin($x * 0.04 + $p1) * 6);
            for ($y = $gapTop; $y < $gapBot; $y++) {
                if ($y >= 0 && $y < $h) {
                    $idx = $y * $w + $x;
                    $world->active[$idx] = 0;
                    $world->type[$idx] = 0;
                }
            }
        }

        // 5. Place spawn cleanly above the surface
        $sx = $world->spawnX;
        $sy = $surfaceHeights[$sx];
        $world->spawnY = max(10, $sy - 2);

        // Make sure spawn pocket is clear of stray tiles
        for ($dx = -3; $dx <= 3; $dx++) {
            for ($dy = -4; $dy < 0; $dy++) {
                $tx = $sx + $dx;
                $ty = $sy + $dy;
                if ($tx >= 0 && $tx < $w && $ty >= 0 && $ty < $h) {
                    $idx = $ty * $w + $tx;
                    $world->active[$idx] = 0;
                    $world->type[$idx] = 0;
                }
            }
        }
    }

    private static function scatterOre(
        World $world,
        int $tileType,
        int $veinCount,
        int $minY,
        int $maxY,
        int $minRadius,
        int $maxRadius
    ): void {
        $w = $world->width;
        $h = $world->height;

        $minY = max(10, min($h - 10, $minY));
        $maxY = max($minY + 1, min($h - 10, $maxY));

        for ($v = 0; $v < $veinCount; $v++) {
            $cx = mt_rand(20, $w - 20);
            $cy = mt_rand($minY, $maxY);
            $steps = mt_rand($minRadius, $maxRadius) * 2;

            for ($s = 0; $s < $steps; $s++) {
                $rx = $cx + mt_rand(-2, 2);
                $ry = $cy + mt_rand(-2, 2);

                if ($rx > 1 && $rx < $w - 1 && $ry > 1 && $ry < $h - 1) {
                    $idx = $ry * $w + $rx;
                    // Only replace solid dirt/stone/ice/snow
                    if ($world->active[$idx] === 1) {
                        $existing = $world->type[$idx];
                        if ($existing === self::TILE_DIRT
                            || $existing === self::TILE_STONE
                            || $existing === self::TILE_SNOW
                            || $existing === self::TILE_ICE
                        ) {
                            $world->type[$idx] = $tileType;
                        }
                    }
                }

                // Random walk the vein cluster
                $cx += mt_rand(-1, 1);
                $cy += mt_rand(-1, 1);
            }
        }
    }
}
