
<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;
use TerrariZ\Player\Player;

class CompleteConnectionAndSpawnPacket
{
    public const PACKET_ID = 49;

    public static function send($client, Player $player, Server $server, bool $flushNow = false): void
    {
        $slot = max(0, min(254, (int) ($player->getId() ?? 0)));
        Packet::writePacket(
            $client,
            self::PACKET_ID,
            chr($slot),
            $server,
            $flushNow
        );
    }
}
