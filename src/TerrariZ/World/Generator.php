<?php
namespace TerrariZ\World;

class Generator
{
    public static function generate(World $world): void
    {
        $surface = $world->worldSurface;
        $height = 0;

        for ($x = 0; $x < $world->width; $x++) {
            $height = (int) round($height * 0.85 + random_int(-3, 3) * 0.15);
            $ground = max(10, min($world->height - 60, $surface + $height));

            for ($y = $ground; $y < $world->height; $y++) {
                $type = $y === $ground ? 2 : ($y < $ground + 40 ? 0 : 1);
                $idx = $y * $world->width + $x;
                $world->active[$idx] = 1;
                $world->type[$idx] = $type;
            }
        }

        $world->spawnY = max(1, $surface - 5);
    }
}
