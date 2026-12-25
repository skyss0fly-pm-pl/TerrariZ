<?php
namespace TerrariZ;

use TerrariZ\Player\Player;
use TerrariZ\TerrariaProtocol\Packet;
use TerrariZ\TerrariaProtocol\PacketHandler;
use TerrariZ\Utils\CrashHandler;
use TerrariZ\Utils\Logger;
use TerrariZ\World\Generator;
use TerrariZ\World\World;
use TerrariZ\World\WorldFile;

class Server
{
    private string $host;
    private int $port;
    private $serverSocket;
    private World $world;
    private bool $running = true;

    public bool $isPasswordEnabled = false;
    public bool $isDebugEnabled = false;
    public string $serverPassword = '';

    /** @var array<int, resource> socketId => client stream */
    private array $clients = [];

    /** @var array<int, Player> socketId => Player */
    private array $players = [];

    /** @var array<int, string> socketId => incoming TCP bytes */
    private array $readBuffers = [];

    /** @var array<int, string> socketId => outgoing TCP bytes */
    private array $writeBuffers = [];

    /** @var array<int, array<int, string>> socketId => encoded Packet 10 frames */
    private array $sectionQueues = [];

    /** @var array<int, bool> socketId => whether spawn/completion was sent */
    private array $spawnSent = [];

    public function __construct(string $host = '0.0.0.0', int $port = 7777)
    {
        $this->host = $host;
        $this->port = $port;

        $configPath = __DIR__ . '/Resources/Config.yml';
        if (file_exists($configPath)) {
            $config = $this->parseSimpleYaml($configPath);
            $this->isDebugEnabled = isset($config['DebugEnabled']) && strtolower($config['DebugEnabled']) === 'true';
            $this->isPasswordEnabled = isset($config['IsPasswordEnabled']) && strtolower($config['IsPasswordEnabled']) === 'true';
            $this->serverPassword = $config['Password'] ?? '';
        } else {
            Logger::log('warning', "Config.yml not found at $configPath");
        }
    }

    private function parseSimpleYaml(string $path): array
    {
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $config = [];

        foreach ($lines as $line) {
            if (strpos($line, ':') !== false) {
                [$key, $value] = explode(':', $line, 2);
                $config[trim($key)] = trim($value, " \t\n\r\"'");
            }
        }

        return $config;
    }

    public function start(): void
    {
        CrashHandler::register();

        $this->serverSocket = @stream_socket_server(
            "tcp://{$this->host}:{$this->port}",
            $errno,
            $errstr
        );

        if (!$this->serverSocket) {
            die("Failed to start server: $errstr ($errno)\n");
        }

        stream_set_blocking($this->serverSocket, false);
        Logger::log('info', "Terraria Server Online at {$this->host}:{$this->port}");

        if (file_exists('world.wld')) {
            $this->world = WorldFile::load('world.wld');
        } else {
            $this->world = new World(4200, 1200, 'TerrariZ World');
            Generator::generate($this->world);
            WorldFile::save($this->world, 'world.wld');
        }

        while ($this->running) {
            $read = [$this->serverSocket];
            foreach ($this->clients as $sock) {
                if (is_resource($sock)) {
                    $read[] = $sock;
                }
            }

            $write = [];
            foreach ($this->clients as $id => $sock) {
                if (is_resource($sock) && (($this->writeBuffers[$id] ?? '') !== '' || !empty($this->sectionQueues[$id]))) {
                    $write[] = $sock;
                }
            }

            $except = null;
            $ready = @stream_select($read, $write, $except, 0, 50000); // 50ms tick

            if ($ready === false) {
                continue;
            }

            // 1. Accept new connections
            if (in_array($this->serverSocket, $read, true)) {
                while ($conn = @stream_socket_accept($this->serverSocket, 0)) {
                    stream_set_blocking($conn, false);

                    if (function_exists('socket_import_stream') && defined('TCP_NODELAY')) {
                        $rawSock = @socket_import_stream($conn);
                        if ($rawSock !== false) {
                            @socket_set_option($rawSock, SOL_TCP, TCP_NODELAY, 1);
                        }
                    }

                    $id = (int) $conn;
                    $this->clients[$id] = $conn;
                    $this->readBuffers[$id] = '';
                    $this->writeBuffers[$id] = '';
                    $this->sectionQueues[$id] = [];
                    Logger::log('info', "New Client Joining (socket {$id})");
                }
            }

            // 2. Read & dispatch packets
            foreach ($read as $sock) {
                if ($sock === $this->serverSocket) {
                    continue;
                }
                $id = (int) $sock;
                $chunk = @fread($sock, 65536);

                if ($chunk === '' || $chunk === false) {
                    if (@feof($sock)) {
                        $this->disconnect($id);
                    }
                    continue;
                }

                $this->readBuffers[$id] = ($this->readBuffers[$id] ?? '') . $chunk;
                $frames = Packet::extractFrames($this->readBuffers[$id]);

                foreach ($frames as $frame) {
                    if ($this->isDebugEnabled) {
                        Logger::log('debug', "Parsed packet ID: {$frame['id']}");
                    }
                    PacketHandler::dispatch($frame['id'], $frame, $sock, $this);
                    if (!isset($this->clients[$id])) {
                        break;
                    }
                }
            }

            // 3. Stream budgeted world sections into write buffers
            $this->tickSectionStreaming(6, 524288);

            // 4. Flush writable sockets
            foreach ($write as $sock) {
                $id = (int) $sock;
                if (!isset($this->clients[$id])) {
                    continue;
                }
                $this->flushClientBuffer($id);
            }
        }
    }

