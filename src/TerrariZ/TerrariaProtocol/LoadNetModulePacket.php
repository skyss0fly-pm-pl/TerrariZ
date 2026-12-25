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
            $extra = '';
            if ($moduleId === 6 && strlen($remaining) >= 2) {
                $powerId = unpack('v', substr($remaining, 0, 2))[1];
                $extra = " powerId={$powerId}";
            }
            Logger::log('debug', "NetModule {$moduleId} len=" . strlen($remaining) . $extra);
        }
    }
}
