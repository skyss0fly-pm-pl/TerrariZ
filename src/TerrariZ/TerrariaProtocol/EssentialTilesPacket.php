<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;

final class EssentialTilesPacket implements PacketInterface
{
    public const ID = 8;
    private const SECTION_W = 200;
    private const SECTION_H = 150;

    public static function getId(): int
    {
        return self::ID;
    }

    public function handle(array $frame, $clientSocket, Server $server): void
    {
        $data = $frame['data'] ?? '';
        $world = $server->getWorld();

        $spawnX = (int) $world->spawnX;
        $spawnY = (int) $world->spawnY;

        if (strlen($data) >= 8) {
            [$reqX, $reqY] = array_values(unpack('l2', substr($data, 0, 8)));
            // Terraria sends (-1, -1) for default spawn sections
            if ($reqX >= 0 && $reqY >= 0) {
                $spawnX = $reqX;
                $spawnY = $reqY;
            }
        }

        self::send($clientSocket, $server, $spawnX, $spawnY, false);
    }

    public static function send(
        $clientSocket,
        Server $server,
        int $spawnX,
        int $spawnY,
        bool $compressed = false
    ): void {
        $world = $server->getWorld();
        $width = $world->getWidth();
        $height = $world->getHeight();

        $clampedX = max(0, min($width - 1, $spawnX));
        $clampedY = max(0, min($height - 1, $spawnY));

        $maxPrioX = max(0, $width - self::SECTION_W);
        $maxPrioY = max(0, $height - self::SECTION_H);

        $prioX = min($maxPrioX, intdiv($clampedX, self::SECTION_W) * self::SECTION_W);
        $prioY = min($maxPrioY, intdiv($clampedY, self::SECTION_H) * self::SECTION_H);

        $prioW = min(self::SECTION_W, $width - $prioX);
        $prioH = min(self::SECTION_H, $height - $prioY);

        $ranges = [];
        $frames = [];
        $sentImmediateSections = 0;

        $firstFrame = SendSectionPacket::encodeFrame($world, $prioX, $prioY, $prioW, $prioH, $compressed);
        if ($firstFrame !== null) {
            $ranges[] = [
                $prioX,
                $prioY,
                $prioX + $prioW - 1,
                $prioY + $prioH - 1,
            ];
        }

        for ($x = 0; $x < $width; $x += self::SECTION_W) {
            for ($y = 0; $y < $height; $y += self::SECTION_H) {
                if ($x === $prioX && $y === $prioY) {
                    continue;
                }
                $w = min(self::SECTION_W, $width - $x);
                $h = min(self::SECTION_H, $height - $y);

                $frame = SendSectionPacket::encodeFrame($world, $x, $y, $w, $h, $compressed);
                if ($frame !== null) {
                    $frames[] = $frame;
                    $ranges[] = [
                        $x,
                        $y,
                        $x + $w - 1,
                        $y + $h - 1,
                    ];
                }
            }
        }

        $totalRanges = count($ranges);
        if ($totalRanges > 0) {
            StatusPacket::send($clientSocket, $server, $totalRanges, 'Receiving tile data', 0, false);
        }

        if ($firstFrame !== null) {
            $server->enqueueClientWrite($clientSocket, $firstFrame, true);
            $sentImmediateSections = 1;
        }

        if ($frames !== [] || $sentImmediateSections > 0) {
            $server->queueSectionFrames($clientSocket, $frames, $sentImmediateSections);
        }
        if ($ranges !== []) {
            $server->queueSectionFrames11($clientSocket, $ranges);
        }
    }
}
