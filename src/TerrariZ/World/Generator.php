<?php
namespace TerrariZ\World;

use SplFixedArray;

final class Generator
{
    // Standard Terraria tile IDs
    private const TILE_DIRT        = 0;
    private const TILE_STONE       = 1;
    private const TILE_GRASS       = 2;
    private const TILE_IRON        = 6;
    private const TILE_COPPER      = 7;
    private const TILE_GOLD        = 8;
    private const TILE_SILVER      = 9;
    private const TILE_SAND        = 53;
    private const TILE_ASH         = 57;
    private const TILE_CLAY        = 46;
    private const TILE_TRUNK       = 5;
    private const TILE_LEAF        = 19;
    private const TILE_SNOW        = 147;
    private const TILE_ICE         = 161;
    private const TILE_SANDSTONE   = 164;
    private const TILE_HARD_SAND   = 396;
    private const TILE_CLOUD       = 189;
    private const TILE_RAIN_CLOUD  = 196;

    // Standard Terraria wall IDs
    private const WALL_DIRT        = 1;
    private const WALL_STONE       = 3;
    private const WALL_SNOW        = 40;
    private const WALL_SANDSTONE   = 187;
    private const WALL_OBSIDIAN_BR = 14;

    public static function generate(World $world, ?int $seed = null): void
    {
        $w = (int) $world->width;
        $h = (int) $world->height;
        $seed = $seed ?? random_int(1, 99999999);
        mt_srand($seed);

        $count = $w * $h;
        $hasWall = property_exists($world, 'wall')
            && ($world->wall instanceof SplFixedArray || is_array($world->wall));

        // Allocate/reset SplFixedArray tile buffers
        $world->active = self::ensureFixedArray($world->active ?? null, $count, 0);
        $world->type   = self::ensureFixedArray($world->type ?? null, $count, 0);
        if ($hasWall) {
            $world->wall = self::ensureFixedArray($world->wall ?? null, $count, 0);
        }

        // Layer boundaries
        $surfaceBase = (int) ($h * 0.28);
        $rockLayer   = (int) ($h * 0.45);
        $cavernLayer = (int) ($h * 0.66);
        $hellLayer   = (int) ($h * 0.87);

        $world->worldSurface = $surfaceBase;
        $world->rockLayer    = $rockLayer;

        if (($world->spawnX ?? 0) <= 0 || ($world->spawnX ?? 0) >= $w) {
            $world->spawnX = (int) floor($w / 2);
        }

        // Biome bands (keep spawn center forest/plains)
        $snowStart   = (int) ($w * 0.13);
        $snowEnd     = (int) ($w * 0.33);
        $desertStart = (int) ($w * 0.67);
        $desertEnd   = (int) ($w * 0.87);

        $p1 = mt_rand(0, 100000) / 100.0;
        $p2 = mt_rand(0, 100000) / 100.0;
        $p3 = mt_rand(0, 100000) / 100.0;
        $w1 = mt_rand(0, 100000) / 100.0;
        $w2 = mt_rand(0, 100000) / 100.0;

        $surfaceHeights = array_fill(0, $w, $surfaceBase);
        $biomeBlend     = array_fill(0, $w, 'forest'); // forest | snow | desert

        // 1. Domain-warped terrain heightmap + base strata
        for ($x = 0; $x < $w; $x++) {
            $warp = sin($x * 0.0055 + $w1) * 14.0 + cos($x * 0.017 + $w2) * 5.0;

            $macro = sin(($x + $warp * 3.0) * 0.009 + $p1) * 24.0;
            $mid   = sin($x * 0.028 + $p2) * 10.0;
            $micro = sin($x * 0.085 + $p3) * 3.0;
            $ridge = (1.0 - abs(sin($x * 0.014 + $p2))) * -10.0;

            $hill = $macro + $mid + $micro + $ridge;

            // Smoothly flatten around spawn so initial camera & shelter placement feel natural
            $distFromSpawn = abs($x - $world->spawnX);
            if ($distFromSpawn < 110) {
                $t = $distFromSpawn / 110.0;
                $smooth = $t * $t * (3.0 - 2.0 * $t);
                $hill *= $smooth;
            }

            $groundY = max(48, min($rockLayer - 35, (int) round($surfaceBase + $hill)));
            $surfaceHeights[$x] = $groundY;

            $biome = 'forest';
            if ($x >= $snowStart && $x <= $snowEnd) {
                $biome = 'snow';
            } elseif ($x >= $desertStart && $x <= $desertEnd) {
                $biome = 'desert';
            }
            $biomeBlend[$x] = $biome;

            $dirtDepth  = 24 + (int) round((sin($x * 0.022 + $p2) * 0.5 + 0.5) * 24);
            $rockStartY = $groundY + $dirtDepth;
            $hellWave   = (int) round(sin($x * 0.035 + $p1) * 7.0);

            for ($y = $groundY; $y < $h; $y++) {
                $idx = $y * $w + $x;
                $world->active[$idx] = 1;

                if ($y >= $hellLayer + $hellWave) {
                    $world->type[$idx] = self::TILE_ASH;
                    if ($hasWall) {
                        $world->wall[$idx] = self::WALL_OBSIDIAN_BR;
                    }
                    continue;
                }

                if ($biome === 'snow') {
                    if ($y === $groundY) {
                        $world->type[$idx] = self::TILE_SNOW;
                    } elseif ($y < $rockStartY) {
                        $world->type[$idx] = (mt_rand(0, 5) === 0) ? self::TILE_ICE : self::TILE_SNOW;
                    } elseif ($y < $cavernLayer) {
                        $world->type[$idx] = (mt_rand(0, 2) === 0) ? self::TILE_ICE : self::TILE_STONE;
                    } else {
                        $world->type[$idx] = self::TILE_STONE;
                    }
                    if ($hasWall) {
                        $world->wall[$idx] = ($y < $rockLayer) ? self::WALL_SNOW : self::WALL_STONE;
                    }
                } elseif ($biome === 'desert') {
                    if ($y < $rockStartY + 18) {
                        $world->type[$idx] = self::TILE_SAND;
                    } elseif ($y < $rockStartY + 42) {
                        $world->type[$idx] = self::TILE_HARD_SAND;
                    } elseif ($y < $cavernLayer) {
                        $world->type[$idx] = (mt_rand(0, 3) === 0) ? self::TILE_SANDSTONE : self::TILE_STONE;
                    } else {
                        $world->type[$idx] = self::TILE_STONE;
                    }
                    if ($hasWall) {
                        $world->wall[$idx] = ($y < $rockLayer + 25) ? self::WALL_SANDSTONE : self::WALL_STONE;
                    }
                } else {
                    if ($y === $groundY) {
                        $world->type[$idx] = self::TILE_GRASS;
                    } elseif ($y < $rockStartY) {
                        $world->type[$idx] = self::TILE_DIRT;
                    } else {
                        $world->type[$idx] = self::TILE_STONE;
                    }
                    if ($hasWall) {
                        $world->wall[$idx] = ($y < $rockStartY) ? self::WALL_DIRT : self::WALL_STONE;
                    }
                }
            }
        }

        // 2. Interference caverns (wide underground rooms)
        for ($y = $surfaceBase + 28; $y < $hellLayer - 18; $y++) {
            $row = $y * $w;
            for ($x = 12; $x < $w - 12; $x++) {
                $n = sin($x * 0.038 + $p1) * cos($y * 0.055 + $p2)
                   + cos(($x - $y) * 0.024 + $p3) * 0.55;

                $threshold = ($y > $cavernLayer) ? 0.78 : (($y > $rockLayer) ? 0.88 : 1.04);
                if ($n > $threshold) {
                    $idx = $row + $x;
                    if ($world->type[$idx] !== self::TILE_ASH) {
                        $world->active[$idx] = 0;
                        $world->type[$idx] = 0;
                    }
                }
            }
        }

        // 3. Worm/tunnel cave carving for branching passages
        $tunnelCount = max(18, (int) ($w / 140));
        for ($t = 0; $t < $tunnelCount; $t++) {
            $cx = (float) mt_rand(40, $w - 40);
            $cy = (float) mt_rand($surfaceBase + 20, $hellLayer - 35);
            $angle = (mt_rand(0, 1) === 0 ? 0.0 : M_PI) + (mt_rand(-35, 35) / 100.0);
            $steps = mt_rand(160, 420);
            $radius = mt_rand(2, 4);

            for ($s = 0; $s < $steps; $s++) {
                $r = $radius + (int) round(sin($s * 0.08) * 1.2);
                self::carveDisk($world, (int) round($cx), (int) round($cy), max(2, $r), $hellLayer - 12);

                $angle += (mt_rand(-100, 100) / 100.0) * 0.28;
                $angle = atan2(sin($angle) + 0.12, cos($angle));

                $cx += cos($angle) * 2.1;
                $cy += sin($angle) * 1.9;

                if ($cx < 16 || $cx > $w - 16 || $cy < $surfaceBase + 10 || $cy > $hellLayer - 20) {
                    break;
                }
            }
        }

        // 4. Clay & ore pockets
        self::scatterOre($world, self::TILE_CLAY,   (int) ($w * 0.05), $surfaceBase + 8,  $rockLayer,        3, 6);
        self::scatterOre($world, self::TILE_COPPER, (int) ($w * 0.16), $surfaceBase + 12, $rockLayer + 140,  4, 9);
        self::scatterOre($world, self::TILE_IRON,   (int) ($w * 0.14), $surfaceBase + 28, $hellLayer - 45,   4, 8);
        self::scatterOre($world, self::TILE_SILVER, (int) ($w * 0.11), $rockLayer - 10,   $hellLayer - 30,   3, 7);
        self::scatterOre($world, self::TILE_GOLD,   (int) ($w * 0.08), $rockLayer + 70,   $hellLayer - 20,   3, 7);

        // 5. Open Underworld horizon
        for ($x = 0; $x < $w; $x++) {
            $gapTop = $hellLayer - 36 + (int) round(sin($x * 0.045 + $p3) * 8);
            $gapBot = $hellLayer + (int) round(sin($x * 0.035 + $p1) * 7);
            for ($y = $gapTop; $y < $gapBot; $y++) {
                if ($y >= 0 && $y < $h) {
                    $idx = $y * $w + $x;
                    $world->active[$idx] = 0;
                    $world->type[$idx] = 0;
                }
            }
        }

        // 6. Floating sky islands with cloud bases
        $islandCount = max(3, (int) ($w / 1100));
        for ($i = 0; $i < $islandCount; $i++) {
            $ix = mt_rand(250, $w - 250);
            $iy = mt_rand(55, max(75, $surfaceBase - 75));
            $halfWidth = mt_rand(18, 30);

            for ($dx = -$halfWidth; $dx <= $halfWidth; $dx++) {
                $norm = abs($dx) / (float) $halfWidth;
                $depth = (int) round((1.0 - $norm * $norm) * mt_rand(7, 12));
                $tx = $ix + $dx;
                if ($tx < 4 || $tx >= $w - 4) {
                    continue;
                }

                for ($dy = 0; $dy <= $depth; $dy++) {
                    $ty = $iy + $dy;
                    if ($ty < 4 || $ty >= $h - 4) {
                        continue;
                    }
                    $idx = $ty * $w + $tx;
                    $world->active[$idx] = 1;
                    if ($dy === 0) {
                        $world->type[$idx] = self::TILE_GRASS;
                    } elseif ($dy < $depth - 2) {
                        $world->type[$idx] = ($dy % 4 === 0) ? self::TILE_GOLD : self::TILE_DIRT;
                    } else {
                        $world->type[$idx] = (mt_rand(0, 4) === 0) ? self::TILE_RAIN_CLOUD : self::TILE_CLOUD;
                    }
                }
            }
        }

        // 7. Surface trees on forest grass (avoiding spawn pad)
        for ($x = 24; $x < $w - 24; $x++) {
            if (abs($x - $world->spawnX) < 12) {
                continue;
            }
            if ($biomeBlend[$x] !== 'forest') {
                continue;
            }
            if (mt_rand(0, 6) !== 0) {
                continue;
            }

            $groundY = $surfaceHeights[$x];
            $groundIdx = $groundY * $w + $x;
            if (($world->active[$groundIdx] ?? 0) !== 1 || ($world->type[$groundIdx] ?? 0) !== self::TILE_GRASS) {
                continue;
            }

            $trunkH = mt_rand(5, 11);
            $canPlace = true;
            for ($ty = 1; $ty <= $trunkH + 3; $ty++) {
                $checkIdx = ($groundY - $ty) * $w + $x;
                if (($world->active[$checkIdx] ?? 0) === 1) {
                    $canPlace = false;
                    break;
                }
            }
            if (!$canPlace) {
                continue;
            }

            for ($ty = 1; $ty <= $trunkH; $ty++) {
                $idx = ($groundY - $ty) * $w + $x;
                $world->active[$idx] = 1;
                $world->type[$idx] = self::TILE_TRUNK;
            }

            $crownY = $groundY - $trunkH;
            for ($dy = -3; $dy <= 1; $dy++) {
                for ($dx = -3; $dx <= 3; $dx++) {
                    if (abs($dx) + abs($dy) > 4) {
                        continue;
                    }
                    $lx = $x + $dx;
                    $ly = $crownY + $dy;
                    if ($lx <= 1 || $lx >= $w - 1 || $ly <= 1 || $ly >= $h - 1) {
                        continue;
                    }
                    $lIdx = $ly * $w + $lx;
                    if (($world->active[$lIdx] ?? 0) === 0) {
                        $world->active[$lIdx] = 1;
                        $world->type[$lIdx] = self::TILE_LEAF;
                    }
                }
            }

            $x += 3;
        }

        // 8. Clean spawn clearing & flat starter pad
        $sx = $world->spawnX;
        $sy = $surfaceHeights[$sx];
        $world->spawnY = max(12, $sy - 3);

        for ($dx = -5; $dx <= 5; $dx++) {
            $tx = $sx + $dx;
            if ($tx < 2 || $tx >= $w - 2) {
                continue;
            }
            $padIdx = $sy * $w + $tx;
            $world->active[$padIdx] = 1;
            $world->type[$padIdx] = self::TILE_GRASS;

            for ($dy = -6; $dy < 0; $dy++) {
                $ty = $sy + $dy;
                if ($ty < 2 || $ty >= $h - 2) {
                    continue;
                }
                $idx = $ty * $w + $tx;
                $world->active[$idx] = 0;
                $world->type[$idx] = 0;
            }
        }
    }

