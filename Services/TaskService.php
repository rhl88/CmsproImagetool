<?php

namespace App\Apps\CmsproImagetool\Services;

use App\Apps\CmsproImagetool\Models\CompressItem;
use App\Apps\CmsproImagetool\Models\CompressTask;
use App\Models\Attachment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 任务编排：建任务、分批执行压缩、回滚
 *
 * 单条执行顺序刻意设计为「先落新文件 → 再改数据库事务 → 最后删原图」：
 * 文件写入无法回滚，所以必须让最可能失败的一步先做，做成功了再动数据库；
 * 原图删除放在事务提交之后，避免数据库回滚了图却没了。
 */
class TaskService
{
    public function __construct(
        protected DiskService $disk,
        protected CompressorService $compressor,
        protected ScannerService $scanner,
        protected ReferenceScanner $references,
        protected PreflightService $preflight,
        protected SettingsService $settings,
    ) {
    }

    /**
     * 新建任务并生成候选明细
     *
     * @param  array<string, mixed>  $input
     * @return array{task: CompressTask|null, error: string}
     */
    public function createTask(array $input): array
    {
        $minSizeKb = max(0, (int) ($input['min_size_kb'] ?? $this->settings->int('min_size_kb', 200)));
        $quality = max(0, min(100, (int) ($input['quality'] ?? $this->settings->int('quality', 80))));
        $deleteOriginal = (int) ($input['delete_original'] ?? ($this->settings->bool('delete_original') ? 1 : 0)) === 1 ? 1 : 0;
        $scanScopeSetting = $this->settings->string('scan_scope', 'auto');
        $scanScope = in_array(($input['scan_scope'] ?? $scanScopeSetting), ['auto', 'all'], true)
            ? ($input['scan_scope'] ?? $scanScopeSetting)
            : 'auto';
        $skipWebp = array_key_exists('skip_webp', $input)
            ? (bool) $input['skip_webp']
            : $this->settings->bool('skip_webp', true);

        if (! $this->compressor->isAvailable()) {
            return ['task' => null, 'error' => '服务端缺少 GD 或 WebP 编码能力，无法压缩'];
        }

        $candidates = $this->scanner->buildCandidates($minSizeKb * 1024, [
            'skip_webp' => $skipWebp,
            'max_items' => (int) ($this->settings->int('max_scan_items', 300)),
        ]);

        if ($candidates === []) {
            return ['task' => null, 'error' => '没有符合条件的图片（阈值 '.$minSizeKb.'KB 以上、格式支持、状态正常）'];
        }

        $task = CompressTask::create([
            'status' => 'scanned',
            'min_size_kb' => $minSizeKb,
            'quality' => $quality,
            'target_format' => 'webp',
            'delete_original' => $deleteOriginal,
            'scan_scope' => $scanScope,
            'total' => count($candidates),
            'options' => [
                'max_pixels' => $this->settings->int('max_pixels', 4000) * 10000,
                'keep_exif_orientation' => $this->settings->bool('keep_exif_orientation', true),
                'skip_webp' => $skipWebp,
            ],
            'create_time' => now(),
            'update_time' => now(),
        ]);

        $now = now();
        $rows = array_map(function (array $row) use ($task, $now) {
            $row['task_id'] = $task->id;
            $row['references'] = null;
            $row['create_time'] = $now;
            $row['update_time'] = $now;

            return $row;
        }, $candidates);

        foreach (array_chunk($rows, 100) as $chunk) {
            CompressItem::insert($chunk);
        }

        return ['task' => $task, 'error' => ''];
    }

    /**
     * 执行一批已通过预检的项
     *
     * @return array<string, mixed>
     */
    public function executeBatch(CompressTask $task, int $limit = 3): array
    {
        $limit = max(1, $limit);

        $items = CompressItem::query()
            ->where('task_id', $task->id)
            ->where('status', 'ready')
            ->orderByDesc('old_size')
            ->limit($limit)
            ->get();

        if ($task->status === 'preflighted') {
            $task->status = 'running';
            $task->started_at = $task->started_at ?: now();
            $task->save();
        }

        $stats = ['done' => 0, 'skipped' => 0, 'failed' => 0];

        foreach ($items as $item) {
            $outcome = $this->executeItem($task, $item);
            $stats[$outcome]++;
        }

        $this->preflight->refreshTaskCounters($task);

        $remain = CompressItem::query()
            ->where('task_id', $task->id)
            ->whereIn('status', ['pending', 'ready'])
            ->count();

        if ($remain === 0 && in_array($task->status, ['running', 'preflighted'], true)) {
            $task->status = 'done';
            $task->finished_at = now();
        }

        $task->saved_bytes = (int) CompressItem::query()
            ->where('task_id', $task->id)
            ->where('status', 'done')
            ->selectRaw('COALESCE(SUM(old_size - new_size), 0) AS s')
            ->value('s');

        $task->save();

        $summary = [
            'processed' => $items->count(),
            'done' => $stats['done'],
            'skipped' => $stats['skipped'],
            'failed' => $stats['failed'],
            'remain' => $remain,
            'status' => $task->status,
            'saved_bytes' => (int) $task->saved_bytes,
        ];

        Log::info('[cmspro.imagetool] 压缩批次执行完成', ['task_id' => $task->id] + $summary);

        return $summary;
    }

