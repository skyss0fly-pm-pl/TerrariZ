<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;
use TerrariZ\Utils\Logger;

class FinishedConnectingToServerPacket
{
    public const PACKET_ID = 129;

    public static function send($client, Server $server, bool $flushNow = true): void
    {
        if ($server->isDebugEnabled) {
            Logger::log('debug', 'TX packet ID 129 (0 bytes), flushNow=' . ($flushNow ? '1' : '0'));
        }

        Packet::writePacket(
            $client,
            self::PACKET_ID,
            '',
            $server,
            $flushNow
        );
    }
}
