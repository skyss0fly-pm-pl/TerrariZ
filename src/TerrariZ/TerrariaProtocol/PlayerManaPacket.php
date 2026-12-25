<?php

namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Player\Player;
use TerrariZ\Server;
use TerrariZ\Utils\Logger;

final class PlayerManaPacket implements PacketInterface
{
    public const ID = 42;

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

        try {
            $playerId    = $pkt->readByte();
            $currentMana = $pkt->readInt16();
            $maxMana     = $pkt->readInt16();

            $player = $server->getPlayerBySocket($clientSocket);
            if (!$player) {
                Logger::log('debug', "Mana packet from unknown socket (pid={$playerId})");
                return;
            }

            $player->setCurrentMana($currentMana);
            $player->setMaxMana($maxMana);

            if ($server->isDebugEnabled) {
                Logger::log(
                    'debug',
                    "Player {$player->getId()} ({$player->getUsername()}) mana updated: {$currentMana} / {$maxMana}"
                );
            }

            foreach ($server->getPlayers() as $other) {
                if ($other !== $player) {
                    self::send($other, $player, $server);
                }
            }
        } catch (\Throwable $e) {
            Logger::log('error', 'Failed to parse PlayerManaPacket: ' . $e->getMessage());
        }
    }

    public static function sendToSocket(
        $clientSocket,
        Server $server,
        int $playerId,
        int $currentMana,
        int $maxMana,
        bool $flushNow = true
    ): void {
        $payload =
            chr($playerId & 0xFF) .
            Packet::writeInt16($currentMana) .
            Packet::writeInt16($maxMana);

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
            (int) $source->getCurrentMana(),
            (int) $source->getMaxMana(),
            true
        );
    }
}
