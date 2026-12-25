<?php
namespace TerrariZ\World;

use TerrariZ\TerrariaProtocol\Packet;

class World
{
    public const SECTION_W = 200;
    public const SECTION_H = 150;

    public int $width;
    public int $height;
    public int $spawnX;
    public int $spawnY;
    public float $worldSurface;
    public float $rockLayer;

    public int $time = 0;
    public bool $isDay = true;
    public bool $bloodMoon = false;
    public bool $eclipse = false;
    public int $moonPhase = 0;
    public int $worldId;
    public string $name;
    public string $uuid;
    public int $generatorVersion = 1;
    public int $gameMode = 0;
    public int $moonType = 0;
    public int $treeBG = 0;
    public int $corruptBG = 0;
    public int $jungleBG = 0;
    public int $snowBG = 0;

    /** @var \SplFixedArray<int> active flag (0/1) */
    public \SplFixedArray $active;
    /** @var \SplFixedArray<int> tile type (uint16) */
    public \SplFixedArray $type;

    /** @var array<string, string> cacheKey => encoded payload */
    private array $sectionCache = [];

    public function __construct(int $width, int $height, string $name = 'TerrariZ World')
    {
        $this->width = $width;
        $this->height = $height;
        $this->name = $name;

        $this->spawnX = intdiv($width, 2);
        $this->spawnY = intdiv($height, 2);
        $this->worldSurface = (float) intdiv($height, 2);
        $this->rockLayer = $this->worldSurface + 200.0;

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

    public function clearSectionCache(): void
    {
        $this->sectionCache = [];
    }

    public function getWidth(): int { return $this->width; }
    public function getHeight(): int { return $this->height; }

    public function buildSectionPayload(int $startX, int $startY, int $w, int $h, bool $compressed = true): string
    {
        $startX = max(0, min($this->width - 1, $startX));
        $startY = max(0, min($this->height - 1, $startY));
        $w = max(0, min($this->width - $startX, $w));
        $h = max(0, min($this->height - $startY, $h));

        $cacheKey = "{$startX}:{$startY}:{$w}:{$h}:" . ($compressed ? '1' : '0');
        if (isset($this->sectionCache[$cacheKey])) {
            return $this->sectionCache[$cacheKey];
        }

        $tileStream = $this->encodeTileSectionStream($startX, $startY, $w, $h);

        $usedCompressed = false;
        $tileData = $tileStream;
        if ($compressed) {
            $deflated = gzdeflate($tileStream, 6);
            if ($deflated !== false) {
                $tileData = $deflated;
                $usedCompressed = true;
            }
        }

        $payload =
            Packet::writeBool($usedCompressed) .
            Packet::writeInt32($startX) .
            Packet::writeInt32($startY) .
            Packet::writeInt16($w) .
            Packet::writeInt16($h) .
            $tileData .
            Packet::writeInt16(0) . // chests
            Packet::writeInt16(0) . // signs
            Packet::writeInt16(0);  // tile entities

        if ($usedCompressed && (strlen($payload) + 3) > 65535) {
            $payload =
                Packet::writeBool(false) .
                Packet::writeInt32($startX) .
                Packet::writeInt32($startY) .
                Packet::writeInt16($w) .
                Packet::writeInt16($h) .
                $tileStream .
                Packet::writeInt16(0) .
                Packet::writeInt16(0) .
                Packet::writeInt16(0);
        }

        $this->sectionCache[$cacheKey] = $payload;
        return $payload;
    }

    private function encodeTileSectionStream(int $startX, int $startY, int $w, int $h): string
    {
        $out = '';
        $prevKey = null;
        $prevActive = 0;
        $prevTileId = 0;
        $runLength = 0;

        $flushRun = static function () use (&$out, &$prevActive, &$prevTileId, &$runLength): void {
            if ($runLength <= 0) {
                return;
            }

            $flags1 = 0;
            $flags2 = 0;
            $tileBytes = '';

            if ($prevActive === 1) {
                $flags1 |= 0x02; // active tile
                if ($prevTileId > 255) {
                    $flags1 |= 0x01; // has flags2
                    $flags1 |= 0x20; // uint16 tile type
                    $tileBytes = pack('v', $prevTileId);
                } else {
                    $tileBytes = chr($prevTileId);
                }
            }

            $repeats = min(65535, $runLength - 1);
            $rleBytes = '';
            if ($repeats > 0) {
                if ($repeats <= 255) {
                    $flags1 |= 0x40; // uint8 RLE repeat count
                    $rleBytes = chr($repeats);
                } else {
                    $flags1 |= 0x80; // uint16 RLE repeat count
                    $rleBytes = pack('v', $repeats);
                }
            }

            $out .= chr($flags1);
            if (($flags1 & 0x01) !== 0) {
                $out .= chr($flags2);
            }
            $out .= $tileBytes . $rleBytes;

            $runLength = 0;
        };

        for ($y = $startY; $y < $startY + $h; $y++) {
            $row = $y * $this->width;
            for ($x = $startX; $x < $startX + $w; $x++) {
                $idx = $row + $x;
                $active = (($this->active[$idx] ?? 0) === 1) ? 1 : 0;
                $tileId = $active ? (int) ($this->type[$idx] ?? 0) : 0;
                $key = $active . ':' . $tileId;

                if ($prevKey !== null && ($key !== $prevKey || $runLength >= 65536)) {
                    $flushRun();
                }

                $prevKey = $key;
                $prevActive = $active;
                $prevTileId = $tileId;
                $runLength++;
            }
        }

        $flushRun();
        return $out;
    }
}
