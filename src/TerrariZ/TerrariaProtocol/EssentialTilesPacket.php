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

            $secW = 200;
            $secH = 150;
            $sectionsX = intdiv($width, $secW);
            $sectionsY = intdiv($height, $secH);

            StatusPacket::send($clientSocket, $sectionsX * $sectionsY, 'Receiving world data', $server, true);

            // Clamp priority section to a standard 200x150 grid cell around spawn
            $prioX = max(0, min($width - $secW, (int) (intdiv(max(0, $spawnX), $secW) * $secW)));
            $prioY = max(0, min($height - $secH, (int) (intdiv(max(0, $spawnY), $secH) * $secH)));

            // Priority 1: spawn section flushed immediately
            SendSectionPacket::send(
                $clientSocket,
                $world,
                $prioX,
                $prioY,
                $secW,
                $secH,
                $server,
                true,
                true
            );

            // Priority 2: queue remaining sections, skipping the already-sent spawn cell
            $frames = [];
            for ($sx = 0; $sx < $width; $sx += $secW) {
                for ($sy = 0; $sy < $height; $sy += $secH) {
                    if ($sx === $prioX && $sy === $prioY) {
                        continue;
                    }
                    $frames[] = SendSectionPacket::encodeFrame($world, $sx, $sy, $secW, $secH, true);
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
