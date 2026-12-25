<?php

namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;
use TerrariZ\Utils\Logger;

final class PlayerControlsPacket implements PacketInterface
{
    public const ID = 13;

    public static function getId(): int
    {
        return self::ID;
    }

    public function handle(array $packet, $clientSocket, Server $server): void
    {
        $raw = (string) ($packet['data'] ?? '');
        if (strlen($raw) < 14) {
            return;
        }

        $reader = new Packet($raw);
        $playerId     = $reader->readByte() & 0xFF;
        $control      = $reader->readByte();
        $pulley       = $reader->readByte();
        $misc         = $reader->readByte();
        $sleepingInfo = $reader->readByte();
        $selectedItem = $reader->readByte();
        $posX         = unpack('g', substr($raw, 6, 4))[1] ?? 0.0;
        $posY         = unpack('g', substr($raw, 10, 4))[1] ?? 0.0;

        $player = $server->getPlayerBySocket($clientSocket);
        if ($player !== null && method_exists($player, 'setPosition')) {
            $player->setPosition((float) $posX, (float) $posY);
        }

        // Relay raw payload so conditional Velocity / PotionOfReturn floats stay intact
        foreach ($server->getPlayers() as $other) {
            if ($other === $player) {
                continue;
            }
            $otherSock = method_exists($other, 'getSocket')
                ? $other->getSocket()
                : (method_exists($server, 'getClientStream') ? $server->getClientStream($other) : null);

            if (is_resource($otherSock) && $otherSock !== $clientSocket) {
                Packet::writePacket($otherSock, self::ID, $raw, $server, false);
            }
        }
    }

    public static function sendPositionToSocket(
        $clientSocket,
        Server $server,
        int $playerId,
        float $worldX,
        float $worldY,
        int $selectedItem = 0,
        bool $flushNow = false
    ): void {
        $payload =
            chr($playerId & 0xFF) .
            "\x00" . // Control
            "\x00" . // Pulley (no UpdateVelocity)
            "\x00" . // Misc (no PotionOfReturn)
            "\x00" . // SleepingInfo
            chr($selectedItem & 0xFF) .
            pack('g', $worldX) .
            pack('g', $worldY);

        Packet::writePacket($clientSocket, self::ID, $payload, $server, $flushNow);
    }
}
