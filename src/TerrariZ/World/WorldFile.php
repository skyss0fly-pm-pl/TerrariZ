<?php
namespace TerrariZ\World;

class WorldFile
{
    public static function save(World $world, string $path): void
    {
        $fp = fopen($path, 'wb');
        fwrite($fp, pack('VVVVVVV',
            $world->width, $world->height, $world->spawnX, $world->spawnY,
            $world->worldSurface, $world->rockLayer, $world->worldId
        ));
        fwrite($fp, $world->uuid);
        fwrite($fp, chr(strlen($world->name)) . $world->name);

        $count = $world->width * $world->height;
        $activeBin = '';
        $typeBin = '';
        for ($i = 0; $i < $count; $i++) {
            $act = $world->active[$i] ?? 0;
            $activeBin .= chr($act ? 1 : 0);
            if ($act) {
                $typeBin .= pack('v', $world->type[$i] ?? 0);
            }
        }
        fwrite($fp, pack('V', strlen($typeBin)));
        fwrite($fp, $activeBin);
        fwrite($fp, $typeBin);
        fclose($fp);
    }

    public static function load(string $path): World
    {
        $fp = fopen($path, 'rb');
        $hdr = unpack('Vwidth/Vheight/VspawnX/VspawnY/Vsurface/Vrock/VworldId', fread($fp, 28));
        $uuid = fread($fp, 16);
        $nameLen = ord(fread($fp, 1));
        $name = $nameLen > 0 ? fread($fp, $nameLen) : 'TerrariZ World';
        $typeBytesLen = unpack('V', fread($fp, 4))[1];

        $world = new World($hdr['width'], $hdr['height'], $name);
        $world->spawnX = $hdr['spawnX'];
        $world->spawnY = $hdr['spawnY'];
        $world->worldSurface = $hdr['surface'];
        $world->rockLayer = $hdr['rock'];
        $world->worldId = $hdr['worldId'];
        $world->uuid = $uuid;

        $count = $world->width * $world->height;
        $activeBin = fread($fp, $count);
        $typeBin = $typeBytesLen > 0 ? fread($fp, $typeBytesLen) : '';
        fclose($fp);

        $tOffset = 0;
        for ($i = 0; $i < $count; $i++) {
            if (ord($activeBin[$i]) === 1) {
                $world->active[$i] = 1;
                $world->type[$i] = unpack('v', substr($typeBin, $tOffset, 2))[1];
                $tOffset += 2;
            }
        }

        return $world;
    }
}
