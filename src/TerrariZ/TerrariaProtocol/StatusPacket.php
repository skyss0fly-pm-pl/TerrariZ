<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;

final class StatusPacket
{
    public const ID = 9;

    public static function send($client, Server $server, int $statusMax, string $statusText, int $flags = 0, bool $flushNow = true): void
    {
        $payload = Packet::writeInt32($statusMax)
            . Packet::writeString($statusText)
            . chr($flags & 0xFF);

        Packet::writePacket($client, self::ID, $payload, $server, $flushNow);
    }
}
