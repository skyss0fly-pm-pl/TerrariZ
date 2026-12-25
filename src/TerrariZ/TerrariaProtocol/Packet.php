<?php
namespace TerrariZ\TerrariaProtocol;

use TerrariZ\Server;
use TerrariZ\Utils\Logger;

class Packet
{
    private string $data;
    private int $pos = 0;

    public function __construct(string $data)
    {
        $this->data = $data;
    }

    public function getPos(): int { return $this->pos; }

    public static function encode(int $packetId, string $payload): string
    {
        $length = strlen($payload) + 3;
        if ($length > 65535) {
            throw new \OverflowException("Packet {$packetId} exceeds uint16 length limit: {$length} bytes");
        }
        return pack('v', $length) . chr($packetId) . $payload;
    }

    /**
     * Extracts all complete framed packets from a mutable TCP read buffer.
     * @return array<int, array{id:int, data:string}>
     */
    public static function extractFrames(string &$buffer): array
    {
        $frames = [];
        $offset = 0;
        $bufLen = strlen($buffer);

        while ($bufLen - $offset >= 3) {
            $length = unpack('v', substr($buffer, $offset, 2))[1];
            if ($length < 3) {
                $offset = $bufLen;
                break;
            }
            if ($bufLen - $offset < $length) {
                break;
            }

            $id = ord($buffer[$offset + 2]);
            $data = $length > 3 ? substr($buffer, $offset + 3, $length - 3) : '';
            $frames[] = ['id' => $id, 'data' => $data];
            $offset += $length;
        }

        if ($offset > 0) {
            $buffer = $offset >= $bufLen ? '' : substr($buffer, $offset);
        }

        return $frames;
    }

    public static function writePacket(
        $client,
        int $packetId,
        string $payload,
        Server $server,
        bool $flushNow = false
    ): void {
        $frame = self::encode($packetId, $payload);
        $server->enqueueClientWrite($client, $frame, $flushNow);

        if ($server->isDebugEnabled && $packetId !== 10) {
            Logger::log('debug', "Queued packet ID: {$packetId} len=" . strlen($frame));
        }
    }

    public static function writeBool(bool $v): string { return $v ? "\x01" : "\x00"; }
    public static function writeString(string $str): string { return chr(strlen($str)) . $str; }

    public static function writeInt16(int $v): string
    {
        $v = max(-32768, min(32767, $v));
        return pack('s', $v);
    }

    public static function writeInt32(int $v): string
    {
        $v = max(-2147483648, min(2147483647, $v));
        return pack('l', $v);
    }

    public static function writeNetworkText(string $text, int $mode = 0, array $substitutions = []): string
    {
        $out = chr($mode) . self::writeString($text);
        if ($mode !== 0) {
            $out .= chr(count($substitutions));
            foreach ($substitutions as $nt) {
                $out .= $nt;
            }
        }
        return $out;
    }

    public function readByte(): int
    {
        if ($this->pos >= strlen($this->data)) {
            throw new \RuntimeException("Packet too short at {$this->pos}");
        }
        return ord($this->data[$this->pos++]);
    }

    public function readInt16(): int
    {
        if ($this->pos + 2 > strlen($this->data)) {
            throw new \RuntimeException("Packet too short for 16-bit at {$this->pos}");
        }
        $val = unpack('s', substr($this->data, $this->pos, 2))[1];
        $this->pos += 2;
        return $val;
    }

    public function readUInt16(): int
    {
        if ($this->pos + 2 > strlen($this->data)) {
            throw new \RuntimeException("Packet too short for uint16 at {$this->pos}");
        }
        $val = unpack('v', substr($this->data, $this->pos, 2))[1];
        $this->pos += 2;
        return $val;
    }

    public function newreadInt16(): int { return $this->readInt16(); }

    public function readInt32(): int
    {
        if ($this->pos + 4 > strlen($this->data)) {
            throw new \RuntimeException("Packet too short for 32-bit at {$this->pos}");
        }
        $val = unpack('l', substr($this->data, $this->pos, 4))[1];
        $this->pos += 4;
        return $val;
    }

    public function readString(): string
    {
        $length = $this->readByte();
        if ($this->pos + $length > strlen($this->data)) {
            throw new \RuntimeException("Incomplete string at {$this->pos}");
        }
        $str = substr($this->data, $this->pos, $length);
        $this->pos += $length;
        return $str;
    }
}
