<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;
use TerrariZ\World\World;

final class WorldInfoPacket implements PacketInterface
{
    public const ID = 7;

    public static function getId(): int
    {
        return self::ID;
    }

    public function handle(array $frame, $clientSocket, Server $server): void
    {
        // Packet 7 is normally server -> client; respond with current world info if ever received.
        self::send($clientSocket, $server->getWorld(), $server, true);
    }

    public static function send($clientSocket, World $world, Server $server, bool $flushNow = false): void
    {
        $buf = '';

        // Time (Int32), Day/Moon Info (Byte), Moon Phase (Byte)
        $time = (int) ($world->time ?? 13500);
        $dayAndMoon = (int) ($world->dayAndMoonInfo ?? 1); // 1 = Day Time
        $moonPhase = (int) ($world->moonPhase ?? 0);

        $buf .= Packet::writeInt32($time);
        $buf .= chr($dayAndMoon & 0xFF);
        $buf .= chr($moonPhase & 0xFF);

        // Dimensions & spawn/layers (Int16 each)
        $buf .= Packet::writeInt16((int) $world->width);
        $buf .= Packet::writeInt16((int) $world->height);
        $buf .= Packet::writeInt16((int) ($world->spawnX ?? intdiv((int) $world->width, 2)));
        $buf .= Packet::writeInt16((int) ($world->spawnY ?? 150));
        $buf .= Packet::writeInt16((int) round((float) ($world->worldSurface ?? 200)));
        $buf .= Packet::writeInt16((int) round((float) ($world->rockLayer ?? 400)));

        // World ID (Int32), World Name (Terraria 7-bit length-prefixed string), Game Mode (Byte)
        $buf .= Packet::writeInt32((int) ($world->worldId ?? 123456));
        $buf .= Packet::writeString((string) ($world->name ?? 'TerrariZ World'));
        $buf .= chr(((int) ($world->gameMode ?? 0)) & 0xFF);

        // World Unique ID (16 bytes) + Generator Version (UInt64)
        $uuid = (string) ($world->uuid ?? '');
        if (strlen($uuid) !== 16) {
            $uuid = str_pad(substr($uuid, 0, 16), 16, "\0");
        }
        $buf .= $uuid;
        $buf .= pack('P', (int) ($world->generatorVersion ?? 0));

        // Backgrounds (13 Bytes) + Ice/Jungle/Hell back styles (3 Bytes)
        $buf .= str_repeat("\0", 13);
        $buf .= str_repeat("\0", 3);

        // Wind Speed (Single), Cloud Number (Byte)
        $buf .= pack('g', (float) ($world->windSpeed ?? 0.0));
        $buf .= chr(((int) ($world->cloudNumber ?? 0)) & 0xFF);

        // Trees (3x Int32) + Tree Styles (4x Byte)
        $buf .= str_repeat("\0", 12);
        $buf .= str_repeat("\0", 4);

        // Cave Backs (3x Int32) + Cave Back Styles (4x Byte)
        $buf .= str_repeat("\0", 12);
        $buf .= str_repeat("\0", 4);

        // Forest/Biome Tree Top Styles — 1 BYTE each on the wire (NOT 4 bytes!)
        $buf .= str_repeat("\0", 13);

        // Rain (Single) + Event Info 1..7 (7 Bytes)
        $buf .= pack('g', (float) ($world->rain ?? 0.0));
        $buf .= str_repeat("\0", 7);

        // Ore Tiers (7x Int16)
        $ores = [7, 6, 9, 8, 107, 108, 111];
        foreach ($ores as $oreId) {
            $buf .= Packet::writeInt16($oreId);
        }

        // Invasion Type (SByte), Lobby ID (UInt64), Sandstorm Severity (Single)
        $buf .= pack('c', (int) ($world->invasionType ?? 0));
        $buf .= pack('P', 0);
        $buf .= pack('g', (float) ($world->sandstormSeverity ?? 0.0));

        Packet::writePacket($clientSocket, self::ID, $buf, $server, $flushNow);
    }
}
