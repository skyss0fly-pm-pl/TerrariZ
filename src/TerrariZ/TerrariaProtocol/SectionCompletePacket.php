<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;

final class SectionCompletePacket
{
    public const ID = 11;

    public static function encodeFrame(int $startX, int $startY, int $endX, int $endY): string
    {
        // Little-endian signed 16-bit (Int16 x 4 = 8 bytes) matching the Section Tile Frame [11] spec
        $body = chr(self::ID)
            . self::packInt16LE($startX)
            . self::packInt16LE($startY)
            . self::packInt16LE($endX)
            . self::packInt16LE($endY);

        $totalLen = strlen($body) + 2; // includes 2-byte uint16 LE length prefix
        return pack('v', $totalLen) . $body;
    }

    public static function send(
        $clientSocket,
        Server $server,
        int $startX,
        int $startY,
        int $endX,
        int $endY,
        bool $flushNow = false
    ): void {
        $frame = self::encodeFrame($startX, $startY, $endX, $endY);
        $server->enqueueClientWrite($clientSocket, $frame, $flushNow);
    }

    private static function packInt16LE(int $value): string
    {
        $clamped = max(-32768, min(32767, $value));
        $unsigned = $clamped < 0 ? $clamped + 65536 : $clamped;
        return pack('v', $unsigned);
    }
}