    private static function ensureFixedArray(mixed $existing, int $size, int $fill = 0): SplFixedArray
    {
        $arr = ($existing instanceof SplFixedArray && $existing->getSize() === $size)
            ? $existing
            : new SplFixedArray($size);

        for ($i = 0; $i < $size; $i++) {
            $arr[$i] = $fill;
        }

        return $arr;
    }

    private static function carveDisk(World $world, int $cx, int $cy, int $radius, int $maxY): void
    {
        $w = (int) $world->width;
        $h = (int) $world->height;
        $r2 = $radius * $radius;

        for ($dy = -$radius; $dy <= $radius; $dy++) {
            $ty = $cy + $dy;
            if ($ty < 12 || $ty >= min($h - 4, $maxY)) {
                continue;
            }
            for ($dx = -$radius; $dx <= $radius; $dx++) {
                if (($dx * $dx + $dy * $dy) > $r2) {
                    continue;
                }
                $tx = $cx + $dx;
                if ($tx < 4 || $tx >= $w - 4) {
                    continue;
                }
                $idx = $ty * $w + $tx;
                if ($world->type[$idx] !== self::TILE_ASH) {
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
        $w = (int) $world->width;
        $h = (int) $world->height;

        $minY = max(12, min($h - 12, $minY));
        $maxY = max($minY + 1, min($h - 12, $maxY));

        for ($v = 0; $v < $veinCount; $v++) {
            $cx = mt_rand(24, $w - 24);
            $cy = mt_rand($minY, $maxY);
            $steps = mt_rand($minRadius, $maxRadius) * 3;

            for ($s = 0; $s < $steps; $s++) {
                $rx = $cx + mt_rand(-2, 2);
                $ry = $cy + mt_rand(-2, 2);

                if ($rx > 1 && $rx < $w - 1 && $ry > 1 && $ry < $h - 1) {
                    $idx = $ry * $w + $rx;
                    if ($world->active[$idx] === 1) {
                        $existing = $world->type[$idx];
                        if ($existing === self::TILE_DIRT
                            || $existing === self::TILE_STONE
                            || $existing === self::TILE_SNOW
                            || $existing === self::TILE_ICE
                            || $existing === self::TILE_SAND
                        ) {
                            $world->type[$idx] = $tileType;
                        }
                    }
                }

                $cx += mt_rand(-1, 1);
                $cy += mt_rand(-1, 1);
            }
        }
    }
}
