<?php

namespace App\Apps\CmsproImagetool;

use App\Models\ConfigGroup;
use App\Models\ConfigItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class Install
{
    private const APP_ID = 'cmspro.imagetool';

    private const LOG_TAG = '[CmsproImagetool] ';

    public function install(): void
    {
        $this->runMigrations();
        $this->seedDefaultConfigs();
    }

    public function uninstall(): void
    {
        $this->removeConfigs();
        $this->rollbackMigrations();
    }

    public function upgrade(string $fromVersion, string $toVersion): void
    {
        $this->runMigrations();
        // 升级时同步配置组与配置项结构（新增前台工具设置 / 访问设置组）
        $this->seedDefaultConfigs();
    }

    // ══════════════════════════════════════════════════════════════
    // 一、数据迁移
    // ══════════════════════════════════════════════════════════════

    protected function runMigrations(): void
    {
        $migrationFiles = glob(__DIR__.'/Migrations/*.php');

        foreach ($migrationFiles as $file) {
            $migrationName = pathinfo($file, PATHINFO_FILENAME);

            if (DB::table('migrations')->where('migration', $migrationName)->exists()) {
                continue;
            }

            $migration = require $file;
            if (! method_exists($migration, 'up')) {
                continue;
            }

            try {
                $migration->up();

                DB::table('migrations')->insert([
                    'migration' => $migrationName,
                    'batch' => (int) DB::table('migrations')->max('batch') + 1,
                ]);
            } catch (\Throwable $e) {
                Log::error('图片压缩应用迁移执行失败', [
                    'app' => self::APP_ID,
                    'file' => basename($file),
                    'error' => $e->getMessage(),
                ]);

                // 静默吞掉会让安装以「成功」收场却缺表，必须向上抛出由安装器回滚
                throw $e;
            }
        }
    }

    protected function rollbackMigrations(): void
    {
        $migrationFiles = glob(__DIR__.'/Migrations/*.php');

        foreach (array_reverse($migrationFiles) as $file) {
            $migrationName = pathinfo($file, PATHINFO_FILENAME);

            if (! DB::table('migrations')->where('migration', $migrationName)->exists()) {
                continue;
            }

            $migration = require $file;
            if (! method_exists($migration, 'down')) {
                continue;
            }

            try {
                $migration->down();

                DB::table('migrations')->where('migration', $migrationName)->delete();
            } catch (\Throwable $e) {
                Log::error('图片压缩应用迁移回滚失败', [
                    'app' => self::APP_ID,
                    'file' => basename($file),
                    'error' => $e->getMessage(),
                ]);

                throw $e;
            }
        }
    }

    // ══════════════════════════════════════════════════════════════
    // 二、配置项三向同步（以 manifest.json 为基准）
    // ══════════════════════════════════════════════════════════════

    /**
     * 同步配置组与配置项
     *
     * - manifest 有 + DB 无 → 新增（写入 manifest 默认 value）
     * - manifest 有 + DB 有 → 更新结构（group_id/name/type/options/tips/sort/status），保留已保存的 value
     * - manifest 无 + DB 有 → 删除（防止历史配置残留导致设置页出现幽灵字段）
     */
    protected function seedDefaultConfigs(): void
    {
        $manifest = $this->readManifest();
        if ($manifest === null) {
            return;
        }

        $manifestCodes = [];

        foreach (($manifest['config_groups'] ?? []) as $groupIndex => $groupDef) {
            if (empty($groupDef['name']) || empty($groupDef['title'])) {
                continue;
            }

            $group = ConfigGroup::updateOrCreate(
                ['code' => $this->buildGroupCode((string) $groupDef['name'])],
                [
                    'name' => (string) $groupDef['title'],
                    'app_id' => self::APP_ID,
                    'sort' => (int) $groupIndex,
                    'status' => 1,
                ]
            );

            foreach (($groupDef['items'] ?? []) as $index => $item) {
                if (empty($item['name'])) {
                    continue;
                }

                $code = $this->buildItemCode((string) $item['name']);
                $manifestCodes[] = $code;

                $this->upsertConfigItem((int) $group->id, $item, $code, (int) $index);
            }
        }

        $this->cleanupOrphanItems($manifestCodes);
        $this->cleanupOrphanGroups();
    }

    /**
     * 创建或更新单个配置项
     *
     * @param  int  $groupId  所属配置组 ID（必须是真实 ID，写 0 会触发唯一索引冲突）
     * @param  array<string,mixed>  $item  manifest 中的配置项定义
     * @param  string  $code  带应用前缀的完整 code
     * @param  int  $sort  排序值（取 manifest 中的数组下标）
     */
    protected function upsertConfigItem(int $groupId, array $item, string $code, int $sort): void
    {
        $existing = ConfigItem::where('code', $code)->first();

        if ($existing !== null) {
            // 已存在：只同步结构，绝不覆盖用户在后台设置页保存的 value
            $existing->update([
                'group_id' => $groupId,
                'name' => (string) $item['title'],
                'type' => (string) ($item['type'] ?? 'text'),
                'options' => $item['options'] ?? null,
                'tips' => (string) ($item['tips'] ?? ''),
                'sort' => $sort,
                'status' => 1,
            ]);

            return;
        }

        ConfigItem::create([
            'code' => $code,
            'group_id' => $groupId,
            'name' => (string) $item['title'],
            'type' => (string) ($item['type'] ?? 'text'),
            'value' => (string) ($item['value'] ?? ''),
            'options' => $item['options'] ?? null,
            'tips' => (string) ($item['tips'] ?? ''),
            'sort' => $sort,
            'status' => 1,
        ]);
    }

    /**
     * 清理 manifest 中已移除的配置项
     *
     * @param  array<int,string>  $manifestCodes  manifest 中当前保留的全部配置项 code
     */
    protected function cleanupOrphanItems(array $manifestCodes): void
    {
        $query = ConfigItem::where('code', 'like', 'app_'.$this->normalizedAppId().'_%');

        if (! empty($manifestCodes)) {
            $query->whereNotIn('code', $manifestCodes);
        }

        $query->delete();
    }

    /**
     * 清理无配置项的空配置组
     */
    protected function cleanupOrphanGroups(): void
    {
        ConfigGroup::where('app_id', self::APP_ID)
            ->whereDoesntHave('items')
            ->delete();
    }

    /**
     * 卸载时全量清理本应用配置
     *
     * 先删配置项再删配置组，避免出现无主配置项。
     */
    protected function removeConfigs(): void
    {
        $groupIds = ConfigGroup::where('app_id', self::APP_ID)->pluck('id')->all();

        if (! empty($groupIds)) {
            ConfigItem::whereIn('group_id', $groupIds)->delete();
        }

        // 兜底：按 code 前缀再清一次，防止历史数据 group_id 丢失
        ConfigItem::where('code', 'like', 'app_'.$this->normalizedAppId().'_%')->delete();

        ConfigGroup::where('app_id', self::APP_ID)->delete();
    }

    // ══════════════════════════════════════════════════════════════
    // 三、辅助
    // ══════════════════════════════════════════════════════════════

    /**
     * 读取本应用 manifest.json
     *
     * @return array<string,mixed>|null
     */
    protected function readManifest(): ?array
    {
        $path = __DIR__.'/manifest.json';

        if (! file_exists($path)) {
            Log::error(self::LOG_TAG.'manifest.json 不存在', ['path' => $path]);

            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded)) {
            Log::error(self::LOG_TAG.'manifest.json 解析失败', ['path' => $path]);

            return null;
        }

        return $decoded;
    }

    /**
     * 应用 ID 归一化：点号转下划线，作为配置 code 前缀一部分
     */
    protected function normalizedAppId(): string
    {
        return str_replace('.', '_', self::APP_ID);
    }

    /**
     * 构建配置组 code（如 app_cmspro_imagetool_imagetool_settings）
     */
    protected function buildGroupCode(string $groupName): string
    {
        return 'app_'.$this->normalizedAppId().'_'.$groupName;
    }

    /**
     * 构建配置项 code（如 app_cmspro_imagetool_access_mode）
     */
    protected function buildItemCode(string $itemName): string
    {
        return 'app_'.$this->normalizedAppId().'_'.$itemName;
    }
}