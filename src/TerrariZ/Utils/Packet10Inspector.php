<?php
namespace TerrariZ\Utils;

final class Packet10Inspector
{
    public static function inspectFrame(string $raw, string $dumpPath = '/tmp/p10_first.bin'): array
    {
        $actualLen = strlen($raw);
        if ($actualLen < 16) {
            return ['ok' => false, 'reason' => "truncated frame ({$actualLen} bytes)"];
        }

        $pktLen     = unpack('v', substr($raw, 0, 2))[1];
        $pktId      = ord($raw[2]);
        $compressed = ord($raw[3]);
        [$startX, $startY] = array_values(unpack('l2', substr($raw, 4, 8)));
        [$width, $height]  = array_values(unpack('v2', substr($raw, 12, 4)));

        $body = substr($raw, 16);
        if (strlen($body) < 6) {
            return ['ok' => false, 'reason' => 'body too short for chest/sign/TE trailer'];
        }

        $tail = substr($body, -6);
        [$chests, $signs, $tileEntities] = array_values(unpack('v3', $tail));
        $encodedTiles = substr($body, 0, -6);

        $mode = 'uncompressed';
        $tileBytes = $encodedTiles;

        if ($compressed !== 0) {
            $inflated = @gzinflate($encodedTiles);
            if ($inflated !== false) {
                $mode = 'raw_deflate';
                $tileBytes = $inflated;
            } else {
                $zInflated = @gzuncompress($encodedTiles);
                if ($zInflated !== false) {
                    $mode = 'zlib_wrapped';
                    $tileBytes = $zInflated;
                } else {
                    if ($dumpPath !== '') {
                        @file_put_contents($dumpPath, $raw);
                    }
                    return [
                        'ok' => false,
                        'reason' => "inflate failed (pktLen={$pktLen}, actual={$actualLen}, origin={$startX},{$startY}, size={$width}x{$height})",
                    ];
                }
            }
        }

        $rle = self::walkRle($tileBytes);
        $expectedTiles = $width * $height;

        $report = [
            'ok' => ($pktLen === $actualLen)
                && ($startX >= 0 && $startY >= 0)
                && ($mode !== 'zlib_wrapped')
                && ($rle['leftover'] === 0)
                && ($rle['tiles'] === $expectedTiles),
            'pktLen' => $pktLen,
            'actualLen' => $actualLen,
            'compressed' => $compressed,
            'mode' => $mode,
            'origin' => "{$startX},{$startY}",
            'size' => "{$width}x{$height}",
            'encodedBytes' => strlen($encodedTiles),
            'inflatedBytes' => strlen($tileBytes),
            'runs' => $rle['runs'],
            'decodedTiles' => $rle['tiles'],
            'expectedTiles' => $expectedTiles,
            'leftoverBytes' => $rle['leftover'],
            'trailer' => "{$chests}/{$signs}/{$tileEntities}",
            'rleError' => $rle['error'],
        ];

        if (!$report['ok'] && $dumpPath !== '') {
            @file_put_contents($dumpPath, $raw);
        }

        return $report;
    }

    private static function walkRle(string $bytes): array
    {
        $pos = 0;
        $len = strlen($bytes);
        $tiles = 0;
        $runs = 0;

        while ($pos < $len) {
            $flags1 = ord($bytes[$pos++]);
            $flags2 = 0;
            $hasTile = ($flags1 & 0x02) !== 0;
            $isBigTile = ($flags1 & 0x20) !== 0;

            if (($flags1 & 0x01) !== 0) {
                if ($pos >= $len) {
                    return ['runs' => $runs, 'tiles' => $tiles, 'leftover' => $len - $pos + 1, 'error' => 'truncated flags2'];
                }
                $flags2 = ord($bytes[$pos++]);
            }
            if ($hasTile) {
                $need = $isBigTile ? 2 : 1;
                if ($pos + $need > $len) {
                    return ['runs' => $runs, 'tiles' => $tiles, 'leftover' => $len - $pos, 'error' => 'truncated tileType'];
                }
                $pos += $need;
            }
            if (($flags1 & 0x04) !== 0) {
                if ($pos + 1 > $len) {
                    return ['runs' => $runs, 'tiles' => $tiles, 'leftover' => $len - $pos, 'error' => 'truncated wall'];
                }
                $pos += 1;
            }
            if (($flags2 & 0x08) !== 0) {
                if ($pos + 1 > $len) {
                    return ['runs' => $runs, 'tiles' => $tiles, 'leftover' => $len - $pos, 'error' => 'truncated wallHi'];
                }
                $pos += 1;
            }
            if ((($flags1 & 0x18) >> 3) !== 0) {
                if ($pos + 1 > $len) {
                    return ['runs' => $runs, 'tiles' => $tiles, 'leftover' => $len - $pos, 'error' => 'truncated liquid'];
                }
                $pos += 1;
            }

            $rleType = ($flags1 & 0xC0) >> 6;
            $runLen = 1;
            if ($rleType === 1) {
                if ($pos + 1 > $len) {
                    return ['runs' => $runs, 'tiles' => $tiles, 'leftover' => $len - $pos, 'error' => 'truncated rle u8'];
                }
                $runLen += ord($bytes[$pos++]);
            } elseif ($rleType === 2) {
                if ($pos + 2 > $len) {
                    return ['runs' => $runs, 'tiles' => $tiles, 'leftover' => $len - $pos, 'error' => 'truncated rle u16'];
                }
                $runLen += unpack('v', substr($bytes, $pos, 2))[1];
                $pos += 2;
            }

            $tiles += $runLen;
            $runs++;
        }

        return ['runs' => $runs, 'tiles' => $tiles, 'leftover' => 0, 'error' => null];
    }
}
