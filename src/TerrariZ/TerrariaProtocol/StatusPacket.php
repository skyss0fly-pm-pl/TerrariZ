<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;

final class StatusPacket
{
    public const ID = 9;

    public static function send(
        $client,
        Server $server,
        int $statusMax,
        string $text,
        int $flags = 0,
        bool $flushNow = true
    ): void {
        $payload  = pack('V', $statusMax);
        $payload .= Packet::writeNetworkText($text);
        $payload .= pack('C', $flags & 0xFF);

        Packet::writePacket($client, self::ID, $payload, $server, $flushNow);
    }
}
