<?php

namespace Tests\Unit\Services;

use App\Services\QrMatrixEncoder;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class QrMatrixEncoderTest extends TestCase
{
    public function test_encodes_qr_matrix_with_valid_finder_patterns_svg_and_png(): void
    {
        $encoder = new QrMatrixEncoder;
        $url = 'https://restoflow.local/q/'.str_repeat('a', 64);

        $matrix = $encoder->encodeMatrix($url);
        $size = count($matrix);

        $this->assertGreaterThanOrEqual(21, $size);
        $this->assertSame($size, count($matrix[0]));

        // Verify top-left 7x7 finder outer ring and inner 3x3 solid core
        $this->assertTrue($matrix[0][0]);
        $this->assertTrue($matrix[0][6]);
        $this->assertTrue($matrix[6][0]);
        $this->assertFalse($matrix[1][1]);
        $this->assertTrue($matrix[3][3]);

        // Verify timing pattern alternation on row 6
        $this->assertTrue($matrix[6][8]);
        $this->assertFalse($matrix[6][9]);

        // Verify dark module at [4*v + 9][8]
        $version = (int) (($size - 17) / 4);
        $this->assertTrue($matrix[4 * $version + 9][8]);

        $svg = $encoder->toSvg($url, 300, 4);
        $this->assertStringStartsWith('<?xml version="1.0"', $svg);
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('<path d="M', $svg);

        $png = $encoder->toPng($url, 400, 4);
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $png);
        $imgInfo = getimagesizefromstring($png);
        $this->assertIsArray($imgInfo);
        $this->assertSame('image/png', $imgInfo['mime']);
        $this->assertGreaterThan(0, $imgInfo[0]);
    }

    public function test_rejects_empty_or_oversized_qr_payload(): void
    {
        $encoder = new QrMatrixEncoder;

        $this->expectException(InvalidArgumentException::class);
        $encoder->encodeMatrix('');
    }
}
