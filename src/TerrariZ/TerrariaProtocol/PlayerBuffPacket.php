<?php

namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Player\Player;
use TerrariZ\Server;
use TerrariZ\Utils\Logger;

final class PlayerBuffPacket implements PacketInterface
{
    public const ID = 50;
    public const PACKET_ID = 50;
    public const BUFF_SLOTS = 22; // 1 + (22 * 2) = 45 bytes payload

    public static function getId(): int
    {
        return self::ID;
    }

    public function handle(array $packet, $clientSocket, Server $server): void
    {
        $raw = (string) ($packet['data'] ?? '');
        $expectedLen = 1 + (self::BUFF_SLOTS * 2);

        if (strlen($raw) < 1) {
            Logger::log('debug', 'PlayerBuff empty payload');
            return;
        }

        if (strlen($raw) < $expectedLen) {
            Logger::log(
                'debug',
                'PlayerBuff short payload len=' . strlen($raw) . ' expected=' . $expectedLen
            );
            return;
        }

        $pkt = new Packet($raw);

        try {
            $playerId = $pkt->readByte() & 0xFF;
            $buffs = [];

            for ($i = 0; $i < self::BUFF_SLOTS; $i++) {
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
                $pid = method_exists($player, 'getId') ? ($player->getId() ?? $playerId) : $playerId;
                Logger::log('debug', "Player {$pid} ({$name}) buffs updated (" . self::BUFF_SLOTS . " slots)");
            }

            $sourceId = method_exists($player, 'getId') ? ($player->getId() ?? $playerId) : $playerId;

            foreach ($server->getPlayers() as $other) {
                if ($other === $player) {
                    continue;
                }
                $otherSock = method_exists($other, 'getSocket')
                    ? $other->getSocket()
                    : $server->getClientStream($other);

                if (is_resource($otherSock)) {
                    self::sendToSocket($otherSock, $server, (int) $sourceId, $buffs, false);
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

        for ($i = 0; $i < self::BUFF_SLOTS; $i++) {
            $buffId = max(0, min(65535, (int) ($buffs[$i] ?? 0)));
            $payload .= pack('v', $buffId);
        }

        Packet::writePacket($clientSocket, self::ID, $payload, $server, $flushNow);
    }

    public static function send(Player $target, Player $source, Server $server): void
    {
        $buffs = method_exists($source, 'getBuffs') ? $source->getBuffs() : [];
        $targetSock = $server->getClientStream($target);

        if (is_resource($targetSock)) {
            $sourceId = method_exists($source, 'getId') ? ($source->getId() ?? 0) : 0;
            self::sendToSocket($targetSock, $server, (int) $sourceId, $buffs, true);
        }
    }
}
