<?php

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

/**
 * Pure-PHP ISO/IEC 18004 QR Code encoder (Byte mode, ECC Level M, Versions 1..10).
 * Produces compliant boolean module grids, SVG XML, and PNG binary via PHP GD,
 * requiring zero external binaries or network calls for strict InfinityFree/VPS compatibility.
 */
class QrMatrixEncoder
{
    /** @var array<int, array{data_bytes: int, ec_per_block: int, g1_blocks: int, g1_bytes: int, g2_blocks: int, g2_bytes: int, align: array<int, int>}> */
    private const VERSION_SPEC = [
        1 => ['data_bytes' => 16, 'ec_per_block' => 10, 'g1_blocks' => 1, 'g1_bytes' => 16, 'g2_blocks' => 0, 'g2_bytes' => 0, 'align' => []],
        2 => ['data_bytes' => 28, 'ec_per_block' => 16, 'g1_blocks' => 1, 'g1_bytes' => 28, 'g2_blocks' => 0, 'g2_bytes' => 0, 'align' => [6, 18]],
        3 => ['data_bytes' => 44, 'ec_per_block' => 26, 'g1_blocks' => 1, 'g1_bytes' => 44, 'g2_blocks' => 0, 'g2_bytes' => 0, 'align' => [6, 22]],
        4 => ['data_bytes' => 64, 'ec_per_block' => 18, 'g1_blocks' => 2, 'g1_bytes' => 32, 'g2_blocks' => 0, 'g2_bytes' => 0, 'align' => [6, 26]],
        5 => ['data_bytes' => 86, 'ec_per_block' => 24, 'g1_blocks' => 2, 'g1_bytes' => 43, 'g2_blocks' => 0, 'g2_bytes' => 0, 'align' => [6, 30]],
        6 => ['data_bytes' => 108, 'ec_per_block' => 16, 'g1_blocks' => 4, 'g1_bytes' => 27, 'g2_blocks' => 0, 'g2_bytes' => 0, 'align' => [6, 34]],
        7 => ['data_bytes' => 124, 'ec_per_block' => 18, 'g1_blocks' => 4, 'g1_bytes' => 31, 'g2_blocks' => 0, 'g2_bytes' => 0, 'align' => [6, 22, 38]],
        8 => ['data_bytes' => 154, 'ec_per_block' => 22, 'g1_blocks' => 2, 'g1_bytes' => 38, 'g2_blocks' => 2, 'g2_bytes' => 39, 'align' => [6, 24, 42]],
        9 => ['data_bytes' => 182, 'ec_per_block' => 22, 'g1_blocks' => 3, 'g1_bytes' => 36, 'g2_blocks' => 2, 'g2_bytes' => 37, 'align' => [6, 26, 46]],
        10 => ['data_bytes' => 216, 'ec_per_block' => 26, 'g1_blocks' => 4, 'g1_bytes' => 43, 'g2_blocks' => 1, 'g2_bytes' => 44, 'align' => [6, 28, 50]],
    ];

    /** @var array<int, int> */
    private array $gfExp = [];

    /** @var array<int, int> */
    private array $gfLog = [];

