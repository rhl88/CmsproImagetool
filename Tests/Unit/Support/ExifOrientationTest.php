<?php

namespace App\Apps\CmsproImagetool\Tests\Unit\Support;

use App\Apps\CmsproImagetool\Support\ExifOrientation;
use PHPUnit\Framework\TestCase;

/**
 * EXIF 方向解析单元测试
 *
 * 本机 PHP 未装 exif 扩展，方向信息由应用自行解析 JPEG 的 APP1 段，
 * 因此这段二进制解析必须单独覆盖：解析错了不会报错，只会让照片横躺。
 */
class ExifOrientationTest extends TestCase
{
    /** @var array<int, string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->tempFiles = [];

        parent::tearDown();
    }

    public function test_非jpeg文件返回正常方向1(): void
    {
        $path = $this->makeFile("\x89PNG\r\n\x1a\n".str_repeat("\x00", 32));

        $this->assertSame(1, ExifOrientation::read($path));
    }

    public function test_文件不存在返回正常方向1(): void
    {
        $this->assertSame(1, ExifOrientation::read(sys_get_temp_dir().'/not-exists-'.uniqid().'.jpg'));
    }

    public function test_空文件返回正常方向1(): void
    {
        $path = $this->makeFile('');

        $this->assertSame(1, ExifOrientation::read($path));
    }

    public function test_无app1段的jpeg返回正常方向1(): void
    {
        $path = $this->makeFile("\xFF\xD8\xFF\xE0".pack('n', 16)."JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9");

        $this->assertSame(1, ExifOrientation::read($path));
    }

    public function test_损坏的app1段不会抛异常且返回正常方向1(): void
    {
        $path = $this->makeFile("\xFF\xD8\xFF\xE1".pack('n', 8)."\x00\x00\x00\x00\xFF\xD9");

        $this->assertSame(1, ExifOrientation::read($path));
    }

    public function test_读取orientation为6的jpeg(): void
    {
        $this->assertSame(6, ExifOrientation::read($this->makeJpegWithOrientation(6)));
    }

    public function test_读取orientation为8的jpeg(): void
    {
        $this->assertSame(8, ExifOrientation::read($this->makeJpegWithOrientation(8)));
    }

    public function test_读取orientation为3的jpeg(): void
    {
        $this->assertSame(3, ExifOrientation::read($this->makeJpegWithOrientation(3)));
    }

    public function test_非法orientation值回退为正常方向1(): void
    {
        $this->assertSame(1, ExifOrientation::read($this->makeJpegWithOrientation(99)));
    }

    /**
     * 构造一段带 APP1(EXIF) 的极小 JPEG，仅包含 IFD0 的 Orientation 标签
     */
    private function makeJpegWithOrientation(int $orientation): string
    {
        // TIFF 头：大端（MM）、魔数 42、IFD0 偏移 8
        $tiff = "MM\x00\x2A".pack('N', 8);

        // IFD0：1 个条目
        $ifd = pack('n', 1);

        // 标签 0x0112(Orientation)、类型 3(SHORT)、数量 1、值（左对齐 2 字节 + 2 字节填充）
        $ifd .= pack('n', 0x0112).pack('n', 3).pack('N', 1).pack('n', $orientation)."\x00\x00";

        // 下一个 IFD 偏移 0
        $ifd .= pack('N', 0);

        $app1Payload = "Exif\x00\x00".$tiff.$ifd;

        // APP1 段长度包含长度字段本身
        $app1 = "\xFF\xE1".pack('n', strlen($app1Payload) + 2).$app1Payload;

        return $this->makeFile("\xFF\xD8".$app1."\xFF\xD9");
    }

    private function makeFile(string $content): string
    {
        $path = sys_get_temp_dir().'/exif_test_'.uniqid().'.jpg';
        file_put_contents($path, $content);
        $this->tempFiles[] = $path;

        return $path;
    }
}
