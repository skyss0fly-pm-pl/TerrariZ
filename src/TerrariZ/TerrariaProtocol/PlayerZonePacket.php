<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;

final class PlayerZonePacket implements PacketInterface
{
    public const ID = 36;

    public static function getId(): int
    {
        return self::ID;
    }

    public function handle(array $frame, $clientSocket, Server $server): void
    {
        $payload = (string) ($frame['data'] ?? '');
        if (strlen($payload) < 5) {
            return;
        }

        $playerId   = ord($payload[0]);
        $zoneFlags1 = ord($payload[1]);
        $zoneFlags2 = ord($payload[2]);
        $zoneFlags3 = ord($payload[3]);
        $zoneFlags4 = ord($payload[4]);

        $player = $server->getPlayerBySocket($clientSocket);
        $slotId = $player !== null ? (int) ($player->getId() ?? $playerId) : $playerId;

        if ($player !== null && method_exists($player, 'setZoneFlags')) {
            $player->setZoneFlags([$zoneFlags1, $zoneFlags2, $zoneFlags3, $zoneFlags4]);
        }

        $broadcastPayload = chr($slotId & 0xFF) . substr($payload, 1, 4);

        foreach ($server->getPlayers() as $other) {
            $otherSock = method_exists($other, 'getSocket') ? $other->getSocket() : null;
            if ($otherSock !== null && $otherSock !== $clientSocket && is_resource($otherSock)) {
                Packet::writePacket($otherSock, self::ID, $broadcastPayload, $server, false);
            }
        }
    }

    public static function sendToSocket($clientSocket, Server $server, int $slotId, array $flags, bool $flushNow = false): void
    {
        $f1 = (int) ($flags[0] ?? 0) & 0xFF;
        $f2 = (int) ($flags[1] ?? 0) & 0xFF;
        $f3 = (int) ($flags[2] ?? 0) & 0xFF;
        $f4 = (int) ($flags[3] ?? 0) & 0xFF;

        $payload = chr($slotId & 0xFF) . chr($f1) . chr($f2) . chr($f3) . chr($f4);
        Packet::writePacket($clientSocket, self::ID, $payload, $server, $flushNow);
    }
}
