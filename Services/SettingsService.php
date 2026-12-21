<?php

namespace App\Apps\CmsproImagetool\Services;

use App\Models\ConfigItem;

/**
 * 应用配置读取
 *
 * 框架只把少量系统级 config_items 合并进 config()（邮件、会话、域名等），
 * 应用自己的配置项必须直接查 config_items，否则后台设置页改了不会生效。
 * 这里统一收口，缺失时回退 Config/imagetool.php 的默认值。
 */
class SettingsService
{
    private const KEYS = [
        // 后台服务端批量压缩策略
        'min_size_kb',
        'quality',
        'delete_original',
        'max_pixels',
        'skip_webp',
        'keep_exif_orientation',
        'scan_scope',
        'max_scan_items',
        // 前台在线压缩工具默认参数
        'front_format',
        'front_quality',
        'front_resize_enabled',
        'front_resize_mode',
        'front_scale',
        'front_width',
        'front_height',
        // 前台访问设置
        'access_mode',
        'access_path',
        'access_domain',
    ];

    /** 配置项前缀（与管理端 SettingController 保持一致） */
    public const PREFIX = 'app_cmspro_imagetool_';

    /** @var array<string, mixed>|null */
    private ?array $cache = null;

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $rows = ConfigItem::query()
            ->whereIn('code', array_map(fn (string $key) => self::PREFIX.$key, self::KEYS))
            ->pluck('value', 'code');

        $resolved = [];

        foreach (self::KEYS as $key) {
            $value = $rows[self::PREFIX.$key] ?? null;
            $resolved[$key] = $value !== null
                ? (string) $value
                : config('apps.cmspro.imagetool.'.$key);
        }

        return $this->cache = $resolved;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return $all[$key] ?? $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->get($key);

        return is_numeric($value) ? (int) $value : $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->get($key);

        if ($value === null) {
            return $default;
        }

        return in_array($value, ['1', 1, true, 'on', 'true'], true);
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->get($key);

        return is_string($value) && $value !== '' ? $value : $default;
    }

    public function flush(): void
    {
        $this->cache = null;
    }
}
