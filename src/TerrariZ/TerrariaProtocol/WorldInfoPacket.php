<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;
use TerrariZ\World\World;

class WorldInfoPacket implements PacketInterface
{
    public const PACKET_ID = 7;

    /**
     * Server -> Client send (MessageID.WorldData / Packet 7).
     * Note: Exact 1.4.6.2 tail fields can vary slightly by build, so keep
     * core header/dimension/spawn/layer fields strictly typed and safe.
     */
    public static function send($client, World $world, Server $server, bool $flushNow = true): void
    {
        $payload = '';

        // World time (int32 LE)
        $payload .= pack('V', (int) ($world->time ?? 0));

        // Flags (day, blood moon, eclipse)
        $flags = 0;
        if (!empty($world->isDay))     $flags |= 1;
        if (!empty($world->bloodMoon)) $flags |= 2;
        if (!empty($world->eclipse))   $flags |= 4;
        $payload .= pack('C', $flags);

        // Moon phase
        $payload .= pack('C', (int) ($world->moonPhase ?? 0));

        // Dimensions (uint16 LE)
        $payload .= pack('v', (int) $world->width);
        $payload .= pack('v', (int) $world->height);

        // Spawn coordinates (int16/uint16 LE)
        $payload .= pack('v', (int) $world->spawnX);
        $payload .= pack('v', (int) $world->spawnY);

        // Surface & cavern layers
        $payload .= pack('v', (int) $world->worldSurface);
        $payload .= pack('v', (int) $world->rockLayer);

        // World ID + name
        $name = (string) ($world->name ?? 'TerrariZ World');
        if (strlen($name) > 255) {
            $name = substr($name, 0, 255);
        }
        $payload .= pack('V', (int) ($world->worldId ?? 0));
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
        $genVersion = (int) ($world->generatorVersion ?? 0);
        $payload .= pack('P', max(0, $genVersion));

        // Core background styles
        $payload .= pack('C', (int) ($world->moonType ?? 0));
        $payload .= pack('C', (int) ($world->treeBG ?? 0));
        $payload .= pack('C', (int) ($world->corruptBG ?? 0));
        $payload .= pack('C', (int) ($world->jungleBG ?? 0));
        $payload .= pack('C', (int) ($world->snowBG ?? 0));

        // Extra 1.4.x-style biome/style slots (zeroed defaults if not yet on World)
        $payload .= str_repeat("\x00", 16);

        Packet::writePacket($client, self::PACKET_ID, $payload, $server, $flushNow);
    }

    /**
     * Client -> Server handler for Packet 6 (RequestWorldData) mapped here.
     */
    public function handle(array $data, $clientSocket, Server $server): void
    {
        $world = $server->getWorld();
        self::send($clientSocket, $world, $server, true);
    }
}
