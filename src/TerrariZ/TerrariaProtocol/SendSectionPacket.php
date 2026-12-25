<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;
use TerrariZ\World\World;

class SendSectionPacket
{
    public static function encodeFrame(
        World $world,
        int $startX,
        int $startY,
        int $width,
        int $height,
        bool $compressed = true
    ): string {
        $payload = $world->buildSectionPayload($startX, $startY, $width, $height, $compressed);
        return Packet::encode(10, $payload);
    }

    public static function send(
        $clientSocket,
        World $world,
        int $startX,
        int $startY,
        int $width,
        int $height,
        Server $server,
        bool $compressed = true,
        bool $flushNow = false
    ): void {
        $frame = self::encodeFrame($world, $startX, $startY, $width, $height, $compressed);
        $server->enqueueClientWrite($clientSocket, $frame, $flushNow);
    }
}