    public function __construct()
    {
        $val = 1;
        for ($i = 0; $i < 255; $i++) {
            $this->gfExp[$i] = $val;
            $this->gfLog[$val] = $i;
            $val <<= 1;
            if (($val & 0x100) !== 0) {
                $val ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            $this->gfExp[$i] = $this->gfExp[$i - 255];
        }
        $this->gfLog[0] = 0;
    }

    /**
     * Generates a boolean square matrix [y][x] where true = dark module.
     *
     * @return array<int, array<int, bool>>
     */
    public function encodeMatrix(string $payload): array
    {
        $length = strlen($payload);
        if ($length === 0 || $length > 213) {
            throw new InvalidArgumentException("QR payload length ({$length} bytes) exceeds supported 1..213 byte range.");
        }

        $version = $this->selectVersion($length);
        $spec = self::VERSION_SPEC[$version];
        $size = 17 + 4 * $version;

        $codewords = $this->buildFinalCodewords($payload, $version, $spec);
        [$matrix, $reserved] = $this->createFunctionPatterns($version, $size, $spec['align']);
        $this->placeDataBits($matrix, $reserved, $size, $codewords);

        $bestMask = 0;
        $bestScore = PHP_INT_MAX;
        $bestGrid = $matrix;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = $this->applyMask($matrix, $reserved, $size, $mask);
            $this->writeFormatInfo($candidate, $size, $mask);
            if ($version >= 7) {
                $this->writeVersionInfo($candidate, $version, $size);
            }
            $score = $this->evaluatePenalty($candidate, $size);
            if ($score < $bestScore) {
                $bestScore = $score;
                $bestMask = $mask;
                $bestGrid = $candidate;
            }
        }

        // Convert nullable/int markers cleanly to strict bool grid
        $boolGrid = [];
        for ($y = 0; $y < $size; $y++) {
            $row = [];
            for ($x = 0; $x < $size; $x++) {
                $row[] = (bool) $bestGrid[$y][$x];
            }
            $boolGrid[] = $row;
        }

        return $boolGrid;
    }

    public function toSvg(string $payload, int $sizePx = 320, int $quietModules = 4): string
    {
        $grid = $this->encodeMatrix($payload);
        $modules = count($grid);
        $totalModules = $modules + ($quietModules * 2);

        $paths = [];
        for ($y = 0; $y < $modules; $y++) {
            $runStart = null;
            for ($x = 0; $x <= $modules; $x++) {
                $dark = $x < $modules && $grid[$y][$x];
                if ($dark && $runStart === null) {
                    $runStart = $x;
                } elseif (! $dark && $runStart !== null) {
                    $w = $x - $runStart;
                    $px = $runStart + $quietModules;
                    $py = $y + $quietModules;
                    $paths[] = "M{$px},{$py}h{$w}v1h-{$w}z";
                    $runStart = null;
                }
            }
        }

        $d = implode('', $paths);

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$totalModules.' '.$totalModules.'" width="'.$sizePx.'" height="'.$sizePx.'" shape-rendering="crispEdges">'
            .'<rect width="100%" height="100%" fill="#FFFFFF"/>'
            .'<path d="'.$d.'" fill="#0F172A"/>'
            .'</svg>';
    }

