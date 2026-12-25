<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;

final class EssentialTilesPacket implements PacketInterface
{
    public const ID = 8;

    public static function getId(): int
    {
        return self::ID;
    }

    public function handle(array $frame, $clientSocket, Server $server): void
    {
        $data = $frame['data'] ?? '';
        $spawnX = (int) $server->getWorld()->spawnX;
        $spawnY = (int) $server->getWorld()->spawnY;

        if (strlen($data) >= 8) {
            [$reqX, $reqY] = array_values(unpack('l2', substr($data, 0, 8)));
            if ($reqX !== 0 || $reqY !== 0) {
                $spawnX = $reqX;
                $spawnY = $reqY;
            }
        }

        self::send($clientSocket, $server, $spawnX, $spawnY);
    }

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

        // BISECT: 1 section only, uncompressed (compressed = false)
        $firstFrame = SendSectionPacket::encodeFrame($world, $prioX, $prioY, $prioW, $prioH, false);
        if ($firstFrame !== null) {
            $server->enqueueClientWrite($clientSocket, $firstFrame, true);
        }

        $ranges = [[
            intdiv($prioX, 200),
            intdiv($prioY, 150),
            intdiv($prioX + $prioW - 1, 200),
            intdiv($prioY + $prioH - 1, 150),
        ]];
        $server->queueSectionFrames11($clientSocket, $ranges);
    }
}
