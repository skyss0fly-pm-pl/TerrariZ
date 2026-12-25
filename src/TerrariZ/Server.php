<?php
namespace TerrariZ;

use TerrariZ\Player\Player;
use TerrariZ\TerrariaProtocol\CompleteConnectionAndSpawnPacket;
use TerrariZ\TerrariaProtocol\FinishedConnectingToServerPacket;
use TerrariZ\TerrariaProtocol\Packet;
use TerrariZ\TerrariaProtocol\PacketHandler;
use TerrariZ\TerrariaProtocol\PlayerBuffPacket;
use TerrariZ\TerrariaProtocol\SectionCompletePacket;
use TerrariZ\TerrariaProtocol\StatusPacket;
use TerrariZ\TerrariaProtocol\WorldInfoPacket;
use TerrariZ\Utils\CrashHandler;
use TerrariZ\Utils\Logger;
use TerrariZ\Utils\Packet10Inspector;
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
    public bool $isDebugEnabled = true;
    public string $serverPassword = '';

    /** @var float Seconds between WorldInfo time-sync keepalives for spawned clients */
    public float $keepaliveInterval = 3.0;

    /** @var array<int, resource> socketId => client stream */
    private array $clients = [];

    /** @var array<int, Player> socketId => Player */
    private array $players = [];

    /** @var array<int, bool> socketId => whether client passed auth (or no password required) */
    private array $authenticated = [];

    /** @var array<int, string> socketId => incoming TCP bytes */
    private array $readBuffers = [];

    /** @var array<int, string> socketId => outgoing TCP bytes */
    private array $writeBuffers = [];

    /** @var array<int, array<int, string>> socketId => encoded Packet 10 frames */
    private array $sectionQueues = [];

    /** @var array<int, array<int, string>> socketId => encoded Packet 11 frames */
    private array $sectionFrameQueues = [];

    /** @var array<int, int> socketId => total queued section frames for current batch */
    private array $sectionTotals = [];

    /** @var array<int, bool> socketId => whether status-clear was sent for current batch */
    private array $sectionsCompletedSent = [];

    /** @var array<int, bool> socketId => whether Packet 129 was sent after completion */
    private array $finishedConnectingSent = [];

    /** @var array<int, bool> socketId => whether Packet 49 was sent after Packet 129 */
    private array $completeConnectionSent = [];

    /** @var array<int, bool> socketId => whether spawn/completion was sent */
    private array $spawnSent = [];

    /** @var array<int, bool> socketId => whether first Packet 10 frame was inspected/dumped */
    private array $dumpedFirstSection = [];

    /** @var array<int, float> socketId => monotonic timestamp of last received bytes */
    private array $lastRxAt = [];

    /** @var array<int, float> socketId => monotonic timestamp of last keepalive sync */
    private array $lastKeepaliveAt = [];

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

    private function socketId($clientSocket): int
    {
        if (is_resource($clientSocket) && function_exists('get_resource_id')) {
            return get_resource_id($clientSocket);
        }
        return (int) $clientSocket;
    }

    public function markAuthenticated($clientSocket): void
    {
        $id = $this->socketId($clientSocket);
        $this->authenticated[$id] = true;

        $sock = $this->clients[$id] ?? null;
        if (is_resource($sock)) {
            $this->maybeSendSectionCompletion($id, $sock);
        }
    }

    public function isAuthenticated($clientSocket): bool
    {
        $id = is_int($clientSocket) ? $clientSocket : $this->socketId($clientSocket);
        if (!$this->isPasswordEnabled) {
            return true;
        }
        return $this->authenticated[$id] ?? false;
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
        if ($this->isDebugEnabled) {
            Logger::log(
                'debug',
                "This Server is Running in Debug Mode. To Disable Debug Mode,\n Go to Config.yml and set 'DebugEnabled' to false."
            );
        }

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
                if (
                    is_resource($sock)
                    && (
                        ($this->writeBuffers[$id] ?? '') !== ''
                        || !empty($this->sectionQueues[$id])
                        || (empty($this->sectionQueues[$id]) && ($this->writeBuffers[$id] ?? '') === '' && !empty($this->sectionFrameQueues[$id]))
                    )
                ) {
                    $write[] = $sock;
                }
            }

            $except = null;
            $ready = @stream_select($read, $write, $except, 0, 50000);

            if ($ready === false) {
                continue;
            }

            if (in_array($this->serverSocket, $read, true)) {
                while ($conn = @stream_socket_accept($this->serverSocket, 0)) {
                    stream_set_blocking($conn, false);

                    if (function_exists('socket_import_stream') && defined('TCP_NODELAY')) {
                        $rawSock = @socket_import_stream($conn);
                        if ($rawSock !== false) {
                            @socket_set_option($rawSock, SOL_TCP, TCP_NODELAY, 1);
                            if (defined('SO_KEEPALIVE')) {
                                @socket_set_option($rawSock, SOL_SOCKET, SO_KEEPALIVE, 1);
                            }
                        }
                    }

                    $now = microtime(true);
                    $id = $this->socketId($conn);
                    $this->clients[$id] = $conn;
                    $this->authenticated[$id] = !$this->isPasswordEnabled;
                    $this->readBuffers[$id] = '';
                    $this->writeBuffers[$id] = '';
                    $this->sectionQueues[$id] = [];
                    $this->sectionFrameQueues[$id] = [];
                    $this->sectionTotals[$id] = 0;
                    $this->sectionsCompletedSent[$id] = false;
                    $this->finishedConnectingSent[$id] = false;
                    $this->completeConnectionSent[$id] = false;
                    $this->spawnSent[$id] = false;
                    $this->dumpedFirstSection[$id] = false;
                    $this->lastRxAt[$id] = $now;
                    $this->lastKeepaliveAt[$id] = $now;
                    Logger::log('info', "New Client Joining (socket {$id})");
                }
            }

            foreach ($read as $sock) {
                if ($sock === $this->serverSocket) {
                    continue;
                }
                $id = $this->socketId($sock);
                $chunk = @fread($sock, 65536);

                if ($chunk === '' || $chunk === false) {
                    if (@feof($sock)) {
                        $this->disconnectWithReason($id, 'eof');
                    }
                    continue;
                }

                $this->lastRxAt[$id] = microtime(true);
                $this->readBuffers[$id] = ($this->readBuffers[$id] ?? '') . $chunk;
                $frames = Packet::extractFrames($this->readBuffers[$id]);

                foreach ($frames as $frame) {
                    $packetId = (int) ($frame['id'] ?? 0);
                    $payload  = (string) ($frame['data'] ?? '');

                    if ($this->isDebugEnabled) {
                        Logger::log('debug', "RX sock={$id} id={$packetId} len=" . strlen($payload));
                        Logger::log('debug', "Parsed packet ID: {$packetId}");
                        Logger::log('debug', 'Payload bytes: ' . bin2hex($payload));
                    }

                    PacketHandler::dispatch($packetId, $frame, $sock, $this);
                    if (!isset($this->clients[$id])) {
                        break;
                    }
                }
            }

            $this->tickSectionStreaming(6, 524288);

            foreach ($write as $sock) {
                $id = $this->socketId($sock);
                if (!isset($this->clients[$id])) {
                    continue;
                }
                $this->flushClientBuffer($id);
                if (isset($this->clients[$id])) {
                    $this->maybeSendSectionCompletion($id, $sock);
                }
            }

            $this->tickKeepalive(microtime(true));
        }
    }

    public function enqueueClientWrite($clientSocket, string $bytes, bool $flushNow = false): void
    {
        $id = $this->socketId($clientSocket);
        if (!isset($this->clients[$id])) {
            return;
        }

        if ($this->isDebugEnabled && strlen($bytes) >= 3 && ord($bytes[2]) === 10) {
            $check = Packet10Inspector::inspectFrame($bytes);
            if (!$check['ok'] || strlen($bytes) < 64 || empty($this->dumpedFirstSection[$id])) {
                $this->dumpedFirstSection[$id] = true;
                Logger::log('debug', 'P10_CHECK len=' . strlen($bytes) . ' ' . json_encode($check));
            }
        }

        $this->writeBuffers[$id] = ($this->writeBuffers[$id] ?? '') . $bytes;
        if ($flushNow) {
            $this->flushClientBuffer($id);
        }
    }

    /** @param array<int, string> $frames */
    public function queueSectionFrames($clientSocket, array $frames, int $alreadySentCount = 0): void
    {
        $id = $this->socketId($clientSocket);
        if (!isset($this->clients[$id])) {
            return;
        }
        if ($frames === [] && $alreadySentCount === 0) {
            return;
        }
        $this->sectionsCompletedSent[$id] = false;
        $this->finishedConnectingSent[$id] = false;
        $this->completeConnectionSent[$id] = false;
        $this->sectionTotals[$id] = ($this->sectionTotals[$id] ?? 0) + count($frames) + $alreadySentCount;
        foreach ($frames as $frame) {
            $this->sectionQueues[$id][] = $frame;
        }
    }

    /** @param array<int, array{0:int,1:int,2:int,3:int}> $ranges [secStartX, secStartY, secEndX, secEndY] */
    public function queueSectionFrames11($clientSocket, array $ranges): void
    {
        $id = $this->socketId($clientSocket);
        if (!isset($this->clients[$id]) || $ranges === []) {
            return;
        }
        $this->sectionsCompletedSent[$id] = false;
        foreach ($ranges as [$sx, $sy, $ex, $ey]) {
            $this->sectionFrameQueues[$id][] = SectionCompletePacket::encodeFrame($sx, $sy, $ex, $ey);
        }
    }

    public function hasPendingSections($clientSocket): bool
    {
        $id = $this->socketId($clientSocket);
        return !empty($this->sectionQueues[$id]) || !empty($this->sectionFrameQueues[$id]);
    }

    public function markSpawnSent($clientSocket): void
    {
        $this->spawnSent[$this->socketId($clientSocket)] = true;
    }

    public function isSpawnSent($clientSocket): bool
    {
        return $this->spawnSent[$this->socketId($clientSocket)] ?? false;
    }

    private function tickSectionStreaming(int $maxSectionsPerClient, int $maxBytesPerClient): void
    {
        foreach ($this->sectionQueues as $id => &$queue) {
            if (!isset($this->clients[$id])) {
                unset(
                    $this->sectionQueues[$id],
                    $this->sectionFrameQueues[$id],
                    $this->sectionTotals[$id],
                    $this->sectionsCompletedSent[$id],
                    $this->finishedConnectingSent[$id],
                    $this->completeConnectionSent[$id]
                );
                continue;
            }

            if (empty($queue)) {
                if (($this->sectionTotals[$id] ?? 0) > 0) {
                    $total = $this->sectionTotals[$id];
                    unset($this->sectionTotals[$id]);
                    Logger::log('debug', "Finished queuing {$total} section frames for socket {$id}");
                }

                if (($this->writeBuffers[$id] ?? '') === '' && !empty($this->sectionFrameQueues[$id])) {
                    $count11 = count($this->sectionFrameQueues[$id]);
                    $this->writeBuffers[$id] = implode('', $this->sectionFrameQueues[$id]);
                    $this->sectionFrameQueues[$id] = [];
                    if ($this->isDebugEnabled) {
                        Logger::log('debug', "Queued {$count11} Packet 11 section frames into write buffer for socket {$id}");
                    }
                }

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

            if (empty($queue) && ($this->sectionTotals[$id] ?? 0) > 0) {
                $total = $this->sectionTotals[$id];
                unset($this->sectionTotals[$id]);
                Logger::log('debug', "Finished queuing {$total} section frames for socket {$id}");
            }

            if (empty($queue) && ($this->writeBuffers[$id] ?? '') === '' && !empty($this->sectionFrameQueues[$id])) {
                $count11 = count($this->sectionFrameQueues[$id]);
                $this->writeBuffers[$id] = implode('', $this->sectionFrameQueues[$id]);
                $this->sectionFrameQueues[$id] = [];
                if ($this->isDebugEnabled) {
                    Logger::log('debug', "Queued {$count11} Packet 11 section frames into write buffer for socket {$id}");
                }
            }
        }
        unset($queue);
    }

    private function maybeSendSectionCompletion(int $id, $sock): void
    {
        if (!is_resource($sock)) {
            return;
        }
        if (!$this->isAuthenticated($id)) {
            return;
        }
        if (!empty($this->sectionQueues[$id]) || !empty($this->sectionFrameQueues[$id])) {
            return;
        }
        if (($this->sectionTotals[$id] ?? 0) > 0) {
            return;
        }
        if (!empty($this->sectionsCompletedSent[$id])) {
            return;
        }
        if (($this->writeBuffers[$id] ?? '') !== '') {
            return;
        }

        $this->sectionsCompletedSent[$id] = true;

        // Clear status overlay with HideStatusTextPercent (1) after auth + section drain.
        StatusPacket::send($sock, $this, 0, '', 1, true);

        // 1. Mobile 1.4.6.2 needs 129 to leave the loading screen.
        if (empty($this->finishedConnectingSent[$id]) && ($this->writeBuffers[$id] ?? '') === '') {
            $this->finishedConnectingSent[$id] = true;
            FinishedConnectingToServerPacket::send($sock, $this, true);
        }

        // 2. Follow up once with 49 as a spawn/playing nudge.
        if (empty($this->completeConnectionSent[$id]) && ($this->writeBuffers[$id] ?? '') === '') {
            $this->completeConnectionSent[$id] = true;
            CompleteConnectionAndSpawnPacket::send($sock, $this, true);
        }

        // 3. One-shot initial active/HP/mana/buff sync using 0-based slot fallback.
        if (empty($this->spawnSent[$id]) && ($this->writeBuffers[$id] ?? '') === '') {
            $this->spawnSent[$id] = true;
            $player = $this->players[$id] ?? null;
            $slotId = $player !== null ? max(0, (int) ($player->getId() ?? 0) - 1) : 0;
            $slotByte = chr($slotId & 0xFF);

            Packet::writePacket($sock, 14, $slotByte . Packet::writeBool(true), $this, false);
            Packet::writePacket(
                $sock,
                16,
                Packet::writeInt16($slotId) . Packet::writeInt16(100) . Packet::writeInt16(100),
                $this,
                false
            );
            Packet::writePacket(
                $sock,
                42,
                Packet::writeInt16($slotId) . Packet::writeInt16(20) . Packet::writeInt16(20),
                $this,
                false
            );
            PlayerBuffPacket::sendToSocket($sock, $this, $slotId, [], true);
            $this->lastKeepaliveAt[$id] = microtime(true);
        }
    }
    private function tickKeepalive(float $now): void
    {
        if ($this->keepaliveInterval <= 0) {
            return;
        }

        foreach ($this->clients as $id => $sock) {
            if (!is_resource($sock)) {
                continue;
            }
            if (!$this->isAuthenticated($id) || empty($this->spawnSent[$id])) {
                continue;
            }
            if (!empty($this->sectionQueues[$id]) || !empty($this->sectionFrameQueues[$id])) {
                continue;
            }
            if (($this->writeBuffers[$id] ?? '') !== '') {
                continue;
            }

            $last = $this->lastKeepaliveAt[$id] ?? 0.0;
            if (($now - $last) < $this->keepaliveInterval) {
                continue;
            }

            $this->lastKeepaliveAt[$id] = $now;
            $this->world->time = (int) (($this->world->time ?? 0) + 180) % 86400;
            WorldInfoPacket::send($sock, $this->world, $this, true);
        }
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

        if ($this->isDebugEnabled) {
            $pktId = strlen($buf) >= 3 ? ord($buf[2]) : -1;
            $hdrLen = strlen($buf) >= 2 ? unpack('v', substr($buf, 0, 2))[1] : 0;
            Logger::log('debug', "FLUSH sock={$id} bytes=" . strlen($buf) . " firstId={$pktId} firstLen={$hdrLen}");
        }

        $written = @fwrite($sock, $buf);
        if ($written === false) {
            if (@feof($sock)) {
                $this->disconnectWithReason($id, 'write_eof');
            }
            return;
        }

        if ($written > 0) {
            $this->writeBuffers[$id] = substr($buf, $written);
            if ($this->isDebugEnabled && $written < strlen($buf)) {
                Logger::log('debug', "SHORT_WRITE sock={$id} wrote={$written}/" . strlen($buf));
            }
        }
    }

    private function disconnectWithReason(int $id, string $reason): void
    {
        if ($this->isDebugEnabled) {
            $rxAge = isset($this->lastRxAt[$id]) ? round(microtime(true) - $this->lastRxAt[$id], 2) : -1;
            Logger::log('debug', "Disconnect sock={$id} reason={$reason} lastRxAge={$rxAge}s");
        }
        $this->disconnect($id);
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
            $this->authenticated[$id],
            $this->readBuffers[$id],
            $this->writeBuffers[$id],
            $this->sectionQueues[$id],
            $this->sectionFrameQueues[$id],
            $this->sectionTotals[$id],
            $this->sectionsCompletedSent[$id],
            $this->finishedConnectingSent[$id],
            $this->completeConnectionSent[$id],
            $this->spawnSent[$id],
            $this->dumpedFirstSection[$id],
            $this->lastRxAt[$id],
            $this->lastKeepaliveAt[$id]
        );
    }

    public function addPlayer($clientSocket, Player $player): void
    {
        $sockId = $this->socketId($clientSocket);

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
    public function getPlayerBySocket($clientSocket): ?Player { return $this->players[$this->socketId($clientSocket)] ?? null; }
    public function removePlayerBySocket($clientSocket): void { unset($this->players[$this->socketId($clientSocket)]); }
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
