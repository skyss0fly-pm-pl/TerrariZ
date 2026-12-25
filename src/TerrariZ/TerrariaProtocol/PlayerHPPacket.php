<?php

namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Player\Player;
use TerrariZ\Server;
use TerrariZ\Utils\Logger;

final class PlayerHPPacket implements PacketInterface
{
    public const ID = 16;

    public static function getId(): int
    {
        return self::ID;
    }

    public function handle(array $data, $clientSocket, Server $server): void
    {
        $raw = (string) ($data['data'] ?? '');
        if (strlen($raw) < 5) {
            return;
        }

        $pkt = new Packet($raw);
        $playerId = $pkt->readByte();
        $hp       = $pkt->readInt16();
        $maxHp    = $pkt->readInt16();

        $player = $server->getPlayerBySocket($clientSocket);
        if (!$player) {
            Logger::log('debug', "PlayerHP from unknown socket (pid={$playerId})");
            return;
        }

        $player->setCurrentHP($hp);
        $player->setMaxHP($maxHp);

        foreach ($server->getPlayers() as $other) {
            if ($other !== $player) {
                self::send($other, $player, $server);
            }
        }
    }

    public static function sendToSocket(
        $clientSocket,
        Server $server,
        int $playerId,
        int $hp,
        int $maxHp,
        bool $flushNow = true
    ): void {
        $payload =
            chr($playerId & 0xFF) .
            Packet::writeInt16($hp) .
            Packet::writeInt16($maxHp);

        Packet::writePacket($clientSocket, self::ID, $payload, $server, $flushNow);
    }

    public static function send(Player $target, Player $source, Server $server): void
    {
        $sock = $server->getClientStream($target);
        if (!is_resource($sock)) {
            return;
        }
        self::sendToSocket(
            $sock,
            $server,
            (int) ($source->getId() ?? 0),
            (int) $source->getCurrentHP(),
            (int) $source->getMaxHP(),
            true
        );
    }
}
