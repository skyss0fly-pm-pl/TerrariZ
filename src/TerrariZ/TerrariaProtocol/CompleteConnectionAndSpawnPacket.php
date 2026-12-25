<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;
use TerrariZ\Utils\Logger;

final class CompleteConnectionAndSpawnPacket implements PacketInterface
{
    public const ID = 49;
    public const PACKET_ID = 49;

    public static function getId(): int
    {
        return self::ID;
    }

    public static function send($clientSocket, Server $server, bool $flushNow = true): void
    {
        if ($server->isDebugEnabled) {
            Logger::log('debug', 'TX packet ID 49 (0 bytes), flushNow=' . ($flushNow ? '1' : '0'));
        }

        Packet::writePacket($clientSocket, self::ID, '', $server, $flushNow);
    }

    public function handle(array $frame, $clientSocket, Server $server): void
    {
        // Only run the post-handshake sync once per socket.
        if ($server->isSpawnSent($clientSocket)) {
            return;
        }

        $player = $server->getPlayerBySocket($clientSocket);
        $slotId = $player !== null ? (int) ($player->getId() ?? 0) : 0;

        self::sendFullSpawnSync($clientSocket, $server, $slotId, 100, 100, 20, 20);
    }

    public static function sendFullSpawnSync(
        $clientSocket,
        Server $server,
        int $slotId,
        int $hp = 100,
        int $maxHp = 100,
        int $mana = 20,
        int $maxMana = 20
    ): void {
        $slotByte = chr($slotId & 0xFF);
        $server->markSpawnSent($clientSocket);

        // 1. Nudge connection/spawn completion
        self::send($clientSocket, $server, false);

        // 2. Mark player active in world
        Packet::writePacket($clientSocket, 14, $slotByte . Packet::writeBool(true), $server, false);

        // 3. Sync HP, Mana, and buffs
        Packet::writePacket(
            $clientSocket,
            16,
            Packet::writeInt16($slotId) . Packet::writeInt16($hp) . Packet::writeInt16($maxHp),
            $server,
            false
        );
        Packet::writePacket(
            $clientSocket,
            42,
            Packet::writeInt16($slotId) . Packet::writeInt16($mana) . Packet::writeInt16($maxMana),
            $server,
            false
        );
        PlayerBuffPacket::sendToSocket($clientSocket, $server, $slotId, [], true);
    }
}
