<?php
namespace TerrariZ\TerrariaProtocol;

final class SectionCompletePacket
{
    public const ID = 11;

    public static function encodeFrame(int $startX, int $startY, int $endX, int $endY): string
    {
        // Terraria Packet 11 uses 4x Int32 (little-endian), not Int16
        $body = chr(self::ID) . pack('llll', $startX, $startY, $endX, $endY);
        $totalLen = strlen($body) + 2; // includes 2-byte uint16 LE length prefix
        return pack('v', $totalLen) . $body;
    }
}
