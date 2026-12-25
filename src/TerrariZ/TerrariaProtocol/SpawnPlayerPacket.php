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
            $player->setPosition((float) $spawnX, (float) $spawnY);
        }

        if ($respawnTimeRemaining <= 0) {
            $server->markSpawnSent($clientSocket);
        }

        // Echo Spawn Player [12] to other connected clients if needed
        foreach ($server->getPlayers() as $other) {
            $otherSock = $other->getSocket();
            if ($otherSock !== $clientSocket && is_resource($otherSock)) {
                Packet::writePacket($otherSock, self::ID, $data, $server, false);
            }
        }

        unset($playerId, $spawnContext);
    }
}
