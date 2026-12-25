<?php

namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;

class WorldTilePacket
{
    public const ID = 10;

    public static function sendInitial($client, Server $server): void
    {
        $world = $server->getWorld();

        $sectionW = 200;
        $sectionH = 150;

        for ($sx = 0; $sx < $world->width; $sx += $sectionW) {
            for ($sy = 0; $sy < $world->height; $sy += $sectionH) {
                $w = min($sectionW, $world->width - $sx);
                $h = min($sectionH, $world->height - $sy);

                $payload  = chr(0); // compressed = 0 (raw RLE)
                $payload .= pack('l', $sx);
                $payload .= pack('l', $sy);
                $payload .= pack('v', $w);
                $payload .= pack('v', $h);

                // Tile counts / chest / sign / TE counts (zeroed for empty air sections)
                $payload .= pack('v', 0); // tileTypeCount

                $tileCount = $w * $h;
                while ($tileCount > 0) {
                    $run = min(255, $tileCount);
                    $payload .= chr(0);   // flags = air
                    $payload .= chr($run); // RLE count
                    $tileCount -= $run;
                }

                Packet::writePacket($client, self::ID, $payload, $server, false);
            }
        }

        // Frame sections (Packet 11): startX, startY, endX, endY (int16 LE)
        $endX = (int) floor(($world->width - 1) / $sectionW);
        $endY = (int) floor(($world->height - 1) / $sectionH);
        $framePayload = pack('v', 0)
            . pack('v', 0)
            . pack('v', $endX)
            . pack('v', $endY);

        Packet::writePacket($client, 11, $framePayload, $server, true);
    }
}