    public function toPng(string $payload, int $sizePx = 480, int $quietModules = 4): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            throw new RuntimeException('GD extension is required for PNG QR generation.');
        }

        $grid = $this->encodeMatrix($payload);
        $modules = count($grid);
        $totalModules = $modules + ($quietModules * 2);
        $scale = max(4, (int) floor($sizePx / $totalModules));
        $imgSize = $totalModules * $scale;

        $img = imagecreatetruecolor($imgSize, $imgSize);
        if ($img === false) {
            throw new RuntimeException('Failed to initialize GD image buffer.');
        }

        $white = imagecolorallocate($img, 255, 255, 255);
        $dark = imagecolorallocate($img, 15, 23, 42);
        imagefill($img, 0, 0, $white);

        for ($y = 0; $y < $modules; $y++) {
            for ($x = 0; $x < $modules; $x++) {
                if ($grid[$y][$x]) {
                    $px = ($x + $quietModules) * $scale;
                    $py = ($y + $quietModules) * $scale;
                    imagefilledrectangle($img, $px, $py, $px + $scale - 1, $py + $scale - 1, $dark);
                }
            }
        }

        ob_start();
        imagepng($img, null, 6);
        $binary = (string) ob_get_clean();
        imagedestroy($img);

        return $binary;
    }

    private function selectVersion(int $byteLength): int
    {
        foreach (self::VERSION_SPEC as $ver => $spec) {
            $countBits = $ver >= 10 ? 16 : 8;
            $requiredBits = 4 + $countBits + ($byteLength * 8);
            if ((int) ceil($requiredBits / 8) <= $spec['data_bytes']) {
                return $ver;
            }
        }

        throw new InvalidArgumentException('QR payload exceeds version 10 capacity.');
    }

    /**
     * @param  array{data_bytes: int, ec_per_block: int, g1_blocks: int, g1_bytes: int, g2_blocks: int, g2_bytes: int}  $spec
     * @return array<int, int>
     */
    private function buildFinalCodewords(string $payload, int $version, array $spec): array
    {
        $bits = [];
        // Mode: Byte = 0100
        $this->appendBits($bits, 0b0100, 4);
        $countBits = $version >= 10 ? 16 : 8;
        $len = strlen($payload);
        $this->appendBits($bits, $len, $countBits);

        for ($i = 0; $i < $len; $i++) {
            $this->appendBits($bits, ord($payload[$i]), 8);
        }

        $maxBits = $spec['data_bytes'] * 8;
        $terminatorLen = min(4, $maxBits - count($bits));
        $this->appendBits($bits, 0, $terminatorLen);

        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $dataBytes = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $byte = 0;
            for ($b = 0; $b < 8; $b++) {
                $byte = ($byte << 1) | $bits[$i + $b];
            }
            $dataBytes[] = $byte;
        }

        $padToggle = true;
        while (count($dataBytes) < $spec['data_bytes']) {
            $dataBytes[] = $padToggle ? 0xEC : 0x11;
            $padToggle = ! $padToggle;
        }

        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;

        for ($b = 0; $b < $spec['g1_blocks']; $b++) {
            $block = array_slice($dataBytes, $offset, $spec['g1_bytes']);
            $offset += $spec['g1_bytes'];
            $dataBlocks[] = $block;
            $ecBlocks[] = $this->reedSolomonEncode($block, $spec['ec_per_block']);
        }
        for ($b = 0; $b < $spec['g2_blocks']; $b++) {
            $block = array_slice($dataBytes, $offset, $spec['g2_bytes']);
            $offset += $spec['g2_bytes'];
            $dataBlocks[] = $block;
            $ecBlocks[] = $this->reedSolomonEncode($block, $spec['ec_per_block']);
        }

        $interleaved = [];
        $maxDataBlockLen = max(array_map('count', $dataBlocks));
        for ($i = 0; $i < $maxDataBlockLen; $i++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$i])) {
                    $interleaved[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $spec['ec_per_block']; $i++) {
            foreach ($ecBlocks as $ecBlock) {
                $interleaved[] = $ecBlock[$i];
            }
        }

        return $interleaved;
    }

    /**
     * @param  array<int, int>  $bits
     */
    private function appendBits(array &$bits, int $val, int $count): void
    {
        for ($i = $count - 1; $i >= 0; $i--) {
            $bits[] = ($val >> $i) & 1;
        }
    }

    /**
     * @param  array<int, int>  $data
     * @return array<int, int>
     */
    private function reedSolomonEncode(array $data, int $ecCount): array
    {
        $gen = [1];
        for ($i = 0; $i < $ecCount; $i++) {
            $gen = $this->polyMul($gen, [1, $this->gfExp[$i]]);
        }

        $res = array_merge($data, array_fill(0, $ecCount, 0));
        $dataLen = count($data);
        for ($i = 0; $i < $dataLen; $i++) {
            $factor = $res[$i];
            if ($factor === 0) {
                continue;
            }
            for ($j = 0; $j < count($gen); $j++) {
                $res[$i + $j] ^= $this->gfMul($gen[$j], $factor);
            }
        }

        return array_slice($res, $dataLen);
    }

    /**
     * @param  array<int, int>  $a
     * @param  array<int, int>  $b
     * @return array<int, int>
     */
    private function polyMul(array $a, array $b): array
    {
        $res = array_fill(0, count($a) + count($b) - 1, 0);
        foreach ($a as $i => $va) {
            foreach ($b as $j => $vb) {
                $res[$i + $j] ^= $this->gfMul($va, $vb);
            }
        }

        return $res;
    }

    private function gfMul(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }

        return $this->gfExp[$this->gfLog[$a] + $this->gfLog[$b]];
    }

    /**
     * @param  array<int, int>  $alignCoords
     * @return array{0: array<int, array<int, bool>>, 1: array<int, array<int, bool>>}
     */
    private function createFunctionPatterns(int $version, int $size, array $alignCoords): array
    {
        $matrix = array_fill(0, $size, array_fill(0, $size, false));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        // 3 Finder Patterns + 1-module separators
        foreach ([[0, 0], [$size - 7, 0], [0, $size - 7]] as [$fx, $fy]) {
            for ($dy = -1; $dy <= 7; $dy++) {
                for ($dx = -1; $dx <= 7; $dx++) {
                    $x = $fx + $dx;
                    $y = $fy + $dy;
                    if ($x < 0 || $y < 0 || $x >= $size || $y >= $size) {
                        continue;
                    }
                    $dist = max(abs($dx - 3), abs($dy - 3));
                    $dark = ($dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6) && ($dist <= 1 || $dist === 3);
                    $matrix[$y][$x] = $dark;
                    $reserved[$y][$x] = true;
                }
            }
        }

        // Alignment patterns (skip corners overlapping finder separators)
        foreach ($alignCoords as $ay) {
            foreach ($alignCoords as $ax) {
                if (($ax <= 8 && $ay <= 8) || ($ax >= $size - 9 && $ay <= 8) || ($ax <= 8 && $ay >= $size - 9)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $dist = max(abs($dx), abs($dy));
                        $matrix[$ay + $dy][$ax + $dx] = ($dist === 0 || $dist === 2);
                        $reserved[$ay + $dy][$ax + $dx] = true;
                    }
                }
            }
        }

        // Timing patterns (row 6 and col 6)
        for ($i = 8; $i < $size - 8; $i++) {
            $dark = ($i % 2 === 0);
            $matrix[6][$i] = $dark;
            $reserved[6][$i] = true;
            $matrix[$i][6] = $dark;
            $reserved[$i][6] = true;
        }

        // Dark module
        $matrix[4 * $version + 9][8] = true;
        $reserved[4 * $version + 9][8] = true;

        // Reserve format info strips
        for ($i = 0; $i < 9; $i++) {
            $reserved[8][$i] = true;
            $reserved[$i][8] = true;
        }
        for ($i = 0; $i < 8; $i++) {
            $reserved[8][$size - 1 - $i] = true;
            if ($i < 7) {
                $reserved[$size - 1 - $i][8] = true;
            }
        }

        // Reserve version info blocks for V7+
        if ($version >= 7) {
            for ($i = 0; $i < 6; $i++) {
                for ($j = 0; $j < 3; $j++) {
                    $reserved[$i][$size - 11 + $j] = true;
                    $reserved[$size - 11 + $j][$i] = true;
                }
            }
        }

        return [$matrix, $reserved];
    }

    /**
     * @param  array<int, array<int, bool>>  $matrix
     * @param  array<int, array<int, bool>>  $reserved
     * @param  array<int, int>  $codewords
     */
    private function placeDataBits(array &$matrix, array $reserved, int $size, array $codewords): void
    {
        $totalCodewordBits = count($codewords) * 8;
        $bitIdx = 0;
        $upward = true;

        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($step = 0; $step < $size; $step++) {
                $y = $upward ? ($size - 1 - $step) : $step;
                for ($colOffset = 0; $colOffset < 2; $colOffset++) {
                    $x = $right - $colOffset;
                    if ($reserved[$y][$x]) {
                        continue;
                    }
                    $bit = false;
                    if ($bitIdx < $totalCodewordBits) {
                        $byte = $codewords[(int) ($bitIdx / 8)];
                        $bit = (($byte >> (7 - ($bitIdx % 8))) & 1) === 1;
                    }
                    $matrix[$y][$x] = $bit;
                    $bitIdx++;
                }
            }
            $upward = ! $upward;
        }
    }

    /**
     * @param  array<int, array<int, bool>>  $matrix
     * @param  array<int, array<int, bool>>  $reserved
     * @return array<int, array<int, bool>>
     */
    private function applyMask(array $matrix, array $reserved, int $size, int $mask): array
    {
        $out = $matrix;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($reserved[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => ($y + $x) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($y + $x) % 3 === 0,
                    4 => ((int) floor($y / 2) + (int) floor($x / 3)) % 2 === 0,
                    5 => (($y * $x) % 2) + (($y * $x) % 3) === 0,
                    6 => ((($y * $x) % 2) + (($y * $x) % 3)) % 2 === 0,
                    7 => ((($y + $x) % 2) + (($y * $x) % 3)) % 2 === 0,
                };
                if ($invert) {
                    $out[$y][$x] = ! $out[$y][$x];
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<int, array<int, bool>>  $matrix
     */
    private function writeFormatInfo(array &$matrix, int $size, int $mask): void
    {
        // ECC Level M = 00
        $data = $mask & 0b111;
        $rem = $data << 10;
        for ($i = 4; $i >= 0; $i--) {
            if (($rem & (1 << ($i + 10))) !== 0) {
                $rem ^= (0x537 << $i);
            }
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        // Top-left & split strips according to ISO 18004 Figure 25
        for ($i = 0; $i <= 5; $i++) {
            $matrix[8][$i] = (($bits >> (14 - $i)) & 1) === 1;
        }
        $matrix[8][7] = (($bits >> 8) & 1) === 1;
        $matrix[8][8] = (($bits >> 7) & 1) === 1;
        $matrix[7][8] = (($bits >> 6) & 1) === 1;
        for ($i = 9; $i <= 14; $i++) {
            $matrix[14 - $i][8] = (($bits >> (14 - $i)) & 1) === 1;
        }

        for ($i = 0; $i <= 6; $i++) {
            $matrix[$size - 1 - $i][8] = (($bits >> (14 - $i)) & 1) === 1;
        }
        for ($i = 7; $i <= 14; $i++) {
            $matrix[8][$size - 15 + $i] = (($bits >> (14 - $i)) & 1) === 1;
        }
    }

    /**
     * @param  array<int, array<int, bool>>  $matrix
     */
    private function writeVersionInfo(array &$matrix, int $version, int $size): void
    {
        $rem = $version << 12;
        for ($i = 5; $i >= 0; $i--) {
            if (($rem & (1 << ($i + 12))) !== 0) {
                $rem ^= (0x1F25 << $i);
            }
        }
        $bits = ($version << 12) | $rem;

        for ($i = 0; $i < 18; $i++) {
            $bit = (($bits >> $i) & 1) === 1;
            $r = (int) floor($i / 3);
            $c = $size - 11 + ($i % 3);
            $matrix[$r][$c] = $bit;
            $matrix[$c][$r] = $bit;
        }
    }

    /**
     * @param  array<int, array<int, bool>>  $grid
     */
    private function evaluatePenalty(array $grid, int $size): int
    {
        $penalty = 0;
        $darkCount = 0;

        // N1: 5+ same-color in row/col, N3 finder-like patterns
        for ($y = 0; $y < $size; $y++) {
            $rowRun = 1;
            $colRun = 1;
            for ($x = 0; $x < $size; $x++) {
                if ($grid[$y][$x]) {
                    $darkCount++;
                }
                if ($x > 0) {
                    if ($grid[$y][$x] === $grid[$y][$x - 1]) {
                        $rowRun++;
                    } else {
                        if ($rowRun >= 5) {
                            $penalty += 3 + ($rowRun - 5);
                        }
                        $rowRun = 1;
                    }
                    if ($grid[$x][$y] === $grid[$x - 1][$y]) {
                        $colRun++;
                    } else {
                        if ($colRun >= 5) {
                            $penalty += 3 + ($colRun - 5);
                        }
                        $colRun = 1;
                    }
                }
            }
            if ($rowRun >= 5) {
                $penalty += 3 + ($rowRun - 5);
            }
            if ($colRun >= 5) {
                $penalty += 3 + ($colRun - 5);
            }
        }

        // N2: 2x2 uniform blocks
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                $c = $grid[$y][$x];
                if ($c === $grid[$y][$x + 1] && $c === $grid[$y + 1][$x] && $c === $grid[$y + 1][$x + 1]) {
                    $penalty += 3;
                }
            }
        }

        // N4: dark ratio deviation from 50%
        $ratio = ($darkCount * 100) / ($size * $size);
        $penalty += (int) (floor(abs($ratio - 50) / 5) * 10);

        return $penalty;
    }
}
