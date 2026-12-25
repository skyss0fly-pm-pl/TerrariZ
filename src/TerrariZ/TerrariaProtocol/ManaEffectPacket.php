<?php

namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Player\Player;
use TerrariZ\Server;
use TerrariZ\Utils\Logger;

final class ManaEffectPacket implements PacketInterface
{
    public const ID = 43;

    public static function getId(): int
    {
        return self::ID;
    }

    public function handle(array $data, $clientSocket, Server $server): void
    {
        $raw = (string) ($data['data'] ?? '');
        if (strlen($raw) < 3) {
            return;
        }

        $pkt = new Packet($raw);

        try {
            $playerId  = $pkt->readByte();
            $manaDelta = $pkt->readInt16();

            $player = $server->getPlayerBySocket($clientSocket);
            if (!$player) {
                Logger::log('debug', "ManaEffect from unknown socket (pid={$playerId})");
                return;
            }

            if ($server->isDebugEnabled) {
                Logger::log(
                    'debug',
                    "ManaEffect: Player {$player->getId()} ({$player->getUsername()}) delta={$manaDelta}"
                );
            }

            foreach ($server->getPlayers() as $other) {
                if ($other !== $player) {
                    self::send($other, $player, $manaDelta, $server);
                }
            }
        } catch (\Throwable $e) {
            Logger::log('error', 'Failed to parse ManaEffectPacket: ' . $e->getMessage());
        }
    }

    public static function send(Player $target, Player $source, int $manaDelta, Server $server): void
    {
        $sock = $server->getClientStream($target);
        if (!is_resource($sock)) {
            return;
        }

        $payload =
            chr(($source->getId() ?? 0) & 0xFF) .
            Packet::writeInt16($manaDelta);

        Packet::writePacket($sock, self::ID, $payload, $server);
    }
}
