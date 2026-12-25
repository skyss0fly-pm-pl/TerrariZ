<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;

final class SpawnPlayerPacket implements PacketInterface
{
    public const ID = 12;

    public static function getId(): int
    {
        return self::ID;
    }

    public function handle(array $frame, $clientSocket, Server $server): void
    {
        $data = $frame['data'] ?? '';
        if (strlen($data) < 10) {
            return;
        }

        $reader = new Packet($data);
        $playerId = $reader->readByte();
        $spawnX = $reader->readInt16();
        $spawnY = $reader->readInt16();
        $respawnTimeRemaining = $reader->readInt32();
        $spawnContext = $reader->readByte();

        $player = $server->getPlayerBySocket($clientSocket);
        if ($player !== null) {
            if (method_exists($player, 'setPosition')) {
                $player->setPosition((float) $spawnX, (float) $spawnY);
            }
            if (method_exists($player, 'setSpawnContext')) {
                $player->setSpawnContext($spawnContext);
            }
        }

        if ($respawnTimeRemaining <= 0) {
            $server->markSpawnSent($clientSocket);

            // Sync minimal stats to the spawning client so it exits the loading screen cleanly
            $slotByte = chr($playerId & 0xFF);
            Packet::writePacket($clientSocket, 14, $slotByte . Packet::writeBool(true), $server, false);
            Packet::writePacket(
                $clientSocket,
                16,
                Packet::writeInt16($playerId) . Packet::writeInt16(100) . Packet::writeInt16(100),
                $server,
                false
            );
            Packet::writePacket(
                $clientSocket,
                42,
                Packet::writeInt16($playerId) . Packet::writeInt16(20) . Packet::writeInt16(20),
                $server,
                false
            );
            Packet::writePacket($clientSocket, 50, $slotByte . str_repeat("\x00", 44), $server, true);
        }

        // Echo Spawn Player [12] to other connected clients
        foreach ($server->getPlayers() as $other) {
            $otherSock = method_exists($other, 'getSocket') ? $other->getSocket() : null;
            if ($otherSock !== null && $otherSock !== $clientSocket && is_resource($otherSock)) {
                Packet::writePacket($otherSock, self::ID, $data, $server, false);
            }
        }
    }
}
