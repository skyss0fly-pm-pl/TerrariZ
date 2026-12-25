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
            $cols = (int) ceil($width / $secW);
            $rows = (int) ceil($height / $secH);

            StatusPacket::send($clientSocket, $cols * $rows, 'Receiving world data', $server, true);

            $prioX = max(0, min((int) floor(($width - 1) / $secW) * $secW, (int) floor(max(0, $spawnX) / $secW) * $secW));
            $prioY = max(0, min((int) floor(($height - 1) / $secH) * $secH, (int) floor(max(0, $spawnY) / $secH) * $secH));

            // Priority 1: spawn section flushed immediately
            SendSectionPacket::send(
                $clientSocket,
                $world,
                $prioX,
                $prioY,
                min($secW, $width - $prioX),
                min($secH, $height - $prioY),
                $server,
                true,
                true
            );

            // Priority 2: remaining non-overlapping sections
            $frames = [];
            for ($sx = 0; $sx < $width; $sx += $secW) {
                for ($sy = 0; $sy < $height; $sy += $secH) {
                    if ($sx === $prioX && $sy === $prioY) {
                        continue;
                    }
                    $frame = SendSectionPacket::encodeFrame(
                        $world,
                        $sx,
                        $sy,
                        min($secW, $width - $sx),
                        min($secH, $height - $sy),
                        true
                    );
                    if ($frame !== null) {
                        $frames[] = $frame;
                    }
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
