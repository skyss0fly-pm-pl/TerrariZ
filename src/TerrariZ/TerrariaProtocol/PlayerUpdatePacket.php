<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;

final class PlayerUpdatePacket implements PacketInterface
{
    public const ID = 13;

    public static function getId(): int
    {
        return self::ID;
    }

    public function handle(array $frame, $clientSocket, Server $server): void
    {
        $payload = (string) ($frame['data'] ?? '');
        $len = strlen($payload);
        if ($len < 14) {
            return;
        }

        $offset = 0;
        $playerId     = ord($payload[$offset++]);
        $control      = ord($payload[$offset++]);
        $pulley       = ord($payload[$offset++]);
        $misc         = ord($payload[$offset++]);
        $sleepingInfo = ord($payload[$offset++]);
        $selectedItem = ord($payload[$offset++]);

        [$posX, $posY] = array_values(unpack('g2', substr($payload, $offset, 8)));
        $offset += 8;

        $updateVelocity = ($pulley & 4) !== 0;
        $velX = 0.0;
        $velY = 0.0;
        if ($updateVelocity) {
            if ($offset + 8 > $len) {
                return;
            }
            [$velX, $velY] = array_values(unpack('g2', substr($payload, $offset, 8)));
            $offset += 8;
        }

        $usedPotionOfReturn = ($misc & 64) !== 0;
        if ($usedPotionOfReturn) {
            if ($offset + 16 > $len) {
                return;
            }
            $offset += 16; // Original X/Y + Home X/Y
        }

        // Preserve exact wire payload for rebroadcasting, normalized to the server's slot if bound.
        $player = $server->getPlayerBySocket($clientSocket);
        $broadcastPayload = $payload;
        if ($player !== null) {
            $slotId = (int) ($player->getId() ?? $playerId);
            $broadcastPayload = chr($slotId & 0xFF) . substr($payload, 1);

            if (method_exists($player, 'setPosition')) {
                $player->setPosition((float) $posX, (float) $posY);
            }
            if (method_exists($player, 'setVelocity')) {
                $player->setVelocity((float) $velX, (float) $velY);
            }
            if (method_exists($player, 'setSelectedItem')) {
                $player->setSelectedItem($selectedItem);
            }
        }

        // Keep extra trailing bytes only if valid; otherwise rebroadcast parsed span.
        $wireSlice = substr($payload, 0, $offset);
        if ($broadcastPayload === $payload) {
            $broadcastPayload = $wireSlice;
        } else {
            $broadcastPayload = chr(ord($broadcastPayload[0])) . substr($wireSlice, 1);
        }

        foreach ($server->getPlayers() as $other) {
            $otherSock = method_exists($other, 'getSocket') ? $other->getSocket() : null;
            if ($otherSock !== null && $otherSock !== $clientSocket && is_resource($otherSock)) {
                Packet::writePacket($otherSock, self::ID, $broadcastPayload, $server, false);
            }
        }
    }
}
