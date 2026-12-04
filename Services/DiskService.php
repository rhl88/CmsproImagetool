<?php

namespace App\Apps\CmsproImagetool\Services;

/**
 * 本地磁盘路径解析
 *
 * 压缩必须直接操作物理文件，只支持 driver=local 的磁盘；
 * 云存储（s3 等）没有本地路径，预检阶段直接标记为不支持。
 */
class DiskService
{
    public function isLocal(string $disk): bool
    {
        return (string) config("filesystems.disks.{$disk}.driver") === 'local';
    }

    /**
     * 磁盘根目录的绝对路径
     */
    public function root(string $disk): ?string
    {
        if (! $this->isLocal($disk)) {
            return null;
        }

        $root = config("filesystems.disks.{$disk}.root");

        return is_string($root) && $root !== '' ? rtrim($root, '/\\') : null;
    }

    /**
     * 相对路径转绝对路径，并确保不越出磁盘根目录
     */
    public function absolute(string $disk, string $path): ?string
    {
        $root = $this->root($disk);
        if ($root === null) {
            return null;
        }

        $normalized = ltrim(str_replace('\\', '/', $path), '/');
        if ($normalized === '' || str_contains($normalized, '..')) {
            return null;
        }

        return $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $normalized);
    }

    public function exists(string $disk, string $path): bool
    {
        $absolute = $this->absolute($disk, $path);

        return $absolute !== null && is_file($absolute);
    }
}
