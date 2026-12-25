<?php
namespace TerrariZ\World;

class World
{
    public const SECTION_W = 200;
    public const SECTION_H = 150;

    public int $width;
    public int $height;
    public int $spawnX;
    public int $spawnY;
    public int $worldSurface;
    public int $rockLayer;

    public int $time = 0;
    public bool $isDay = true;
    public bool $bloodMoon = false;
    public bool $eclipse = false;
    public int $moonPhase = 0;
    public int $worldId;
    public string $name;
    public string $uuid;
    public int $generatorVersion = 1;
    public int $moonType = 0;
    public int $treeBG = 0;
    public int $corruptBG = 0;
    public int $jungleBG = 0;
    public int $snowBG = 0;

    /** @var \SplFixedArray<int> active flag (0/1) */
    public \SplFixedArray $active;
    /** @var \SplFixedArray<int> tile type (uint16) */
    public \SplFixedArray $type;

    /** @var array<string, string> cacheKey => compressed payload */
    private array $sectionCache = [];

    public function __construct(int $width, int $height, string $name = 'TerrariZ World')
    {
        $this->width = $width;
        $this->height = $height;
        $this->name = $name;

        $this->spawnX = intdiv($width, 2);
        $this->spawnY = intdiv($height, 2);
        $this->worldSurface = intdiv($height, 2);
        $this->rockLayer = $this->worldSurface + 200;

        $this->worldId = random_int(1, 2147483647);
        $this->uuid = random_bytes(16);

        $count = $width * $height;
        $this->active = new \SplFixedArray($count);
        $this->type = new \SplFixedArray($count);
    }

    public function setTile(int $x, int $y, bool $active, int $type = 0): void
    {
        if ($x < 0 || $y < 0 || $x >= $this->width || $y >= $this->height) {
            return;
        }
        $idx = $y * $this->width + $x;
        $this->active[$idx] = $active ? 1 : 0;
        $this->type[$idx] = $active ? $type : 0;
        $this->invalidateSectionAt($x, $y);
    }

    public function invalidateSectionAt(int $x, int $y): void
    {
        $sx = intdiv($x, self::SECTION_W) * self::SECTION_W;
        $sy = intdiv($y, self::SECTION_H) * self::SECTION_H;
        foreach (array_keys($this->sectionCache) as $k) {
            if (str_starts_with($k, "{$sx}:{$sy}:")) {
                unset($this->sectionCache[$k]);
            }
        }
    }

    public function getWidth(): int { return $this->width; }
    public function getHeight(): int { return $this->height; }

    public function buildSectionPayload(int $startX, int $startY, int $w, int $h, bool $compressed = true): string
    {
        $key = "{$startX}:{$startY}:{$w}:{$h}:" . ($compressed ? '1' : '0');
        if (isset($this->sectionCache[$key])) {
            return $this->sectionCache[$key];
        }

        $endX = min($this->width, $startX + $w);
        $endY = min($this->height, $startY + $h);
        $raw = '';

        for ($y = $startY; $y < $endY; $y++) {
            $row = $y * $this->width;
            for ($x = $startX; $x < $endX; $x++) {
                $idx = $row + $x;
                if (($this->active[$idx] ?? 0) === 1) {
                    $raw .= "\x02" . pack('v', $this->type[$idx] ?? 0);
                } else {
                    $raw .= "\x00";
                }
            }
        }

        $tileData = $compressed ? gzdeflate($raw, 1) : $raw;
        $payload =
            Packet::writeBool($compressed) .
            Packet::writeInt32($startX) .
            Packet::writeInt32($startY) .
            Packet::writeInt16($w) .
            Packet::writeInt16($h) .
            $tileData .
            Packet::writeInt16(0) . // chests
            Packet::writeInt16(0) . // signs
            Packet::writeInt16(0);  // tile entities

        return $this->sectionCache[$key] = $payload;
    }
}
