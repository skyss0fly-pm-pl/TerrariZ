<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;
use TerrariZ\Utils\Logger;

class EssentialTilesPacket implements PacketInterface
{
    public const PACKET_ID = 8;

    public function handle(array $data, $clientSocket, Server $server): void
    {
        $pkt = new Packet($data['data']);
        $player = $server->getPlayerBySocket($clientSocket);
        if (!$player || $player->hasReceivedWorld()) {
            return;
        }

        try {
            $spawnX = $pkt->readInt32();
            $spawnY = $pkt->readInt32();
            $player->setReceivedWorld(true);

            $world = $server->getWorld();
            $width = $world->getWidth();
            $height = $world->getHeight();

            $sectionsX = intdiv($width, 200);
            $sectionsY = intdiv($height, 150);
            StatusPacket::send($clientSocket, $sectionsX * $sectionsY, 'Receiving world data', $server);

            // Priority 1: spawn area flushed right away
            SendSectionPacket::send(
                $clientSocket,
                $world,
                max(0, $spawnX - 200),
                max(0, $spawnY - 150),
                400,
                300,
                $server,
                true,
                true
            );

            // Priority 2: queue remaining sections to stream across ticks
            $frames = [];
            for ($sx = 0; $sx < $width; $sx += 200) {
                for ($sy = 0; $sy < $height; $sy += 150) {
                    $frames[] = SendSectionPacket::encodeFrame($world, $sx, $sy, 200, 150, true);
                }
            }
            $server->queueSectionFrames($clientSocket, $frames);

            if (!$server->isSpawnSent($clientSocket)) {
                $server->markSpawnSent($clientSocket);
                CompleteConnectionAndSpawnPacket::send($clientSocket, $player, $server);
            }
        } catch (\Throwable $e) {
            Logger::log('error', 'Failed parsing Packet 8: ' . $e->getMessage());
        }
    }
}
