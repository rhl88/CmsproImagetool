<?php

namespace App\Apps\CmsproImagetool\Services;

use App\Apps\CmsproImagetool\Support\ExifOrientation;

/**
 * 服务端图片压缩：GD 解码 → 方向校正 → 编码 WebP
 *
 * 只负责「把一张图变成更小的 WebP 临时文件」，不碰数据库、不碰附件记录。
 * 任何失败都以 reason 返回，不抛异常，由上层决定跳过还是终止。
 */
class CompressorService
{
    /** 支持解码的源扩展名 */
    public const SOURCE_EXTENSIONS = ['jpg', 'jpeg', 'jfif', 'png', 'bmp'];

    /**
     * 环境是否具备压缩能力：GD 且带 WebP 编码
     */
    public function isAvailable(): bool
    {
        return extension_loaded('gd') && function_exists('imagewebp');
    }

    /**
     * 环境诊断信息，供工作台展示
     */
    public function diagnostics(): array
    {
        $info = $this->isAvailable() ? (gd_info() ?: []) : [];

        return [
            'gd' => extension_loaded('gd'),
            'webp_encode' => $this->isAvailable(),
            'jpeg' => ! empty($info['JPEG Support']),
            'png' => ! empty($info['PNG Support']),
            'bmp' => ! empty($info['BMP Support']),
            'exif_extension' => extension_loaded('exif'),
            'memory_limit' => ini_get('memory_limit'),
            'source_extensions' => self::SOURCE_EXTENSIONS,
        ];
    }

    public function supportsExtension(string $extension): bool
    {
        return in_array(strtolower($extension), self::SOURCE_EXTENSIONS, true);
    }

    /**
     * 压缩单个文件到临时 WebP
     *
     * @return array{
     *     ok: bool, temp: string|null, width: int, height: int, bytes: int,
     *     original_bytes: int, rotated: bool, reason: string, message: string
     * }
     */
    public function compress(string $absolutePath, string $extension, array $options = []): array
    {
        $quality = max(0, min(100, (int) ($options['quality'] ?? 80)));
        $maxPixels = max(0, (int) ($options['max_pixels'] ?? 40000000));
        $fixOrientation = (bool) ($options['fix_orientation'] ?? true);
        $extension = strtolower($extension);

        $result = [
            'ok' => false,
            'temp' => null,
            'width' => 0,
            'height' => 0,
            'bytes' => 0,
            'original_bytes' => is_file($absolutePath) ? (int) filesize($absolutePath) : 0,
            'rotated' => false,
            'reason' => 'ok',
            'message' => '',
        ];

        if (! $this->isAvailable()) {
            return $this->fail($result, 'unsupported-env', '服务端缺少 GD 或 WebP 编码能力');
        }

        if (! $this->supportsExtension($extension)) {
            return $this->fail($result, 'unsupported-format', '不支持的源格式：'.$extension);
        }

        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return $this->fail($result, 'file-missing', '原文件不存在或不可读');
        }

        // 先只读文件头拿尺寸，超大图直接跳过，避免解码把内存打满
        $sizeInfo = @getimagesize($absolutePath);
        if (! $sizeInfo || empty($sizeInfo[0]) || empty($sizeInfo[1])) {
            return $this->fail($result, 'decode-error', '无法识别图片尺寸');
        }

        $result['width'] = (int) $sizeInfo[0];
        $result['height'] = (int) $sizeInfo[1];

        if ($maxPixels > 0 && $result['width'] * $result['height'] > $maxPixels) {
            return $this->fail(
                $result,
                'too-many-pixels',
                sprintf('像素数 %d 超过上限 %d', $result['width'] * $result['height'], $maxPixels)
            );
        }

        $image = $this->decode($absolutePath, $extension);
        if (! $image) {
            return $this->fail($result, 'decode-error', 'GD 解码失败');
        }

        $working = $image;

        try {
            if ($extension === 'png' && ! imageistruecolor($working)) {
                imagepalettetotruecolor($working);
            }

            // 方向校正只对 JPEG 有意义，且必须在校正后同步更新宽高
            if ($fixOrientation && in_array($extension, ['jpg', 'jpeg', 'jfif'], true)) {
                $orientation = ExifOrientation::read($absolutePath);
                if ($orientation > 1) {
                    $rotated = ExifOrientation::apply($working, $orientation);
                    if ($rotated !== $working) {
                        $working = $rotated;
                        $result['rotated'] = true;
                        $result['width'] = imagesx($working);
                        $result['height'] = imagesy($working);
                    }
                }
            }

            $tempPath = tempnam(sys_get_temp_dir(), 'imagetool_');
            if ($tempPath === false) {
                return $this->fail($result, 'encode-error', '无法创建临时文件');
            }

            $encoded = @imagewebp($working, $tempPath, $quality);
            if (! $encoded || ! is_file($tempPath) || filesize($tempPath) === 0) {
                @unlink($tempPath);

                return $this->fail($result, 'encode-error', 'WebP 编码失败');
            }

            $bytes = (int) filesize($tempPath);

            // 压完反而更大：WebP 对已高度优化的图并非总能取胜，此时没有任何替换价值
            if ($bytes >= $result['original_bytes']) {
                @unlink($tempPath);

                return $this->fail($result, 'no-gain', '压缩后体积未减小');
            }

            $result['ok'] = true;
            $result['temp'] = $tempPath;
            $result['bytes'] = $bytes;

            return $result;
        } finally {
            // 旋转会产出新图像，原图与新图都要释放；未旋转时两者是同一实例
            if ($working instanceof \GdImage && $working !== $image) {
                imagedestroy($working);
            }
            if ($image instanceof \GdImage) {
                imagedestroy($image);
            }
        }
    }

    /**
     * 按扩展名解码为 GD 图像
     *
     * @return \GdImage|false
     */
    protected function decode(string $path, string $extension)
    {
        $image = false;

        switch ($extension) {
            case 'jpg':
            case 'jpeg':
            case 'jfif':
                $image = @imagecreatefromjpeg($path);
                break;
            case 'png':
                $image = @imagecreatefrompng($path);
                break;
            case 'bmp':
                $image = @imagecreatefrombmp($path);
                break;
        }

        if ($image && $extension === 'png') {
            // 保留透明通道
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        return $image;
    }

    protected function fail(array $result, string $reason, string $message): array
    {
        $result['ok'] = false;
        $result['reason'] = $reason;
        $result['message'] = $message;

        return $result;
    }
}