    /**
     * 执行单条：压缩 → 落新文件 → 改附件记录与引用 → 可选删原图
     *
     * @return string done / skipped / failed
     */
    protected function executeItem(CompressTask $task, CompressItem $item): string
    {
        $absolute = $this->disk->absolute($item->disk, $item->old_path);
        if ($absolute === null || ! is_file($absolute)) {
            return $this->markItem($item, 'skipped', 'file-missing', '原文件已不存在');
        }

        $options = $task->options ?: [];
        $compressed = $this->compressor->compress($absolute, (string) $item->old_ext, [
            'quality' => (int) $task->quality,
            'max_pixels' => (int) ($options['max_pixels'] ?? 40000000),
            'fix_orientation' => (bool) ($options['keep_exif_orientation'] ?? true),
        ]);

        if (! $compressed['ok']) {
            // no-gain 是正常的「压了但不值得替换」，不算失败
            $isSkip = in_array($compressed['reason'], ['no-gain', 'unsupported-format'], true);

            return $this->markItem(
                $item,
                $isSkip ? 'skipped' : 'failed',
                $compressed['reason'],
                $compressed['message']
            );
        }

        $newAbsolute = $this->disk->absolute($item->disk, $item->new_path);
        if ($newAbsolute === null) {
            @unlink($compressed['temp']);

            return $this->markItem($item, 'failed', 'bad-target', '目标路径非法');
        }

        // 执行前再确认一次目标没被占用（预检到执行之间可能有人上传了同名文件）
        if (is_file($newAbsolute)) {
            @unlink($compressed['temp']);

            return $this->markItem($item, 'skipped', 'target-exists', '目标文件已存在：'.$item->new_path);
        }

        $directory = dirname($newAbsolute);
        if (! is_dir($directory) && ! @mkdir($directory, 0755, true) && ! is_dir($directory)) {
            @unlink($compressed['temp']);

            return $this->markItem($item, 'failed', 'mkdir-failed', '无法创建目标目录');
        }

        if (! @copy($compressed['temp'], $newAbsolute)) {
            @unlink($compressed['temp']);

            return $this->markItem($item, 'failed', 'write-failed', '新文件写入失败');
        }

        @unlink($compressed['temp']);
        @chmod($newAbsolute, 0644);

        $newSize = (int) filesize($newAbsolute);
        $newHash = md5_file($newAbsolute) ?: '';

        try {
            DB::transaction(function () use ($item, $newSize, $newHash) {
                // 同一物理文件可能被多条附件记录共用，必须一起改指向，否则其余记录会 404
                $siblings = Attachment::query()
                    ->where('disk', $item->disk)
                    ->where('path', $item->old_path)
                    ->get();

                foreach ($siblings as $attachment) {
                    $attachment->name = $this->replaceExtension((string) $attachment->name, 'webp');
                    $attachment->path = $item->new_path;
                    $attachment->url = $item->new_url;
                    $attachment->mime_type = 'image/webp';
                    $attachment->extension = 'webp';
                    $attachment->size = $newSize;
                    $attachment->hash = $newHash;
                    $attachment->save();
                }

                foreach ((array) ($item->references ?? []) as $reference) {
                    $table = (string) ($reference['table'] ?? '');
                    $column = (string) ($reference['column'] ?? '');
                    if ($table === '' || $column === '') {
                        continue;
                    }

                    $this->references->replaceUrl($table, $column, (string) $item->old_url, (string) $item->new_url);
                }
            });
        } catch (\Throwable $e) {
            // 数据库失败：删掉刚写的新文件，回到压缩前的状态
            @unlink($newAbsolute);

            Log::error('[cmspro.imagetool] 压缩后数据库更新失败，已回删新文件', [
                'task_id' => $task->id,
                'item_id' => $item->id,
                'attachment_id' => $item->attachment_id,
                'error' => $e->getMessage(),
            ]);

            return $this->markItem($item, 'failed', 'db-failed', '数据库更新失败：'.$e->getMessage());
        }

        $item->new_size = $newSize;
        $item->status = 'done';
        $item->reason = $compressed['rotated'] ? 'ok-rotated' : 'ok';
        $item->error = null;
        $item->executed_at = now();

        // 删除原图放在事务之后：先确认已无任何附件记录指向旧路径
        if ((int) $task->delete_original === 1) {
            $stillReferenced = Attachment::query()
                ->where('disk', $item->disk)
                ->where('path', $item->old_path)
                ->exists();

            if (! $stillReferenced && is_file($absolute) && @unlink($absolute)) {
                $item->original_deleted = 1;
            }
        }

        $item->save();

        return 'done';
    }

