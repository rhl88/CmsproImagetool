<?php

namespace App\Apps\CmsproImagetool\Support;

/**
 * JPEG EXIF 拍摄方向解析与应用
 *
 * 本机 PHP 未安装 exif 扩展（function_exists('exif_read_data') 为 false），
 * 而 GD 解码 JPEG 不会应用 EXIF 方向——手机竖拍的照片解码出来是横躺的，
 * 压缩后横躺会永久烘焙进像素。因此这里直接读 JPEG 的 APP1 段，
 * 解析 TIFF IFD0 里的 Orientation(0x0112) 标签，再对 GD 图像做对应变换。
 *
 * 只处理 JPEG：PNG/BMP/WebP 没有方向语义。
 */
class ExifOrientation
{
    /** APP1 段最大读取长度：覆盖绝大多数机型的 EXIF（含缩略图） */
    private const MAX_READ = 262144;

    /**
     * 读取 JPEG 的 EXIF 方向值
     *
     * @return int 1-8，读不到或异常时返回 1（正常方向）
     */
    public static function read(string $path): int
    {
        if (! is_file($path) || ! is_readable($path)) {
            return 1;
        }

        $handle = @fopen($path, 'rb');
        if (! $handle) {
            return 1;
        }

        try {
            $header = fread($handle, self::MAX_READ);
        } finally {
            fclose($handle);
        }

        if (! is_string($header) || strlen($header) < 4) {
            return 1;
        }

        // 必须是 JPEG：FF D8 开头
        if (ord($header[0]) !== 0xFF || ord($header[1]) !== 0xD8) {
            return 1;
        }

        $tiff = self::locateTiffHeader($header);
        if ($tiff === null) {
            return 1;
        }

        return self::readOrientationFromTiff($tiff);
    }

    /**
     * 在 JPEG 字节流里定位 APP1 的 TIFF 头，返回 TIFF 数据（从字节序标记开始）
     */
    private static function locateTiffHeader(string $data): ?string
    {
        $length = strlen($data);
        $offset = 2;

        while ($offset + 4 <= $length) {
            // 段起始必须紧跟 0xFF
            if (ord($data[$offset]) !== 0xFF) {
                $offset++;
                continue;
            }

            $marker = ord($data[$offset + 1]);

            // 填充字节或段结束标记，跳过
            if ($marker === 0xFF) {
                $offset++;
                continue;
            }
            if ($marker === 0xD8 || $marker === 0xD9) {
                $offset += 2;
                continue;
            }
            // 无长度字段的标记（RST0-7、TEM）
            if ($marker >= 0xD0 && $marker <= 0xD7) {
                $offset += 2;
                continue;
            }
            // 到达扫描数据，EXIF 不可能在后面
            if ($marker === 0xDA) {
                return null;
            }

            $segmentLength = unpack('n', substr($data, $offset + 2, 2))[1] ?? 0;
            if ($segmentLength < 2) {
                return null;
            }

            $payloadStart = $offset + 4;
            $payloadLength = $segmentLength - 2;

            if ($marker === 0xE1 && $payloadLength > 6) {
                $payload = substr($data, $payloadStart, min($payloadLength, $length - $payloadStart));
                if (str_starts_with($payload, "Exif\0\0")) {
                    return substr($payload, 6);
                }
            }

            $offset = $payloadStart + $payloadLength;
        }

        return null;
    }

    /**
     * 从 TIFF 结构里读取 Orientation 标签
     */
    private static function readOrientationFromTiff(string $tiff): int
    {
        if (strlen($tiff) < 8) {
            return 1;
        }

        $byteOrder = substr($tiff, 0, 2);
        if ($byteOrder === 'II') {
            $short = 'v';
            $long = 'V';
        } elseif ($byteOrder === 'MM') {
            $short = 'n';
            $long = 'N';
        } else {
            return 1;
        }

        $magic = unpack($short, substr($tiff, 2, 2))[1] ?? 0;
        if ($magic !== 42) {
            return 1;
        }

        $ifdOffset = unpack($long, substr($tiff, 4, 4))[1] ?? 0;
        if ($ifdOffset < 8 || $ifdOffset + 2 > strlen($tiff)) {
            return 1;
        }

        $entryCount = unpack($short, substr($tiff, $ifdOffset, 2))[1] ?? 0;
        // 单张图 IFD0 条目数不会很多，超过 512 视为异常数据
        if ($entryCount <= 0 || $entryCount > 512) {
            return 1;
        }

        for ($i = 0; $i < $entryCount; $i++) {
            $entryOffset = $ifdOffset + 2 + $i * 12;
            if ($entryOffset + 12 > strlen($tiff)) {
                break;
            }

            $tag = unpack($short, substr($tiff, $entryOffset, 2))[1] ?? 0;
            if ($tag !== 0x0112) {
                continue;
            }

            $type = unpack($short, substr($tiff, $entryOffset + 2, 2))[1] ?? 0;
            $count = unpack($long, substr($tiff, $entryOffset + 4, 4))[1] ?? 0;
            if ($type !== 3 || $count < 1) {
                return 1;
            }

            $value = unpack($short, substr($tiff, $entryOffset + 8, 2))[1] ?? 1;

            return $value >= 1 && $value <= 8 ? $value : 1;
        }

        return 1;
    }

    /**
     * 按方向值变换 GD 图像，返回新图像（调用方负责销毁原图）
     *
     * 方向语义（EXIF 标准）：
     * 1 正常 / 2 水平镜像 / 3 旋转180 / 4 垂直镜像 /
     * 5 转置 / 6 顺时针90 / 7 反转置 / 8 逆时针90
     *
     * @param  \GdImage  $image
     * @return \GdImage
     */
    public static function apply($image, int $orientation)
    {
        if ($orientation < 2 || $orientation > 8) {
            return $image;
        }

        $rotated = $image;

        switch ($orientation) {
            case 2:
                imageflip($rotated, IMG_FLIP_HORIZONTAL);
                break;
            case 3:
                $rotated = imagerotate($image, 180, 0);
                break;
            case 4:
                imageflip($rotated, IMG_FLIP_VERTICAL);
                break;
            case 5:
                // 转置：先顺时针 90°，再水平翻转
                $rotated = imagerotate($image, -90, 0);
                if ($rotated !== false) {
                    imageflip($rotated, IMG_FLIP_HORIZONTAL);
                }
                break;
            case 6:
                $rotated = imagerotate($image, -90, 0);
                break;
            case 7:
                // 反转置：先顺时针 90°，再垂直翻转
                $rotated = imagerotate($image, -90, 0);
                if ($rotated !== false) {
                    imageflip($rotated, IMG_FLIP_VERTICAL);
                }
                break;
            case 8:
                $rotated = imagerotate($image, 90, 0);
                break;
        }

        // imagerotate 失败时返回 false，此时保留原图，宁可方向不对也不能丢图
        return $rotated === false ? $image : $rotated;
    }
}
