<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;

final class EssentialTilesPacket
{
    public static function send($clientSocket, Server $server, int $spawnX, int $spawnY): void
    {
        $world = $server->getWorld();
        $width = $world->getWidth();
        $height = $world->getHeight();

        $clampedX = max(0, min($width - 1, $spawnX));
        $clampedY = max(0, min($height - 1, $spawnY));

        $prioX = max(0, min(max(0, $width - 200), intdiv($clampedX, 200) * 200));
        $prioY = max(0, min(max(0, $height - 150), intdiv($clampedY, 150) * 150));

        $prioW = min(200, $width - $prioX);
        $prioH = min(150, $height - $prioY);

        $ranges = [];
        $frames = [];

        $firstFrame = SendSectionPacket::encodeFrame($world, $prioX, $prioY, $prioW, $prioH, true);
        $ranges[] = [$prioX, $prioY, $prioX + $prioW, $prioY + $prioH];
        $server->enqueueClientWrite($clientSocket, $firstFrame, true);

        for ($x = 0; $x < $width; $x += 200) {
            for ($y = 0; $y < $height; $y += 150) {
                if ($x === $prioX && $y === $prioY) {
                    continue;
                }
                $w = min(200, $width - $x);
                $h = min(150, $height - $y);
                $frames[] = SendSectionPacket::encodeFrame($world, $x, $y, $w, $h, true);
                $ranges[] = [$x, $y, $x + $w, $y + $h];
            }
        }

        if ($frames !== []) {
            $server->queueSectionFrames($clientSocket, $frames);
        }
        $server->queueSectionFrames11($clientSocket, $ranges);
    }
}
