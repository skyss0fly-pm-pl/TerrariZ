<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;
use TerrariZ\World\World;

class WorldInfoPacket implements PacketInterface
{
    public const PACKET_ID = 7;

    public static function send($client, World $world, Server $server, bool $flushNow = true): void
    {
        $payload = '';

        // World time (int32 LE)
        $payload .= pack('l', (int) ($world->time ?? 0));

        // Flags (day, blood moon, eclipse)
        $flags = 0;
        if (!empty($world->isDay))     $flags |= 1;
        if (!empty($world->bloodMoon)) $flags |= 2;
        if (!empty($world->eclipse))   $flags |= 4;
        $payload .= pack('C', $flags);

        // Moon phase
        $payload .= pack('C', (int) ($world->moonPhase ?? 0));

        // Dimensions (int16 LE)
        $payload .= pack('s', (int) $world->width);
        $payload .= pack('s', (int) $world->height);

        // Spawn coordinates (int32 LE)
        $payload .= pack('l', (int) $world->spawnX);
        $payload .= pack('l', (int) $world->spawnY);

        // Surface & cavern layers (IEEE-754 float LE)
        $payload .= pack('g', (float) $world->worldSurface);
        $payload .= pack('g', (float) $world->rockLayer);

        // World ID + name
        $name = (string) ($world->name ?? 'TerrariZ World');
        if (strlen($name) > 255) {
            $name = substr($name, 0, 255);
        }
        $payload .= pack('l', (int) ($world->worldId ?? 0));
        $payload .= chr(strlen($name)) . $name;

        // UUID (strictly 16 bytes)
        $uuid = (string) ($world->uuid ?? '');
        if (strlen($uuid) < 16) {
            $uuid = str_pad($uuid, 16, "\0");
        } elseif (strlen($uuid) > 16) {
            $uuid = substr($uuid, 0, 16);
        }
        $payload .= $uuid;

        // Generator version (uint64 LE)
        $genVersion = max(0, (int) ($world->generatorVersion ?? 0));
        $payload .= pack('P', $genVersion);

        // Core background styles
        $payload .= pack('C', (int) ($world->moonType ?? 0));
        $payload .= pack('C', (int) ($world->treeBG ?? 0));
        $payload .= pack('C', (int) ($world->corruptBG ?? 0));
        $payload .= pack('C', (int) ($world->jungleBG ?? 0));
        $payload .= pack('C', (int) ($world->snowBG ?? 0));

        // Extra biome/style slots
        $payload .= str_repeat("\x00", 16);

        Packet::writePacket($client, self::PACKET_ID, $payload, $server, $flushNow);
    }

    public function handle(array $data, $clientSocket, Server $server): void
    {
        $world = $server->getWorld();
        self::send($clientSocket, $world, $server, true);
    }
}
