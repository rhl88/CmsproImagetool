<?php

namespace App\Apps\CmsproImagetool\Tests\Feature;

use App\Apps\CmsproImagetool\Services\CompressorService;
use App\Apps\CmsproImagetool\Tests\CmsproImagetoolTestCase;

/**
 * 服务端压缩器测试
 *
 * 只验证真实 GD 编解码行为，不做 mock：本模块的价值就在于真的把文件压小，
 * mock 掉 GD 等于什么都没测。
 */
class CompressorServiceTest extends CmsproImagetoolTestCase
{
    private CompressorService $compressor;

    /** @var array<int, string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->compressor = app(CompressorService::class);
    }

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

    public function test_环境支持webp编码(): void
    {
        $this->assertTrue($this->compressor->isAvailable());

        $diag = $this->compressor->diagnostics();
        $this->assertTrue($diag['gd']);
        $this->assertTrue($diag['webp_encode']);
    }

    public function test_支持的源格式清单(): void
    {
        foreach (['jpg', 'jpeg', 'jfif', 'png', 'bmp'] as $ext) {
            $this->assertTrue($this->compressor->supportsExtension($ext), $ext.' 应被支持');
        }

        foreach (['webp', 'gif', 'svg', 'txt'] as $ext) {
            $this->assertFalse($this->compressor->supportsExtension($ext), $ext.' 不应被支持');
        }
    }

    public function test_噪声png压缩为webp且体积变小(): void
    {
        $path = $this->makeNoisePng(600, 450);
        $originalBytes = filesize($path);

        $result = $this->compressor->compress($path, 'png', ['quality' => 80]);

        $this->assertTrue($result['ok'], '压缩应成功，实际原因：'.$result['reason'].' '.$result['message']);
        $this->assertSame('ok', $result['reason']);
        $this->assertNotNull($result['temp']);
        $this->assertFileExists($result['temp']);
        $this->assertTrue($result['bytes'] > 0);
        $this->assertLessThan($originalBytes, $result['bytes'], 'WebP 应比原 PNG 小');
        $this->assertSame(600, $result['width']);
        $this->assertSame(450, $result['height']);

        $info = getimagesize($result['temp']);
        $this->assertNotFalse($info);
        $this->assertSame(IMAGETYPE_WEBP, $info[2], '输出应为 WebP');

        $this->tempFiles[] = $result['temp'];
    }

    public function test_超过像素上限时跳过(): void
    {
        $path = $this->makeNoisePng(100, 100);

        $result = $this->compressor->compress($path, 'png', ['max_pixels' => 1000]);

        $this->assertFalse($result['ok']);
        $this->assertSame('too-many-pixels', $result['reason']);
        $this->assertNull($result['temp']);
    }

    public function test_原文件不存在返回file_missing(): void
    {
        $result = $this->compressor->compress(
            sys_get_temp_dir().'/missing-'.uniqid().'.png',
            'png'
        );

        $this->assertFalse($result['ok']);
        $this->assertSame('file-missing', $result['reason']);
    }

    public function test_不支持的格式直接拒绝(): void
    {
        $path = $this->makeFile('<svg xmlns="http://www.w3.org/2000/svg"></svg>');

        $result = $this->compressor->compress($path, 'svg');

        $this->assertFalse($result['ok']);
        $this->assertSame('unsupported-format', $result['reason']);
    }

    public function test_损坏的图片不会被当成压缩成功(): void
    {
        $path = $this->makeFile(str_repeat('not-an-image', 100));

        $result = $this->compressor->compress($path, 'png');

        $this->assertFalse($result['ok']);
        $this->assertContains($result['reason'], ['decode-error']);
    }

    /**
     * 生成一张全图随机噪声 PNG
     *
     * PNG 的无损压缩对真随机噪声几乎无效，体积接近原始像素量，
     * 而 WebP 有损编码可以把它压到十分之一以下 —— 这样才能稳定复现「压缩变小」。
     */
    private function makeNoisePng(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);

        // 先备好 256 色调色板，避免逐像素 imagecolorallocate 拖慢速度
        $palette = [];
        for ($i = 0; $i < 256; $i++) {
            $palette[$i] = imagecolorallocate($image, $i, ($i * 7) % 256, ($i * 13) % 256);
        }

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                imagesetpixel($image, $x, $y, $palette[random_int(0, 255)]);
            }
        }

        $path = sys_get_temp_dir().'/imagick_noise_'.uniqid().'.png';
        imagepng($image, $path, 6);
        imagedestroy($image);
        $this->tempFiles[] = $path;

        return $path;
    }

    private function makeFile(string $content): string
    {
        $path = sys_get_temp_dir().'/imagick_raw_'.uniqid();
        file_put_contents($path, $content);
        $this->tempFiles[] = $path;

        return $path;
    }
}
