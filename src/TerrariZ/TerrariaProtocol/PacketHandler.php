<?php

namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;
use TerrariZ\Utils\Logger;

class PacketHandler
{
    /**
     * Maps incoming client -> server packet IDs to handler classes.
     */
    private const PACKET_MAP = [
        1  => PlayerLoginRequestPacket::class,
        4  => PlayerCreationPacket::class,
        5  => PlayerInventorySlotPacket::class,
        6  => WorldInfoPacket::class,
        8  => EssentialTilesPacket::class,
        12 => PlayerSpawnPacket::class,
        16 => PlayerHPPacket::class,
        38 => PasswordVerificationPacket::class,
        42 => PlayerManaPacket::class,
        43 => ManaEffectPacket::class,
        50 => PlayerBuffPacket::class,
        68 => SyncUUIDPacket::class,
        82 => LoadNetModulePacket::class,
    ];

    public static function getHandlerClassFromID(int $id): ?string
    {
        return self::PACKET_MAP[$id] ?? null;
    }

    public static function dispatch(int $id, array $data, $clientSocket, Server $server): void
    {
        if ($server->isDebugEnabled) {
            Logger::log('debug', "Dispatching packet ID {$id} (" . strlen($data['data'] ?? '') . " bytes)");
        }

        $className = self::getHandlerClassFromID($id);
        if (!$className || !class_exists($className)) {
            Logger::log('error', "No handler found for packet ID {$id}.");
            return;
        }

        $handler = new $className();
        if (!$handler instanceof PacketInterface) {
            Logger::log('error', "Handler for packet ID {$id} does not implement PacketInterface.");
            return;
        }

        $handler->handle($data, $clientSocket, $server);
    }
}