    /**
     * 回滚单条：附件记录与引用改回旧地址，删除新文件
     *
     * @return array{ok: bool, message: string}
     */
    public function rollbackItem(CompressItem $item): array
    {
        if ($item->status !== 'done') {
            return ['ok' => false, 'message' => '只有已压缩成功的记录可以回滚'];
        }

        if ((int) $item->original_deleted === 1) {
            return ['ok' => false, 'message' => '原图已按设置清理，无法回滚'];
        }

        $oldAbsolute = $this->disk->absolute($item->disk, $item->old_path);
        if ($oldAbsolute === null || ! is_file($oldAbsolute)) {
            return ['ok' => false, 'message' => '原文件已不存在，无法回滚'];
        }

        $oldSize = (int) filesize($oldAbsolute);
        $oldHash = md5_file($oldAbsolute) ?: '';
        $oldMime = $this->mimeForExtension((string) $item->old_ext);

        try {
            DB::transaction(function () use ($item, $oldSize, $oldHash, $oldMime) {
                $siblings = Attachment::query()
                    ->where('disk', $item->disk)
                    ->where('path', $item->new_path)
                    ->get();

                foreach ($siblings as $attachment) {
                    $attachment->name = $this->replaceExtension((string) $attachment->name, (string) $item->old_ext);
                    $attachment->path = $item->old_path;
                    $attachment->url = $item->old_url;
                    $attachment->mime_type = $oldMime;
                    $attachment->extension = $item->old_ext;
                    $attachment->size = $oldSize;
                    $attachment->hash = $oldHash;
                    $attachment->save();
                }

                foreach ((array) ($item->references ?? []) as $reference) {
                    $table = (string) ($reference['table'] ?? '');
                    $column = (string) ($reference['column'] ?? '');
                    if ($table === '' || $column === '') {
                        continue;
                    }

                    $this->references->replaceUrl($table, $column, (string) $item->new_url, (string) $item->old_url);
                }
            });
        } catch (\Throwable $e) {
            Log::error('[cmspro.imagetool] 回滚数据库更新失败', [
                'item_id' => $item->id,
                'attachment_id' => $item->attachment_id,
                'error' => $e->getMessage(),
            ]);

            return ['ok' => false, 'message' => '回滚失败：'.$e->getMessage()];
        }

        // 新文件确认无人引用后再删
        $newAbsolute = $this->disk->absolute($item->disk, $item->new_path);
        if ($newAbsolute !== null && is_file($newAbsolute)) {
            $stillReferenced = Attachment::query()
                ->where('disk', $item->disk)
                ->where('path', $item->new_path)
                ->exists();

            if (! $stillReferenced) {
                @unlink($newAbsolute);
            }
        }

        $item->status = 'rolled_back';
        $item->reason = 'rolled-back';
        $item->save();

        Log::info('[cmspro.imagetool] 已回滚压缩', [
            'item_id' => $item->id,
            'attachment_id' => $item->attachment_id,
            'task_id' => $item->task_id,
        ]);

        return ['ok' => true, 'message' => '已回滚'];
    }

    /**
     * 取消任务：只改状态，已完成的项保持不动
     */
    public function cancelTask(CompressTask $task): void
    {
        if (in_array($task->status, ['done', 'cancelled'], true)) {
            return;
        }

        $task->status = 'cancelled';
        $task->finished_at = now();
        $task->save();
    }

    /**
     * 把扩展名换掉，保持文件名主干
     */
    protected function replaceExtension(string $name, string $extension): string
    {
        if ($name === '') {
            return 'image.'.$extension;
        }

        $info = pathinfo($name);

        return ($info['filename'] ?? $name).'.'.$extension;
    }

    protected function mimeForExtension(string $extension): string
    {
        return match (strtolower($extension)) {
            'jpg', 'jpeg', 'jfif' => 'image/jpeg',
            'png' => 'image/png',
            'bmp' => 'image/bmp',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
        };
    }

    protected function markItem(CompressItem $item, string $status, string $reason, string $message): string
    {
        $item->status = $status;
        $item->reason = $reason;
        $item->error = $message;
        $item->save();

        // 跳过与失败统一在此落日志，覆盖执行链路的全部异常分支
        Log::warning('[cmspro.imagetool] 条目未完成压缩', [
            'task_id' => $item->task_id,
            'item_id' => $item->id,
            'attachment_id' => $item->attachment_id,
            'status' => $status,
            'reason' => $reason,
            'message' => $message,
        ]);

        return $status;
    }
}
