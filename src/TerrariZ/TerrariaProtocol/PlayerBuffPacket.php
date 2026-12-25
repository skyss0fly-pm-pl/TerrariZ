<?php

namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Player\Player;
use TerrariZ\Server;
use TerrariZ\Utils\Logger;

final class PlayerBuffPacket implements PacketInterface
{
    public const ID = 50;
    public const MAX_BUFFS = 22;

    public static function getId(): int
    {
        return self::ID;
    }

    public function handle(array $packet, $clientSocket, Server $server): void
    {
        $raw = (string) ($packet['data'] ?? '');
        $expectedLen = 1 + (self::MAX_BUFFS * 2);

        if (strlen($raw) < $expectedLen) {
            Logger::log('debug', 'PlayerBuff short payload len=' . strlen($raw));
            return;
        }

        $pkt = new Packet($raw);

        try {
            $playerId = $pkt->readByte();
            $buffs = [];

            for ($i = 0; $i < self::MAX_BUFFS; $i++) {
                $buffs[$i] = $pkt->readUInt16();
            }

            $player = $server->getPlayerBySocket($clientSocket);
            if (!$player) {
                Logger::log('debug', "PlayerBuff from unknown socket (pid={$playerId})");
                return;
            }

            if (method_exists($player, 'setBuffs')) {
                $player->setBuffs($buffs);
            }

            if ($server->isDebugEnabled) {
                $name = method_exists($player, 'getUsername') ? $player->getUsername() : 'unknown';
                Logger::log('debug', "Player {$player->getId()} ({$name}) buffs updated");
            }

            foreach ($server->getPlayers() as $other) {
                if ($other === $player) {
                    continue;
                }
                $otherSock = method_exists($other, 'getSocket') ? $other->getSocket() : $server->getClientStream($other);
                if (is_resource($otherSock)) {
                    self::sendToSocket($otherSock, $server, (int) ($player->getId() ?? $playerId), $buffs, false);
                }
            }
        } catch (\Throwable $e) {
            Logger::log('error', 'Failed to parse PlayerBuffPacket: ' . $e->getMessage());
        }
    }

    public static function sendToSocket(
        $clientSocket,
        Server $server,
        int $playerId,
        array $buffs = [],
        bool $flushNow = true
    ): void {
        $payload = chr($playerId & 0xFF);

        for ($i = 0; $i < self::MAX_BUFFS; $i++) {
            $buffId = max(0, min(65535, (int) ($buffs[$i] ?? 0)));
            $payload .= Packet::writeUInt16($buffId);
        }

        Packet::writePacket($clientSocket, self::ID, $payload, $server, $flushNow);
    }

    public static function send(Player $target, Player $source, Server $server): void
    {
        $buffs = method_exists($source, 'getBuffs') ? $source->getBuffs() : [];
        $targetSock = $server->getClientStream($target);

        if (is_resource($targetSock)) {
            self::sendToSocket($targetSock, $server, (int) ($source->getId() ?? 0), $buffs, true);
        }
    }
}
