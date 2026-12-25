<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;
use TerrariZ\Utils\Logger;

class LoadNetModulePacket implements PacketInterface
{
    public const PACKET_ID = 82;
    public const ID = 82;

    public static function getId(): int
    {
        return self::ID;
    }

    public function handle(array $data, $clientSocket, Server $server): void
    {
        $raw = (string) ($data['data'] ?? '');
        if (strlen($raw) < 2) {
            return;
        }

        $pkt = new Packet($raw);

        try {
            $moduleId  = $pkt->readUInt16();
            $remaining = substr($raw, $pkt->getPos());
        } catch (\Throwable $e) {
            Logger::log('debug', 'LoadNetModule parse error: ' . $e->getMessage());
            return;
        }

        if ($server->isDebugEnabled) {
            Logger::log(
                'debug',
                "NetModule {$moduleId} len=" . strlen($remaining)
            );
        }

        // Module 6 = Text/Chat module. Keeping this a no-op avoids framing errors,
        // though the "Receiving tile data complete" hang is still more likely upstream
        // in your 49/12/14/16/42/50 slot sync or missing post-spawn state.
    }
}