    public function enqueueClientWrite($clientSocket, string $bytes, bool $flushNow = false): void
    {
        $id = (int) $clientSocket;
        if (!isset($this->clients[$id])) {
            return;
        }
        $this->writeBuffers[$id] = ($this->writeBuffers[$id] ?? '') . $bytes;
        if ($flushNow) {
            $this->flushClientBuffer($id);
        }
    }

    /** @param array<int, string> $frames */
    public function queueSectionFrames($clientSocket, array $frames): void
    {
        $id = (int) $clientSocket;
        if (!isset($this->clients[$id])) {
            return;
        }
        foreach ($frames as $frame) {
            $this->sectionQueues[$id][] = $frame;
        }
    }

    public function hasPendingSections($clientSocket): bool
    {
        return !empty($this->sectionQueues[(int) $clientSocket]);
    }

    public function markSpawnSent($clientSocket): void
    {
        $this->spawnSent[(int) $clientSocket] = true;
    }

    public function isSpawnSent($clientSocket): bool
    {
        return $this->spawnSent[(int) $clientSocket] ?? false;
    }

    private function tickSectionStreaming(int $maxSectionsPerClient, int $maxBytesPerClient): void
    {
        foreach ($this->sectionQueues as $id => &$queue) {
            if (empty($queue) || !isset($this->clients[$id])) {
                continue;
            }

            $bufLen = strlen($this->writeBuffers[$id] ?? '');
            $sent = 0;

            while ($sent < $maxSectionsPerClient && !empty($queue)) {
                $frame = $queue[0];
                if ($bufLen > 0 && ($bufLen + strlen($frame)) > $maxBytesPerClient) {
                    break;
                }
                array_shift($queue);
                $this->writeBuffers[$id] = ($this->writeBuffers[$id] ?? '') . $frame;
                $bufLen += strlen($frame);
                $sent++;
            }
        }
        unset($queue);
    }

    public function flushClientBuffer(int $id): void
    {
        $sock = $this->clients[$id] ?? null;
        if (!is_resource($sock)) {
            return;
        }

        $buf = $this->writeBuffers[$id] ?? '';
        if ($buf === '') {
            return;
        }

        $written = @fwrite($sock, $buf);
        if ($written === false) {
            if (@feof($sock)) {
                $this->disconnect($id);
            }
            return;
        }

        if ($written > 0) {
            $this->writeBuffers[$id] = substr($buf, $written);
        }
    }

    public function disconnect(int $id): void
    {
        $sock = $this->clients[$id] ?? null;
        if (is_resource($sock)) {
            @fclose($sock);
        }
        unset(
            $this->clients[$id],
            $this->players[$id],
            $this->readBuffers[$id],
            $this->writeBuffers[$id],
            $this->sectionQueues[$id],
            $this->spawnSent[$id]
        );
    }

    public function addPlayer($clientSocket, Player $player): void
    {
        $sockId = (int) $clientSocket;

        if (isset($this->players[$sockId])) {
            $existing = $this->players[$sockId];
            $player->setId($existing->getId());
            $player->setSocketId($sockId);
            $this->players[$sockId] = $player;
            return;
        }

        $newUid = $this->getNextServerUid();
        $player->setId($newUid);
        $player->setSocketId($sockId);
        $this->players[$sockId] = $player;
    }

    public function getPlayers(): array { return array_values($this->players); }
    public function getPlayerBySocket($clientSocket): ?Player { return $this->players[(int) $clientSocket] ?? null; }
    public function removePlayerBySocket($clientSocket): void { unset($this->players[(int) $clientSocket]); }
    public function getWorld(): World { return $this->world; }
    public function getClientStream($player) { return $player->getSocket(); }

    private function getNextServerUid(): int
    {
        if (empty($this->players)) {
            return 1;
        }
        $ids = array_map(fn(Player $p) => $p->getId() ?? 0, $this->players);
        return max($ids) + 1;
    }
}
  $ids = array_map(fn(Player $p) => $p->getId() ?? 0, $this->players);
        return max($ids) + 1;
    }
}
