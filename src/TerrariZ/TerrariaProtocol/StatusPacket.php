<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;

final class StatusPacket
{
    public const ID = 9;

    public static function send($client, Server $server, int $statusMax, string $statusText, int $flags = 0, bool $flushNow = true): void
    {
        // NetworkText literal mode (0x00) + length-prefixed string
        $networkText = chr(0) . Packet::writeString($statusText);

        $payload = Packet::writeInt32($statusMax)
            . $networkText
            . chr($flags & 0xFF);

        Packet::writePacket($client, self::ID, $payload, $server, $flushNow);
    }
}
