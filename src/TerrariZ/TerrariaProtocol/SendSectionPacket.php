<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;
use TerrariZ\Utils\Logger;
use TerrariZ\World\World;

class SendSectionPacket
{
    public const ID = 10;

    public static function encodeFrame(
        World $world,
        int $startX,
        int $startY,
        int $width,
        int $height,
        bool $compressed = false
    ): ?string {
        $payload = $world->buildSectionPayload($startX, $startY, $width, $height, $compressed);
        try {
            return Packet::encode(self::ID, $payload);
        } catch (\OverflowException $e) {
            Logger::log('warning', $e->getMessage() . " at ({$startX},{$startY} {$width}x{$height})");
            return null;
        }
    }

    public static function send(
        $clientSocket,
        World $world,
        int $startX,
        int $startY,
        int $width,
        int $height,
        Server $server,
        bool $compressed = false,
        bool $flushNow = false
    ): void {
        $frame = self::encodeFrame($world, $startX, $startY, $width, $height, $compressed);
        if ($frame === null) {
            return;
        }
        $server->enqueueClientWrite($clientSocket, $frame, $flushNow);
    }
}
