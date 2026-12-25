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

        // Time (Int32)
        $payload .= Packet::writeInt32((int) ($world->time ?? 0));

        // Day and Moon Info (Byte: 1=Day, 2=Blood Moon, 4=Eclipse)
        $dayMoonFlags = 0;
        if (!empty($world->isDay))     $dayMoonFlags |= 1;
        if (!empty($world->bloodMoon)) $dayMoonFlags |= 2;
        if (!empty($world->eclipse))   $dayMoonFlags |= 4;
        $payload .= chr($dayMoonFlags & 0xFF);

        // Moon Phase (Byte)
        $payload .= chr(((int) ($world->moonPhase ?? 0)) & 0xFF);

        // Max Tiles X/Y, Spawn X/Y, WorldSurface, RockLayer (Int16 each per table)
        $payload .= Packet::writeInt16((int) $world->width);
        $payload .= Packet::writeInt16((int) $world->height);
        $payload .= Packet::writeInt16((int) $world->spawnX);
        $payload .= Packet::writeInt16((int) $world->spawnY);
        $payload .= Packet::writeInt16((int) round((float) $world->worldSurface));
        $payload .= Packet::writeInt16((int) round((float) $world->rockLayer));

        // World ID (Int32) + World Name (String)
        $name = (string) ($world->name ?? 'TerrariZ World');
        if (strlen($name) > 255) {
            $name = substr($name, 0, 255);
        }
        $payload .= Packet::writeInt32((int) ($world->worldId ?? 0));
        $payload .= Packet::writeString($name);

        // Game Mode (Byte)
        $payload .= chr(((int) ($world->gameMode ?? 0)) & 0xFF);

        // World Unique ID (16 bytes)
        $uuid = (string) ($world->uuid ?? '');
        if (strlen($uuid) < 16) {
            $uuid = str_pad($uuid, 16, "\0");
        } elseif (strlen($uuid) > 16) {
            $uuid = substr($uuid, 0, 16);
        }
        $payload .= $uuid;

        // World Generator Version (UInt64 LE)
        $genVersion = max(0, (int) ($world->generatorVersion ?? 1));
        $payload .= pack('P', $genVersion);

        // Moon Type + Backgrounds (14 Bytes total: Moon, Tree, Corrupt, Jungle, Snow, Hallow, Crimson, Desert, Ocean, 5x ??)
        $payload .= chr(((int) ($world->moonType ?? 0)) & 0xFF);
        $payload .= chr(((int) ($world->treeBG ?? 0)) & 0xFF);
        $payload .= chr(((int) ($world->corruptBG ?? 0)) & 0xFF);
        $payload .= chr(((int) ($world->jungleBG ?? 0)) & 0xFF);
        $payload .= chr(((int) ($world->snowBG ?? 0)) & 0xFF);
        $payload .= str_repeat("\x00", 9);

        // Ice, Jungle, Hell Back Styles (3 Bytes)
        $payload .= str_repeat("\x00", 3);

        // Wind Speed Set (Single / float32 LE) + Cloud Number (Byte)
        $payload .= pack('g', 0.0);
        $payload .= chr(0);

        // Tree 1..3 (3 x Int32) + Tree Style 1..4 (4 x Byte)
        $payload .= Packet::writeInt32(0) . Packet::writeInt32(0) . Packet::writeInt32(0);
        $payload .= str_repeat("\x00", 4);

        // Cave Back 1..3 (3 x Int32) + Cave Back Style 1..4 (4 x Byte)
        $payload .= Packet::writeInt32(0) . Packet::writeInt32(0) . Packet::writeInt32(0);
        $payload .= str_repeat("\x00", 4);

        // Forest 1..4, Corruption, Jungle, Snow, Hallow, Crimson, Desert, Ocean, Mushroom, Underworld Tree Top Styles (13 Bytes)
        $payload .= str_repeat("\x00", 13);

        // Rain (Single)
        $payload .= pack('g', 0.0);

        // Event Info 1..7 (7 Bytes)
        $payload .= str_repeat("\x00", 7);

        // Ore Tiers (7 x Int16)
        $payload .= Packet::writeInt16(7);   // Copper
        $payload .= Packet::writeInt16(6);   // Iron
        $payload .= Packet::writeInt16(9);   // Silver
        $payload .= Packet::writeInt16(8);   // Gold
        $payload .= Packet::writeInt16(107); // Cobalt
        $payload .= Packet::writeInt16(108); // Mythril
        $payload .= Packet::writeInt16(111); // Adamantite

        // Invasion Type (SByte)
        $payload .= pack('c', 0);

        // Lobby ID (UInt64 LE)
        $payload .= pack('P', 0);

        // Sandstorm Severity (Single)
        $payload .= pack('g', 0.0);

        Packet::writePacket($client, self::PACKET_ID, $payload, $server, $flushNow);
    }

    public function handle(array $data, $clientSocket, Server $server): void
    {
        self::send($clientSocket, $server->getWorld(), $server, true);
    }
}
